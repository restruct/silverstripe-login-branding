<?php

namespace Restruct\LoginBranding\Tests;

use Restruct\SilverStripe\AdminBranding\CMSProfileBrandingExtension;
use SilverStripe\Admin\CMSProfileController;
use SilverStripe\Admin\LeftAndMain;
use SilverStripe\Control\HTTPResponse;
use SilverStripe\Core\Config\Config;
use SilverStripe\Dev\FunctionalTest;
use SilverStripe\Security\Member;
use SilverStripe\SiteConfig\SiteConfig;

/**
 * The opt-in "tone down" of the CMS profile (admin/myprofile) for members who have no CMS menu:
 * the stylesheet that hides the empty menu, the Silverstripe logo and the help menu is only
 * loaded when the setting applies to the signed-in member, and the browser title then carries the
 * site name instead of the CMS application name.
 *
 * One request per test on purpose: the title change is a per-request config value on the
 * controller, which SapphireTest resets between tests (not between two requests in one test).
 */
class CMSProfileToneDownTest extends FunctionalTest
{
    protected $usesDatabase = true;

    /**
     * Stylesheet the extension adds when the tone-down applies; its rules are scoped to the
     * profile's content, so loading it elsewhere in the CMS changes nothing there.
     */
    private const STYLESHEET = 'client/css/cms-profile-tone-down.css';

    /**
     * SiteConfig title used as "the site name" in these tests.
     */
    private const SITE_NAME = 'Acme Cycles';

    protected function setUp(): void
    {
        parent::setUp();

        # Open admin/myprofile to every signed-in member, as a project that sends front-end
        # members there does (and as restruct/silverstripe-mfa-bundle 1.13+ does).
        Config::modify()->set(CMSProfileController::class, 'required_permission_codes', false);

        $siteConfig = SiteConfig::current_site_config();
        $siteConfig->Title = self::SITE_NAME;
        $siteConfig->write();
    }

    public function testDefaultIsOff()
    {
        $this->assertFalse(Config::inst()->get(CMSProfileBrandingExtension::class, 'tone_down'));
        $this->assertTrue(LeftAndMain::has_extension(CMSProfileBrandingExtension::class));
    }

    public function testOffLeavesTheProfileOfAMemberWithoutCmsAccessAlone()
    {
        $this->logInAs($this->memberWithoutGroups());

        $response = $this->get('admin/myprofile');

        $this->assertSame(200, $response->getStatusCode());
        $this->assertStringNotContainsString(self::STYLESHEET, $response->getBody());
        $this->assertStringContainsString('<title>Silverstripe - My Profile</title>', $response->getBody());
    }

    public function testNoCmsAccessTonesDownTheProfileOfAMemberWithoutCmsAccess()
    {
        $this->setToneDown('no_cms_access');
        $this->logInAs($this->memberWithoutGroups());

        $response = $this->get('admin/myprofile');

        $this->assertSame(200, $response->getStatusCode());
        $this->assertStringContainsString(self::STYLESHEET, $response->getBody());
        $this->assertStringContainsString('<title>' . self::SITE_NAME . ' - My Profile</title>', $response->getBody());
        # The profile form itself is still rendered, with its save action. (Form_EditForm: the
        # form's class names differ between Silverstripe 5 and 6, its id does not.)
        $this->assertStringContainsString('id="Form_EditForm"', $response->getBody());
        $this->assertStringContainsString('action_save', $response->getBody());
    }

    public function testNoCmsAccessLeavesAnAdminAlone()
    {
        $this->setToneDown('no_cms_access');
        $this->logInWithPermission('ADMIN');

        $response = $this->get('admin/myprofile');

        $this->assertSame(200, $response->getStatusCode());
        $this->assertStringNotContainsString(self::STYLESHEET, $response->getBody());
        $this->assertStringContainsString('<title>Silverstripe - My Profile</title>', $response->getBody());
    }

