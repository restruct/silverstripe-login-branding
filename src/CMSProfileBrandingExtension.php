<?php

namespace Restruct\SilverStripe\AdminBranding;

use SilverStripe\Admin\CMSProfileController;
use SilverStripe\Admin\LeftAndMain;
use SilverStripe\Core\Config\Config;
use SilverStripe\Core\Extension;
use SilverStripe\Security\Security;
use SilverStripe\SiteConfig\SiteConfig;
use SilverStripe\View\Requirements;

/**
 * Tones the CMS down on the member profile (admin/myprofile) for members who have no business in
 * the rest of the CMS, typically front-end members sent there to manage their own details, MFA
 * or passkeys (e.g. by restruct/silverstripe-mfa-bundle, which opens the profile to every
 * signed-in member). Such a member sees the CMS shell with an empty menu, a Silverstripe logo and
 * a Silverstripe help menu, and "Silverstripe - My Profile" as the browser title. With
 * `tone_down` set, the empty menu, the logo and the help menu are hidden, and the browser title
 * carries the site name. The profile form, its save button, the sudo-mode prompt and any MFA
 * fields are left untouched. See README "A toned-down CMS profile for front-end members".
 *
 * Applied to {@see LeftAndMain} (all CMS controllers), not to CMSProfileController alone: with
 * 'all', a CMS user can open the profile from another section without a page load (the CMS
 * swaps the content in, PJAX), so the stylesheet must already be on the page. Its rules only act
 * while the profile's content is shown, so it changes nothing in the other sections.
 *
 * @extends Extension<LeftAndMain>
 */
class CMSProfileBrandingExtension extends Extension
{
    /**
     * Tone down member profile for members WITHOUT a CMS menu (no section to go to).
     */
    public const NO_CMS_ACCESS = 'no_cms_access';

    /**
     * Tone down member profile for EVERY member, CMS users included.
     */
    public const ALL = 'all';

    /**
     * Who gets the toned-down profile: false (default, nobody), 'no_cms_access' (members whose
     * CMS menu would be empty, i.e. who can open no CMS section) or 'all' (everyone, CMS users
     * included). Any other value counts as false.
     *
     * @config
     * @var false|string
     */
    private static $tone_down = false;

    /**
     * Stylesheet that hides the menu, logo and help menu. Its rules are scoped to the profile's
     * content (the `CMSProfileController` class on `.cms-content`), so it is inert elsewhere.
     */
    public const STYLESHEET = 'restruct/silverstripe-login-branding: client/css/cms-profile-tone-down.css';

    /**
     * Runs after LeftAndMain::init(), i.e. after its permission check: a member who may not see
     * this controller has been redirected or refused by then, and the requirements below are
     * never rendered for them.
     */
    public function onAfterInit()
    {
        if (!$this->toneDownApplies()) {
            return;
        }

        Requirements::css(self::STYLESHEET);

        # The title is only changed on the profile itself; other sections keep "<CMS name> - <section>".
        $owner = $this->getOwner();
        if ($owner instanceof CMSProfileController) {
            $siteName = $this->siteName();
            if ($siteName !== null) {
                # LeftAndMain::Title() (the <title> of a full page load, and the X-Title header the
                # CMS reads on a PJAX load) is "<application_name> - <section>", read from the
                # controller's config; neither has an extension hook. Setting the value for this
                # controller class only, for this request only (config changes are not persisted),
                # puts the site name in both.
                Config::modify()->set(get_class($owner), 'application_name', $siteName);
            }
        }
    }

    /**
     * Whether the toned-down profile applies to the signed-in member, per `tone_down`.
     */
    public function toneDownApplies(): bool
    {
        if (!Security::getCurrentUser()) {
            return false;
        }

        $mode = Config::inst()->get(self::class, 'tone_down');
        if ($mode === self::ALL) {
            return true;
        }
        if ($mode === self::NO_CMS_ACCESS) {
            return !$this->memberHasCmsMenu();
        }

        return false;
    }

    /**
     * Whether the signed-in member has any CMS section in the menu, the profile itself not
     * counted. This is the menu the CMS renders (LeftAndMain::MainMenu(): every menu item whose
     * controller's canView() allows the member), so it follows whatever decides access to a
     * section: CMS_ACCESS_LeftAndMain, a section's CMS_ACCESS_* code, a custom code in
     * required_permission_codes, or a canView() override. MainMenu() caches its result on the
     * controller, so the menu rendered later in this request does not compute it again.
     */
    protected function memberHasCmsMenu(): bool
    {
        foreach ($this->getOwner()->MainMenu() as $item) {
            $controller = $item->MenuItem->controller ?? null;
            # The profile only appears in the menu on some versions; it is not a CMS section.
            if ($controller && is_a($controller, CMSProfileController::class, true)) {
                continue;
            }
            return true;
        }

        return false;
    }

    /**
     * The site name shown in the CMS menu: SiteConfig's title (which this module's
     * application_name_overrides_title can set to the application name), or null when there is
     * none (no silverstripe/siteconfig, or an empty title), which keeps the CMS title as it is.
     */
    protected function siteName(): ?string
    {
        if (!class_exists(SiteConfig::class)) {
            return null;
        }

        $title = trim((string) SiteConfig::current_site_config()->Title);

        return $title === '' ? null : $title;
    }
}
