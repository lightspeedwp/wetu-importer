# Change log
#
## [[1.5.3]](https://github.com/lightspeeddevelopment/wetu-importer/releases/tag/1.5.3) - [WIP]

### Upgrade Notes
- Automatic sync is off after upgrading from 1.4.x/1.5.2 because **Enable Sync** and **Sync Tags** are new settings. An existing `lsx_wetu_master_sync` WP-Cron event is cleared on the first request, an admin notice is shown, and the previous hardcoded tag was `Website`. Set the Sync Tags before enabling sync.
- **Tours No Longer in WETU** defaults to **Move to draft**. Change it to **Leave alone** before enabling sync if you do not want existing tours unpublished when they are no longer in the tagged WETU list.
- The minimum PHP version is 8.3 or higher in the plugin header, `readme.txt`, the runtime check and the messages (sites on older PHP are deactivated with a notice instead of failing on newer syntax).
- Updating from 1.5.2 is a behaviour change: AJAX list rows are escaped, search/import AJAX actions require the `import` capability and no longer register `wp_ajax_nopriv_*`, settings saving requires `manage_options`, tour search AND/OR matching is corrected, private tours stay private, and invalid/duplicate data handling below is fixed. See **Behaviour Changes** below.

### Added
- Automatic tour sync settings (TSP-33), under **Sync** on the importer settings. **Enable Sync** turns the automatic sync on; it is off by default, and turning it off also cancels sync jobs still waiting. **Sync Hour** sets the hour of the day the sync starts, in the site's timezone (default 01:00), alongside the existing **Schedule** (daily or a day of the week). **Sync Tags** takes the WETU tags to sync, separated by commas; itineraries with any of them are synced, and the sync needs at least one tag. **Tours No Longer in WETU** leaves a published tour that has left the tagged list alone (the default) or moves it to draft when **Move to draft** is selected.
- The automatic sync now schedules itself from those settings, re-schedules when they change, and is cleaned up when the plugin is deactivated (master cron, scheduled options, queue option and the plugin's Action Scheduler hooks). Before, nothing scheduled it, so it only ran if an old cron entry happened to exist.
- New tagged itineraries in WETU are imported and published by the sync, as a manual import does.
- A **WETU Sync** column on the Tours list (OK, Failed, Queued, Not in WETU or Not tagged, the last sync time and the error). **Not tagged** marks a tour the sync leaves alone because its itinerary has none of the sync tags in WETU, and names the tags; the tour is synced again once it is tagged and a **Sync Status** panel on the importer settings (next and last sync, failed tours, accommodation and destinations, with **Retry** and **Retry All**).
- A separate background job fills in a missing featured image, banner image or gallery after a sync. Images a post already has are not downloaded again.
- Filters `lsx_wetu_sync_plan` and `lsx_wetu_sync_missing_images`.
- WP-CLI command `wp wetu sync <tour>...` imports or updates tours from WETU now, by tour post ID, WETU itinerary ID or itinerary link, with the same fields and settings as the automatic sync. It refuses an itinerary with no sync tag in WETU, because the automatic sync would not keep it up to date, unless `--force` is passed. `--queue` queues the sync with Action Scheduler instead.
- WP-CLI command `wp wetu fix-titles [--post_type=<post_type>] [--dry-run]` queues name lookups for accommodation and destinations whose title is still a WETU ID.
- The automatic sync now respects the importer's content settings, as a manual import does. **Disable Descriptions** keeps tour, accommodation and destination descriptions, and **Disable Excerpts** keeps accommodation excerpts; a new post still gets them. **Enable Custom Titles** keeps titles. **Disable Featured Image** and **Disable Banner Image** stop the image job filling in destination images. A tour's featured and banner images are only set when it has none, which in practice means when it is new.
- Sentry release workflow (TO-271). Tour Operator reports this plugin's errors from developers' local sites with the release `wetu-importer@<version>+<short commit>`. Each push now creates that release in the `tour-operator-server` and `tour-operator-frontend` projects, with linked commits for suspect commits. The workflow skips itself until the `TO_EXTENSIONS_ACTIONS` secret is set.

### Updated
- Renovate now handles dependency updates, set by `renovate.json`: weekly on Monday mornings (Africa/Johannesburg) for npm, Composer and GitHub Actions, with a weekly lock-file refresh. Major updates and lock-file refreshes open as draft pull requests, and Mergify only merges a Renovate pull request once Node.js CI passes on Node 24 and 26.
- Node.js CI runs on pull requests into `develop` as well as `master`. The `Cancel` workflow, which failed on every run because GitHub disabled the `set-env` command, is replaced by a `concurrency` group.
- The minimum PHP version is now 8.3 or higher everywhere: plugin header, `readme.txt`, runtime compatibility check and messages.
- The Settings screen now removes the unused Image Scaling, Accommodation Images and Featured Images controls; the Scaling mode is now read from the `scaling` option (it previously read a non-existent `cropping` option).
- Node.js CI tests Node 24 (Maintenance LTS) and 26 (Active LTS); Node 22 is no longer tested. Mergify waits for those two checks before merging a Renovate pull request.
- `10up/action-wordpress-plugin-deploy` is pinned to the commit for `2.3.0` instead of its moving `stable` branch, and the Sentry release workflow uses `getsentry/action-release` v3.9.2. The deploy workflow now declares a read-only `contents` token and does not persist checkout credentials.
- Composer development dependencies updated: `phpunit/phpunit` 13.5.4, `nikic/php-parser` 5.10.0 and the `sebastian/*` packages.

### Removed
- Unused files, the `LSX_WETU_Importer_Banner_Integration` class and unused public properties `$import_scaling_url`, `$scale_images`, `$attachment_urls`, `$cleanup_posts`, `$relation_meta`, `$accommodation_settings`, `$tour_settings`, `$destination_settings` and `$debug_enabled`. Check custom code that extends or calls the importer classes. ([#260](https://github.com/lightspeedwp/wetu-importer/pull/260))
- Unused public methods `set_taxonomy()`, `selected()`, `cleanup_posts()` and `get_mobile_accommodation()`. ([#260](https://github.com/lightspeedwp/wetu-importer/pull/260))
- `check_if_image_is_used()` and its calls when choosing tour images, because it never excluded an image. Custom versions of it no longer run. ([#260](https://github.com/lightspeedwp/wetu-importer/pull/260))
- Unused `WETU_Automation` methods `get_current_tours()` and `clear_schedule()`. ([#260](https://github.com/lightspeedwp/wetu-importer/pull/260))
- Unused minified assets `assets/js/datatables.min.js`, `assets/js/lsx-wetu-importer.min.js`, `assets/css/datatables.min.css`, `assets/css/datatables.css`, the banner/connect button JavaScript, and `package.json.bak`.
- Unused settings controls `image_scaling`, `accommodation_images_cron` and `accommodation_images_cron_featured`.

### Fixed
- Imports no longer stop with a fatal error on sites where PHP can't write to `/tmp`, such as WordPress Studio. If an image can't be saved, only that image is skipped. ([#261](https://github.com/lightspeedwp/wetu-importer/pull/261))
- Newly downloaded WETU images now get a caption: the section name or, without one, the description. Images already on the site keep their captions. ([#261](https://github.com/lightspeedwp/wetu-importer/pull/261))
- Importing a tour with no content boxes ticked no longer stops with a PHP error. ([#261](https://github.com/lightspeedwp/wetu-importer/pull/261))
- `wp wetu sync` printed tour titles with HTML entities, such as `&#8211;` for an en dash. It now prints them as plain text.
- A tour sync started on its own, from **Retry** or `wp wetu sync --queue`, saved the tour's accommodation and destinations for an update that only the main sync scheduled, so with **Enable Sync** off they were never updated. The tour sync now schedules that update itself.
- When importing a new tour failed after the tour was created, the failure was recorded against the WETU ID only, so the tour showed no error. It is now recorded on the tour, and the next sync retries it.
- Without Action Scheduler, a tour with missing images was saved and then marked failed, because the image job could not be queued. The image job is now skipped.
- Syncing a tour outside wp-admin (from WP-Cron, Action Scheduler or WP-CLI) failed with `in_array(): Argument #2 ($haystack) must be of type array, null given` when it saved the price. The importer read Tour Operator's post connections from its admin class, which only fills them in wp-admin; it now reads the list Tour Operator always fills.
- The automatic tour sync recorded a tour as synced before the sync ran, and stored the date in two formats, so changed tours could be skipped. A tour is now marked synced only after it saves, with WETU's modified date as a timestamp; both old formats are still read.
- The tour list request sent no tag to WETU, so the sync worked from every itinerary the account owns. It now sends each sync tag.
- A failed WETU request during a tour sync caused an undefined-variable warning and left no record. A failed sync is now marked **Failed** with the error and is retried by the next automatic sync. If WETU's tour list fails or comes back empty, the sync changes nothing, so an outage can't draft every tour.
- The automatic accommodation and destination sync read `last_modified` from the wrong level of WETU's response, so after the first sync it skipped every item.
- Importing a new tour with descriptions selected no longer reads a property of a missing post.
- PHPUnit 13 found no tests, because test file names didn't match their class names. The test files are renamed so `vendor/bin/phpunit` runs them.
- Itinerary `featured_image` values are now normalized to a real attachment URL and ID on every sync, self-healing entries corrupted by WordPress core's URL sanitizer and populating the `featured_image_id` field the itinerary renderer actually reads.
- Accommodation room images are no longer downloaded again on every sync (TSP-104). With "Replace Images" on, `attach_image()` never reused an existing image, and `set_room_data()` never removed the old copies, so each sync added up to two new attachments per room. Room images now reuse the accommodation's existing attachment for the same WETU image (`lsx_wetu_id`), via the new `get_existing_wetu_attachment()` helper in `set_room_data()` (the public `attach_image()` signature is unchanged).
- Room images that a sync drops from a room are now deleted. An image is only deleted if it was imported from WETU, is attached to the accommodation, and is not used as a featured image, gallery image, banner or any other meta value (including options and user meta).
- Room image cleanup is now safer. It is skipped when any room image fails to download or the new rooms fail to save, so previous images aren't deleted after a failed sync. Images used in a serialized gallery, banner or room on any other post are kept. A per-accommodation lock (`lock_room_sync()`) stops two imports of the same accommodation from saving rooms at the same time; the second import leaves the rooms for the next sync, and the lock is always released.

### Security
- `composer/installers` updated from 2.3.0 to 2.4.0, fixing a path traversal when a package controls its install name (GHSA-cq4x-wmwc-7frq). `vendor/` is not part of the released plugin package, so the released plugin is unchanged.
- The automated accommodation and destination sync (`pins_sync_action()`) now uses the WETU API key from the importer settings or the `WETU_API_KEY` constant, through `get_api_key()`, like the other WETU requests.
- AJAX search/import actions are only registered for authenticated users and require `current_user_can( 'import' )` in `LSX_WETU_Importer::process_ajax_search()` / `process_ajax_import()`.
- `LSX_WETU_Importer_Settings::save_options()` now requires `current_user_can( 'manage_options' )`, unslashes input before sanitising, keeps the saved API key when the field is blank, masks the key in the form, clears cached tour data after settings changes and writes a neutral audit log line (user ID only). The `WETU_API_KEY` constant remains an intentional override.
- AJAX list rows in the Accommodation, Destination and Tours importers are escaped with `esc_attr()`/`esc_html()` before being inserted into the DOM.
- Outbound WETU URLs encode the API key and WETU IDs; `update_options()` validates `WP_Error`, HTTP status, JSON and WETU `error` payloads; the GET `refresh_tours` refresh uses a nonce.
- `set_term()` no longer echoes term errors into AJAX responses and returns `0` instead of indexing a `WP_Error`; image download checks `preg_match()`, `WP_Filesystem::move()` and logs sideload failures.

### Behaviour Changes
- **Tours No Longer in WETU** defaults to **Move to draft**; select **Leave alone** to keep published tours published when they are absent from the tagged WETU list.
- **Upgrade notice:** when an existing master sync event is cleared because the new schedule option was absent, `lsx_wetu_sync_upgrade_notice` is set and administrators see a warning notice until settings are saved.
- **AJAX authorization:** search/import actions require the `import` capability and `wp_ajax_nopriv_*` hooks were removed. Settings saving requires `manage_options`. Existing users without those capabilities lose those actions/links.
- **Escaping:** AJAX list rows are now HTML-escaped; titles or WETU values containing raw HTML are displayed as text instead of markup.
- **Tour search:** "Match All Keywords" now requires every non-empty keyphrase to match, and "Match Any Keywords" matches any; `$logic` defaults to `or` when omitted. Search results for bulk searches can differ from earlier releases.
- **Post status:** syncing a private tour keeps it private (all three importers use `lsx_wetu_get_synced_post_status()`); drafts/pending posts are still synced to publish when a sync runs on them.
- **Itinerary images:** `get_current_itinerary_images()` now reads both a one-day-per-meta-row layout and the single day-list row written by `set_itinerary_day()`, so existing day featured images are carried forward and get `featured_image_id` on the next sync.
- **Data corrections:** first connection saves no longer store an empty string element (`save_merged_field()`); newly created continent terms are assigned; map points no longer include a trailing empty pair; the Ref column is sortable by `lsx_wetu_ref`; placeholder-title failures and sync errors are written to the PHP error log.
- **Image reuse:** when **Replace Images** is off, `attach_image()` now reuses a matching attachment already found for the post (previously a saved empty option was treated as present, so reuse never happened).
- **Sync status:** a last run with status `off` shows grey "Off" instead of green "OK"; Retry links are hidden from users without `manage_options`; failed-item IDs are cached for 60 seconds and invalidated by `set_status()`.

### Developer / Test notes
- Public `attach_image()` keeps its original 4-argument signature; `is_image_being_used()` keeps its original 2-argument signature and the ignored-meta variant is the new `is_image_being_used_excluding( $image_id, $post_id, $ignore_meta_key )`.
- A self-contained test suite was added under `tests/` (no WordPress, network or PHPUnit required): run `php tests/run-tests.php`. CI runs it on PHP 8.3, 8.4, 8.5 and 8.6 in `.github/workflows/php-checks.yml`.
- `.distignore` and `uninstall.php` were added; uninstall removes plugin options, transients and lock options, and keeps imported content.

## [[1.5.2]](https://github.com/lightspeeddevelopment/wetu-importer/releases/tag/1.5.2) - [WIP]

### Added
- Checkbox/radio button option for "AND" search logic in Tour search (Match All Keywords).
- UI and backend support for searching by full keyphrase or any keywords.
- Allowing the tours to be searched by the WETU "Identifier".
- "Title" now appears as a selectable sync option in the importer UI for accommodation, destinations, and tours when the corresponding "disable title" setting is enabled — allowing per-run opt-in to overwrite the post title even when auto-sync of titles is off.
- `README.md` added with plugin details, features, installation instructions, and FAQs.
- English (`en_EN`/`en_US`) `.po`/`.mo` language files added, and `languages/lsx-wetu-importer.pot` regenerated to match current strings.

### Updated
- JS and PHP logic to support new search logic parameter.
- Styles for search logic UI.
- Text domain added/corrected on translation function calls across the accommodation, tours, banner-integration, and main importer classes for proper localisation; `load_plugin_textdomain()` simplified to use WordPress auto-discovery.
- `.distignore` updated to exclude development-only files from the release package.

### Fixed
- Minor docblock and formatting fixes in related classes.
- Logic for the `departs_from` field when the tours import, it will now reconnect the destination correctly.
- Title-update guard for accommodation, destination, and tour imports now correctly checks for the presence of the `disable_*_title` option key before reading it, preventing a PHP notice when the option is not yet saved; the existing custom-title state is also respected when the "Title" checkbox is explicitly ticked during a manual sync run.
- Removed the unused `tester_init` action and its associated debug methods from `WETU_Automation`.

### Security
- SQL injection: the "is image being used" lookup in `class-lsx-wetu-importer.php` now uses `$wpdb->prepare()` with placeholders instead of interpolating `$post_id`/`$image_id` directly into the query.
- Added `ABSPATH` direct-access guard to `class-lsx-wetu-importer.php`.
- Replaced direct `file_put_contents()`/`chmod( $tmp, '777' )` calls with `$wp_filesystem->put_contents()`/`chmod( $tmp, FS_CHMOD_FILE )` when downloading images.
- `$_GET['tab']`/`$_POST['type']` now passed through `wp_unslash()` before sanitisation; added `phpcs:ignore` annotations (with rationale) for the remaining direct-DB and AJAX `print_r()` cases that can't be avoided.
- General testing to ensure compatibility with latest WordPress version (6.8.1).

## [[1.5.1]](https://github.com/lightspeeddevelopment/wetu-importer/releases/tag/1.5.1) - 2025-05-05

### Fixed
- The `Category` selection when selecting tour info to import.

### Updated
- `LSX Tour Operator` references to `Tour Operator`.
- WordPress.org plugin assets and readme.txt
- Documentation Links.

### Security
- General testing to ensure compatibility with latest WordPress version (6.8.1).

## [[1.5.0]](https://github.com/lightspeeddevelopment/wetu-importer/releases/tag/1.5.0) - 2025-02-21

### Added
- A language filter for the Accommodation and Destination content requests, to allow different languages to import.
- Compatability enhancments for the Tour Operator Plugin 2.0.
- Updated plugin headers, URIs, and documentation for clarity and brand consistency.
- Added 'Requires Plugins:' header to ensure Tour Operator dependency is clear.

### Updated
- Updated minimum WordPress requirement to 6.7 and PHP requirement to 8.0.
- Fixed the non associative array errors (PHP)
- Fixed and error with the string and int operators in the tour import class. (PHP)
- Updated the WP_Filesystem call to the new classes.
- Enhanced Wetu API field mapping and data integrity checks.

### Security
- General testing to ensure compatibility with latest WordPress version (6.7).

## [[1.4.2]](https://github.com/lightspeeddevelopment/wetu-importer/releases/tag/1.4.2) - 2023-08-09

### Security
- General testing to ensure compatibility with latest WordPress version (6.3).

## [[1.4.1]](https://github.com/lightspeeddevelopment/wetu-importer/releases/tag/1.4.1) - 2023-04-20

### Added
- Allowing the itineraries to retain any custom images set
- Added in an option to replace any custom itierary images during import.

### Update
- Adding in a verbose error message for failed tours.

### Security
- General testing to ensure compatibility with latest WordPress version (6.2).

## [[1.4.0]](https://github.com/lightspeeddevelopment/wetu-importer/releases/tag/1.4.0) - 2022-12-23

### New Features
- Allowing the import of "mobile" tours and their associated accommodation and destinations.

### Minor Feature Additions
- Added in the option to disable the tours featured image and banner image, to allow for manually assigned images on the site.
- A filter to allow the altering of the tours list from the API `lsx_wetu_tour_refresh_url`

### Updated
- Passing the `lsx_wetu_importer_tour_travel_styles` filter with the current tour ID and WETU Importer object.

### Security
- General testing to ensure compatibility with latest WordPress version (6.1.1).

## [[1.3.8]](https://github.com/lightspeeddevelopment/wetu-importer/releases/tag/1.3.8) - 2022-02-02

### Updated
- Updated the https://datatables.net/ JS an CSS to the latest version.

### Security
- General testing to ensure compatibility with latest WordPress version (5.9).
- Converted the changelog.txt to changelog.md

## [[1.3.7]](https://github.com/lightspeeddevelopment/wetu-importer/releases/tag/1.3.7) - 2021-06-23

### Added 
- An exclusion for the "Missing Point" accommodation. 

## [[1.3.6]](https://github.com/lightspeeddevelopment/wetu-importer/releases/tag/1.3.6) - 2021-05-05

### Fixed 
- Fixing the importing of the accommodation banner.

### Code Quality
- Updating the code structure using PHPCS and PHPCBF

## [[1.3.5]](https://github.com/lightspeeddevelopment/wetu-importer/releases/tag/1.3.5) - 2021-04-21

### Fixed 
- Removed the conditional statements checking for the LSX Banners plugin.

### Security
- General testing to ensure compatibility with latest WordPress version (5.7).

## [[1.3.4]](https://github.com/lightspeeddevelopment/wetu-importer/releases/tag/1.3.4) - 2021-01-15

### Updated
- Documentation and support links

### Security
- General testing to ensure compatibility with latest WordPress version (5.6).

## [[1.3.3]](https://github.com/lightspeeddevelopment/wetu-importer/releases/tag/1.3.3) - 2020-03-26

### Fixed
- Importer input filter styling.

### Security
- General testing to ensure compatibility with latest WordPress version (5.4).
- General testing to ensure compatibility with latest LSX Theme version (2.7).


## [[1.3.2]](https://github.com/lightspeeddevelopment/wetu-importer/releases/tag/1.3.2) - 2020-02-19

### Added
- Allowing the destinations to import and search for "Areas" as well. 
- Separated the `departs_from` and `ends_in` fields into their own function.
- Moving the API info tooltip to a better position.

### Changed
- Moved the `set_team_member` function to the `LSX_WETU_Importer()` class.

### Fixed
- Fixed an error in the set_country function prohibiting certain tours from completing.
- Fixed the index key of the itinerary accommodation and destinations when importing a mobile safari.


## [[1.3.1]](https://github.com/lightspeeddevelopment/wetu-importer/releases/tag/1.3.1) - 2019-10-02

### Added
- Adding extra instructions on the importer.
- Adding mobile tooltip for documentation.
- Removing the conditional statements removing certain fields when the single template is disabled.
- Added in support for Mobile Safaris.


## [[1.3.0]](https://github.com/lightspeeddevelopment/wetu-importer/releases/tag/1.3.0) - 2019-09-06

### Added
- Added the sortable Reference Column for tours.
*- Added in the reference field to be imported to tours.
- Improved the styling of the Welcome page steps.
- Added in a function to capture the continent sub region.
- Added in datatables.net for pagination and sorting on the lists.
- Added in the ability to define custom titles.
- Added in the option to randomize the featured image that is grabbed from the attached destinations.
- Added in a WETU ID for images which stores the URL fragment from WETU.
- Removed the "All Itineraries" Option from the Tour Importer and set "Personal" as the default.
- Allowing the Destinations to import "Areas" from WETU as well.

### Fixed
- Fixed the sorting of the search results by relevance.
- Fixed the assigning of team and safari brands.
- Fixed the Connecting of destinations during the tour import.
- Fixed the stripping of HTML from the accommodation description.
- Fixed the accommodation description and excerpt not importing.


## [[1.2.1]](https://github.com/lightspeeddevelopment/wetu-importer/releases/tag/1.2.1) - 2019-07-09

### Added
- Removed the TO Maps plugin dependencies.

### Fixed
- Fixed the problem with the empty API key.
- Fixed the WETU tour search.
- Fixed the styling of the search on the accommodation and destination tabs.


## [[1.2.0]](https://github.com/lightspeeddevelopment/wetu-importer/releases/tag/1.2.0) - 2019-06-18

### Added
- Upgraded Wetu API to V8.
- Added in support for the group size and the tags fields.
- Coding Standards Updates
- Added UI enhancements for the Tour Importer Page
- Moved the settings tab to the importer page.

### Fixed
- Updated the 'file_get_contents()' call with 'wp_remote_get()'


## [[1.1.2]]()

### Changed
- Removing the need to index the accommodation and destination items from WETU.
- Changed the Accommodation and Destination search to use the WETU API Search.


## [[1.1.1]]()

### Added
- Added in a destination search which searches the cached "List" from the WETU content API.

### Changed
- Changed the continents taxonomy to only apply to the countries and not the regions.

### Fixed
- Tours no longer use the same destination for the featured and the banner image.


## [[1.1.0]](https://github.com/lightspeeddevelopment/wetu-importer/releases/tag/v1.1.0) - 2019-06-18

### Added
- Added compatibility with Tour Operator 1.1.

### Fixed
- Fixed small issues.


## [[1.0.0]](https://github.com/lightspeeddevelopment/wetu-importer/releases/tag/v1.0.1) - 2016-12-16

### Added
- First Version.
