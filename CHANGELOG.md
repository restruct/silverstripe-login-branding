# Changelog

## 2.2.0 (unreleased)

- Added: an opt-in toned-down CMS profile (`admin/myprofile`) for members who are sent there but
  are not CMS users. `CMSProfileBrandingExtension.tone_down` (default `false`) set to
  `'no_cms_access'` (members whose CMS menu would be empty) or `'all'` (every member) hides the
  menu list, the Silverstripe logo and the help menu on the profile, and puts the site name
  (`SiteConfig.Title`) in the browser title instead of the CMS application name. The site name,
  the member's name and the log-out link stay; the profile form, save button, sudo-mode prompt and
  MFA fields are untouched. It also applies when the profile is opened from another CMS section
  without a page load. The module does not open the profile itself: that is
  `CMSProfileController.required_permission_codes: false` in the project (or
  `restruct/silverstripe-mfa-bundle` 1.13+). See the README section "A toned-down CMS profile for
  front-end members".

## 2.1.1 (2026-10-12)

- Added `restruct/silverstripe-favicons` to `suggest`: it generates the favicon, touch icons and web
  manifest from one PNG and adds the tags to the login pages, the CMS and the site.

## 2.1.0 (2026-09-29)

- Added: a notice on Security pages (login, lost password, ...) once the page's security token has
  expired, so the user refreshes before typing credentials the form would reject. Checked when the
  tab becomes visible, regains focus or comes back from the back/forward cache, through a new
  `Security/checktoken` endpoint that never creates a token or starts a session. Each check
  resumes an existing session (like the CMS keep-alive ping), so periodic checks are off by
  default: `expired_notice_interval` (seconds, default 0) enables them, and they stay off while
  `LeftAndMain.session_keepalive_ping` is false. On by default; set
  `SecurityBrandingExtension.expired_notice: false` to turn it off. Translations for `en` and `nl`.
  See the README section "Expired login page notice". (#3)
- `client/` is now exposed through `silverstripe/vendor-plugin` (`extra.expose`).

## 2.0.0 (2026-09-24)

Silverstripe 5 and 6. Silverstripe 4 is dropped, which is why this is a major release; there are no
other breaking changes. See [UPGRADING.md](UPGRADING.md).

### Breaking

- **Silverstripe 4 is no longer supported.** `silverstripe/framework` is now `^5 || ^6` (was
  `^4 || ^5 || ^6`) and PHP `^8.1`. Silverstripe 4 projects keep resolving the `1.x` tags.
- `silverstripe/login-forms` is constrained to `^5 || ^6` instead of `@stable`, so a future
  login-forms major is not picked up before this module has been checked against it.

### Fixed

- **Silverstripe 6: `LoginIconTemplateAvailable()` could fatal when called directly** with "Call to
  undefined method SSViewer::hasTemplate()". Its Silverstripe 6 branch was guarded by
  `ClassInfo::exists()` on the template engine class written with a leading backslash, which never
  matches the class manifest and does not autoload, so whenever the engine had not been loaded yet
  the Silverstripe 5 call ran instead. The login page itself was not affected in practice: the
  module's only caller is the login `AppHeader.ss` template, which runs during a template render,
  when the engine is already loaded. A call from PHP code before any template has rendered did
  fatal. It now asks the injected `TemplateEngine` service, which also honours a project that
  replaces the template engine.
- **Silverstripe 6: `application_name_overrides_title` did nothing.** It relied on SiteConfig's
  `updateCurrentSiteConfig` hook, which `silverstripe/siteconfig` 6 no longer calls, so
  `$SiteConfig.Title` kept showing the stored title.
- **Silverstripe 5: `application_name_overrides_title` could overwrite the stored site title.**
  The override was assigned after the record loaded, which marked it as changed, so any `write()`
  of the current SiteConfig - for example saving Settings with the Title field removed - stored the
  application name as the title.

  Both title-override fixes apply the override while the record is loaded (DataObject's
  `augmentHydrateFields` extension point), on both majors. It no longer marks the record as changed
  and is never written back, including by `forceChange()->write()`, which marks every field as
  changed: the extension writes the stored title in that case (`onBeforeWrite()`) and re-applies
  the override in memory afterwards. A title typed in Settings (with
  `application_name_clear_fields: false`) is still stored.
  `SiteConfigBrandingExtension::updateCurrentSiteConfig()` is kept as a deprecated no-op.

### Added

- A behavioural test suite (`tests/`) covering both extensions, every config option and the
  rendered login page, run in CI against Silverstripe 5 and 6.
- README: requirements, installation, a version compatibility table, a reference table of the
  login branding options, and the previously undocumented `hide_cms_page_permissions` option.
- `funding` in `composer.json`.

### Open

- Issue #1 (fall back to `SiteConfig.Title` / `application_name` when `app_brand` is not set) is a
  feature request and is not part of this release.

## 1.1.0

- `hide_cms_page_permissions` config: remove page permission fields from SiteConfig.

## 1.0.0

- `SiteConfigBrandingExtension`: optionally use `LeftAndMain.application_name` as the admin site
  name instead of `SiteConfig.Title`.
