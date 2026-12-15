import { test, expect } from './support';
import type { BrowserContext, Page } from '@playwright/test';

// The opt-in toned-down CMS profile (CMSProfileBrandingExtension.tone_down). The fixture config
// (fixtures/_config/cms-profile.yml) opens admin/myprofile to every signed-in member and creates a
// front-end member in no group (fixtures/LbFrontEndMemberExtension.php); the setting is switched
// per request by the lb-tone-down cookie (fixtures/LbBrowserVariantMiddleware.php), so without
// the cookie the module's default (off) applies.

const MEMBER = { email: 'frontend-member@example.com', password: 'Fr0nt-End-Member-Pass!' };
const ADMIN = { email: 'admin', password: 'admin' };

// The host's SiteConfig title (the default record), which the toned-down title shows.
const SITE_NAME = 'Your Site Name';

type Setting = 'off' | 'no_cms_access' | 'all';

async function useSetting(context: BrowserContext, baseURL: string, setting: Setting): Promise<void> {
    if (setting !== 'off') {
        await context.addCookies([{ name: 'lb-tone-down', value: setting, url: baseURL }]);
    }
}

/** Log in through the real login form and land on the CMS profile. */
async function openProfile(page: Page, who: { email: string; password: string }): Promise<void> {
    await page.goto('/Security/login?BackURL=/admin/myprofile');
    await page.locator('input[name="Email"]').fill(who.email);
    await page.locator('input[name="Password"]').fill(who.password);
    await page.locator('[name="action_doLogin"]').click();
    await expect(page).toHaveURL(/\/admin\/myprofile/);
    await expect(page.locator('.cms-content.CMSProfileController')).toBeVisible();
    // The CMS removes "loading" from <body> once its scripts have initialised the layout.
    await expect(page.locator('body')).not.toHaveClass(/\bloading\b/);
}

/**
 * The menu panel parts the tone-down hides, and the ones it keeps. The Silverstripe logo a member
 * sees is the one in the help-menu button at the bottom: the one next to the site name at the top
 * is only shown by the CMS itself while the menu is collapsed.
 */
function menu(page: Page) {
    const panel = page.locator('#cms-menu');
    return {
        logo: panel.locator('.cms-help__logo'),
        list: panel.locator('.cms-menu__list'),
        help: panel.locator('.cms-help__menu'),
        siteName: panel.locator('.cms-sitename__title'),
        logout: panel.locator('.cms-login-status__logout-link'),
    };
}

async function expectToned(page: Page): Promise<void> {
    const m = menu(page);
    await expect(m.logo).toBeHidden();
    // display: none rather than "hidden": an EMPTY list counts as hidden to Playwright anyway.
    await expect(m.list).toHaveCSS('display', 'none');
    await expect(m.help).toBeHidden();
    // Kept: the way back to the site, and logging out.
    await expect(m.siteName).toBeVisible();
    await expect(m.siteName).toHaveText(SITE_NAME);
    await expect(m.logout).toBeVisible();
    await expect(page).toHaveTitle(`${SITE_NAME} - My Profile`);
}

async function expectNormalCms(page: Page, titleSection = 'My Profile'): Promise<void> {
    const m = menu(page);
    await expect(m.logo).toBeVisible();
    await expect(m.list).not.toHaveCSS('display', 'none');
    await expect(m.help).toBeVisible();
    await expect(page).toHaveTitle(`Silverstripe - ${titleSection}`);
}

/**
 * Pass the sudo-mode prompt (the profile is read-only until the member re-enters the password),
 * change the first name and save; the saved value is there after a reload.
 */
async function expectProfileSaves(page: Page, who: { password: string }): Promise<void> {
    const firstName = `Front ${Date.now()}`;
    const field = page.locator('#Form_EditForm input[name="FirstName"]');
    await page.getByRole('button', { name: 'Verify to continue' }).click();
    await page.locator('#Form_EditForm input[type="password"]').first().fill(who.password);
    await page.getByRole('button', { name: 'Verify', exact: true }).click();
    await expect(field).toBeEditable();
    await field.fill(firstName);
    const save = page.locator('#Form_EditForm [name="action_save"]');
    await expect(save).toBeVisible();
    await expect(save).toBeEnabled();
    const saved = page.waitForResponse((r) => /\/admin\/myprofile\/EditForm/.test(r.url()) && r.request().method() === 'POST');
    await save.click();
    expect((await saved).status(), 'save request').toBeLessThan(400);
    await page.reload();
    await expect(page.locator('#Form_EditForm input[name="FirstName"]')).toHaveValue(firstName);
}

test.describe('front-end member (no group) on admin/myprofile', () => {
    test('off (default): the profile shows the normal, empty CMS shell', async ({ page, context, baseURL }) => {
        await useSetting(context, baseURL!, 'off');
        await openProfile(page, MEMBER);
        await expectNormalCms(page);
        // Control: the member really has no CMS section, so the menu list is empty.
        await expect(menu(page).list.locator('li')).toHaveCount(0);
    });

    for (const setting of ['no_cms_access', 'all'] as const) {
        test(`${setting}: no menu, logo or help menu; the site name in the title; the profile still saves`, async ({ page, context, baseURL }) => {
            await useSetting(context, baseURL!, setting);
            await openProfile(page, MEMBER);
            await expectToned(page);
            await expectProfileSaves(page, MEMBER);
            // Still toned down after the save and reload.
            await expectToned(page);
        });
    }
});

test.describe('CMS admin on admin/myprofile', () => {
    test('off (default): the normal CMS', async ({ page, context, baseURL }) => {
        await useSetting(context, baseURL!, 'off');
        await openProfile(page, ADMIN);
        await expectNormalCms(page);
    });

    test('no_cms_access: the normal CMS, the admin has CMS access', async ({ page, context, baseURL }) => {
        await useSetting(context, baseURL!, 'no_cms_access');
        await openProfile(page, ADMIN);
        await expectNormalCms(page);
        await expect(menu(page).list.locator('li').first()).toBeVisible();
    });

    test('all: toned down too, and back to normal on leaving the profile without a page load', async ({ page, context, baseURL }) => {
        await useSetting(context, baseURL!, 'all');
        await openProfile(page, ADMIN);
        await expectToned(page);

        // Another section, loaded in full: the normal CMS.
        await page.goto('/admin/security');
        await expect(page.locator('body')).not.toHaveClass(/\bloading\b/);
        await expectNormalCms(page, 'Security');

        // Into the profile through the member's name in the menu: the CMS swaps the content in
        // without a page load (PJAX), and the profile is toned down all the same.
        await page.locator('#cms-menu .cms-login-status__profile-link').click();
        await expect(page).toHaveURL(/\/admin\/myprofile/);
        await expect(page.locator('.cms-content.CMSProfileController')).toBeVisible();
        await expectToned(page);

        // And back out the same way (browser back, again without a page load): normal again.
        await page.goBack();
        await expect(page).toHaveURL(/\/admin\/security/);
        await expect(page.locator('.cms-content.CMSProfileController')).toHaveCount(0);
        await expectNormalCms(page, 'Security');
    });
});
