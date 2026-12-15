<?php

namespace Restruct\LbBrowser;

use SilverStripe\Core\Extension;
use SilverStripe\Security\Member;

/**
 * BROWSER-TEST FIXTURE ONLY - a front-end member: in no group, so without any CMS access, for
 * specs/cms-profile.spec.ts and the README screenshots. Created on db build; its first name, which
 * the spec changes on purpose, is put back on every db build so the screenshots show a plain name.
 * Registered on Member by
 * fixtures/_config/cms-profile.yml; like the other fixtures it sits behind
 * tests/browser/_manifest_exclude in the module itself, so no real install ever loads it.
 */
class LbFrontEndMemberExtension extends Extension
{
    public const EMAIL = 'frontend-member@example.com';

    # Test-only credentials for a scratch host, long and mixed enough for any password policy.
    public const PASSWORD = 'Fr0nt-End-Member-Pass!';

    /**
     * Silverstripe 5 name of the db-build hook.
     */
    public function requireDefaultRecords()
    {
        $this->createFrontEndMember();
    }

    /**
     * Silverstripe 6 name of the db-build hook.
     */
    public function onRequireDefaultRecords()
    {
        $this->createFrontEndMember();
    }

    private function createFrontEndMember(): void
    {
        $existing = Member::get()->filter('Email', self::EMAIL)->first();
        if ($existing) {
            if ($existing->FirstName !== 'Front') {
                $existing->FirstName = 'Front';
                $existing->write();
            }
            return;
        }
        $member = Member::create([
            'FirstName' => 'Front',
            'Surname' => 'End',
            'Email' => self::EMAIL,
        ]);
        $member->write();
        $member->changePassword(self::PASSWORD);
    }
}
