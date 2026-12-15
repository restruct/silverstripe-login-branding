<?php

namespace Restruct\LbBrowser;

use Restruct\SilverStripe\AdminBranding\SecurityBrandingExtension;
use SilverStripe\Control\Cookie;
use SilverStripe\Control\HTTPRequest;
use SilverStripe\Control\Middleware\HTTPMiddleware;
use SilverStripe\Core\Config\Config;

/**
 * BROWSER-TEST FIXTURE ONLY - lets one spec see the module CONFIGURED without changing the defaults
 * every other spec checks: a request carrying the cookie lb-browser-variant=configured gets the
 * options below for that request only, as if a project had set them in YAML. Likewise the cookie
 * lb-tone-down=no_cms_access|all sets CMSProfileBrandingExtension.tone_down for that request
 * (specs/cms-profile.spec.ts); without it the setting keeps its default (off). Registered as a
 * Director middleware by fixtures/_config/variant.yml.
 *
 * The runner copies tests/browser/fixtures/ into the scratch host's app/; in the module itself it
 * sits behind tests/browser/_manifest_exclude, so no real install ever loads it.
 */
class LbBrowserVariantMiddleware implements HTTPMiddleware
{
    public const COOKIE = 'lb-browser-variant';

    public const TONE_DOWN_COOKIE = 'lb-tone-down';

    /**
     * Class and values by name rather than by ::class and constants, so this fixture also loads
     * against a checkout without that class (the must-fail control of specs/cms-profile.spec.ts).
     */
    public const TONE_DOWN_CLASS = 'Restruct\\SilverStripe\\AdminBranding\\CMSProfileBrandingExtension';

    public const TONE_DOWN_VALUES = ['no_cms_access', 'all'];

    public const CONFIGURED = [
        # HTML on purpose: the template prints app_brand RAW.
        'app_brand' => 'Acme <em>Intranet</em>',
        'include_icon' => false,
        'built_by' => 'Built by <a href="https://example.org/">Example Studio</a>',
        # Empty: no powered-by line, and so no line break between the two credits.
        'powered_by' => '',
    ];

    public function process(HTTPRequest $request, callable $delegate)
    {
        if (Cookie::get(self::COOKIE) === 'configured') {
            foreach (self::CONFIGURED as $key => $value) {
                Config::modify()->set(SecurityBrandingExtension::class, $key, $value);
            }
        }
        # Only the two documented values; anything else leaves the default in place.
        $toneDown = Cookie::get(self::TONE_DOWN_COOKIE);
        if (in_array($toneDown, self::TONE_DOWN_VALUES, true)) {
            Config::modify()->set(self::TONE_DOWN_CLASS, 'tone_down', $toneDown);
        }
        return $delegate($request);
    }
}