    /**
     * A member with access to a single section has a menu item, so has CMS access: not toned down.
     */
    public function testNoCmsAccessLeavesAMemberWithOneCmsSectionAlone()
    {
        $this->setToneDown('no_cms_access');
        $this->logInWithPermission('CMS_ACCESS_SecurityAdmin');

        $response = $this->get('admin/myprofile');

        $this->assertSame(200, $response->getStatusCode());
        $this->assertStringNotContainsString(self::STYLESHEET, $response->getBody());
        $this->assertStringContainsString('<title>Silverstripe - My Profile</title>', $response->getBody());
    }

    public function testAllTonesDownTheProfileOfAnAdmin()
    {
        $this->setToneDown('all');
        $this->logInWithPermission('ADMIN');

        $response = $this->get('admin/myprofile');

        $this->assertSame(200, $response->getStatusCode());
        $this->assertStringContainsString(self::STYLESHEET, $response->getBody());
        $this->assertStringContainsString('<title>' . self::SITE_NAME . ' - My Profile</title>', $response->getBody());
    }

    public function testAllTonesDownTheProfileOfAMemberWithoutCmsAccess()
    {
        $this->setToneDown('all');
        $this->logInAs($this->memberWithoutGroups());

        $response = $this->get('admin/myprofile');

        $this->assertStringContainsString(self::STYLESHEET, $response->getBody());
        $this->assertStringContainsString('<title>' . self::SITE_NAME . ' - My Profile</title>', $response->getBody());
    }

    /**
     * With 'all', a CMS user can reach the profile from another section without a page load
     * (the CMS swaps the content in, PJAX), so the stylesheet is already on every CMS page; it
     * only acts on the profile's content. The title of the other section is left alone.
     */
    public function testAllLoadsTheStylesheetInOtherSectionsButKeepsTheirTitle()
    {
        $this->setToneDown('all');
        $this->logInWithPermission('ADMIN');

        $response = $this->get('admin/security');

        $this->assertSame(200, $response->getStatusCode());
        $this->assertStringContainsString(self::STYLESHEET, $response->getBody());
        $this->assertStringContainsString('<title>Silverstripe - Security</title>', $response->getBody());
    }

    /**
     * A PJAX request (content swapped in by the CMS) takes its title from the X-Title header.
     */
    public function testPjaxRequestToTheProfileGetsTheSiteNameTitle()
    {
        $this->setToneDown('all');
        $this->logInWithPermission('ADMIN');

        $response = $this->get('admin/myprofile', null, ['X-Pjax' => 'Content', 'X-Requested-With' => 'XMLHttpRequest']);

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame(self::SITE_NAME . ' - My Profile', urldecode($response->getHeader('X-Title')));
    }

    /**
     * Without a site title there is no site name to show; the CMS title stays as it was.
     */
    public function testEmptySiteTitleKeepsTheCmsTitle()
    {
        $siteConfig = SiteConfig::current_site_config();
        $siteConfig->Title = '';
        $siteConfig->write();
        $this->setToneDown('no_cms_access');
        $this->logInAs($this->memberWithoutGroups());

        $response = $this->get('admin/myprofile');

        $this->assertStringContainsString(self::STYLESHEET, $response->getBody());
        $this->assertStringContainsString('<title>Silverstripe - My Profile</title>', $response->getBody());
    }

    /**
     * Any value other than the two documented ones is "off", never "on for everyone".
     */
    public function testUnknownValueIsOff()
    {
        $this->setToneDown('yes please');
        $this->logInAs($this->memberWithoutGroups());

        $response = $this->get('admin/myprofile');

        $this->assertStringNotContainsString(self::STYLESHEET, $response->getBody());
        $this->assertStringContainsString('<title>Silverstripe - My Profile</title>', $response->getBody());
    }

    private function setToneDown($value): void
    {
        Config::modify()->set(CMSProfileBrandingExtension::class, 'tone_down', $value);
    }

    /**
     * A front-end member: signed in, in no group, so no CMS_ACCESS_* permission at all.
     */
    private function memberWithoutGroups(): Member
    {
        $member = Member::create([
            'FirstName' => 'Front',
            'Surname' => 'End',
            'Email' => 'frontend-member@example.com',
        ]);
        $member->write();

        return $member;
    }
}
