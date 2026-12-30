# Change log
#
## [[1.5.5]]() - 2026-12-30

### Fixed
- Image imports no longer request Wetu's `raw` ImageHandler mode (returns HTTP 500). When `raw` is selected, the importer uses the height-scaled mode (`h`) at the configured width/height, as releases before 1.5.4 did.
- Existing gallery, room, featured and banner images are kept when a replacement download fails (no deletion before a successful download).
- Image cleanup no longer deletes attachments still referenced elsewhere (featured images, galleries, room `units` galleries, banner/image meta fields, post content ID classes/file URLs, term meta, options).
- Re-importing the same item reuses unchanged images (matched by Wetu `url_fragment` / `lsx_wetu_id`) instead of creating duplicate attachments, with Replace Images on or off. Existing duplicates are not mass-deleted.
- Room images are no longer removed when a Wetu room image fails to download.
- Older images without stored size metadata are reused by Wetu handler mode (height for `h`, width for `w`, exact for others) instead of being downloaded again.
- When Wetu sends no images for a room, the room's existing gallery is kept and not treated as replaced.
- Tour re-import keeps itinerary day images when itinerary meta is stored as a single wrapped array.
- Tour re-import keeps unticked itinerary fields instead of clearing them.
- Itinerary re-import keeps unticked fields when saved day titles contain no day numbers.
- Manually re-importing an existing tour keeps its draft/pending/private/scheduled status.
- Accommodation re-import no longer duplicates spoken languages, visitor types or special interests.
- Importing a tour with no content boxes ticked no longer causes a PHP error.
- Tour import no longer creates a duplicate accommodation when the existing one is pending, private or scheduled.
- Tour search finds imported tours beyond the first 500 and matches Wetu IDs case-insensitively.
- Accommodation rating authority is saved as the Tour Operator option value so it stays selected.
- Itinerary featured images with a bare ID or `https://<id>` are normalized and the featured image ID is set.
- A newly created continent term is assigned to its destination.
- Automated tour sync accepts integer or string WETU modified dates, so tours are not re-synced on every run.
- Automated pin sync reads the modified date from list or single-item responses and accepts integer or string dates.
- Automated syncs with no team selection no longer remove existing team assignments.
- When custom titles are enabled, posts whose title is still the WETU ID placeholder are renamed on re-import.
- Settings screen values take precedence over legacy `_lsx-to_settings` values when settings have been saved.
- The Title checkbox is always shown on import screens. With custom titles disabled, titles are still updated on every import, as before.
- Scheduled syncs run at the configured Sync Hour in the site time zone (default 01:00).
- Automated pin sync no longer marks a draft placeholder as imported before the first import succeeds.
- Accommodation and destination re-imports keep draft, pending, private or scheduled status for posts that were fully imported before; draft placeholders without an import date are published.
- Importer term creation sets a temporary thumbnail nonce so Tour Operator term hooks do not block imports.
- Declared the image scaling URL property to avoid PHP 8.2+ dynamic property deprecation notices.
- Guarded missing tour tag data to avoid an undefined array key warning during import.

## [[1.5.4]](https://github.com/lightspeeddevelopment/wetu-importer/releases/tag/1.5.4) - 2026-12-29

**Action needed:** PHP 8.3 is now required. Please check that your own Wetu API key is entered under Tools -> Import -> Wetu Content Importer -> Settings. A `WETU_API_KEY` constant, when defined, is used instead of the saved setting.

### Changed
- PHP 8.3 is now the minimum supported version (tested up to WordPress 7.2).
- Automated syncs skip Wetu API requests when no API key is configured and record a clear log/status message instead of failing silently.
- The automated master sync follows the Sync -> Schedule setting and is cleared on deactivation.

### Fixed
- A failed Wetu tour list request no longer queues every published tour for sync.
- Automated pin sync requests are no longer sent with an empty API key.
- Importer searches and imports handle Wetu request errors more safely.
- Imported image descriptions are saved, and temporary files are removed when an image import fails.
- Destination and accommodation data handling was corrected for missing or invalid values.
- The Refresh link next to Wetu Status now works, and the queue count shows the number of queued items.

### Security
- Searching, importing and saving settings require the appropriate permission; logged-out AJAX handlers are removed.
- Saved settings are sanitised and validated, the API key field is masked on the settings screen, and the settings refresh action is nonce-protected.
- Values received from Wetu are escaped before display in importer result tables.

## [1.5.3]

### Security
- The automated accommodation and destination sync now uses the WETU API key from the importer settings or the `WETU_API_KEY` constant.
- After updating, please check that your own WETU API key is entered in the importer settings.

## [[1.5.2]](https://github.com/lightspeeddevelopment/wetu-importer/releases/tag/1.5.2) - [WIP]

### Added
- WPML support: import a WETU item once per language and the posts are linked as translations. See `docs/wpml-compatibility.md`. TO Reviews and TO Specials aren't covered. ([#267](https://github.com/lightspeedwp/wetu-importer/pull/267))
- Automatic tour sync settings (TSP-33), under **Sync** on the importer settings. **Enable Sync** turns the automatic sync on; it is off by default, and turning it off also cancels sync jobs still waiting. **Sync Hour** sets the hour of the day the sync starts, in the site's timezone (default 01:00), alongside the existing **Schedule** (daily or a day of the week). **Sync Tags** takes the WETU tags to sync, separated by commas; itineraries with any of them are synced, and the sync needs at least one tag. **Tours No Longer in WETU** moves a published tour that has left the tagged list to draft (the default) or leaves it alone.
- The automatic sync now schedules itself from those settings, re-schedules when they change, and is removed when the plugin is deactivated. Before, nothing scheduled it, so it only ran if an old cron entry happened to exist.
- New tagged itineraries in WETU are imported and published by the sync, as a manual import does.
- A **WETU Sync** column on the Tours list (OK, Failed, Queued, Not in WETU or Not tagged, the last sync time and the error). **Not tagged** marks a tour the sync leaves alone because its itinerary has none of the sync tags in WETU, and names the tags; the tour is synced again once it is tagged and a **Sync Status** panel on the importer settings (next and last sync, failed tours, accommodation and destinations, with **Retry** and **Retry All**).
- A separate background job fills in a missing featured image, banner image or gallery after a sync. Images a post already has are not downloaded again.
- Filters `lsx_wetu_sync_plan` and `lsx_wetu_sync_missing_images`.
- WP-CLI command `wp wetu sync <tour>...` imports or updates tours from WETU now, by tour post ID, WETU itinerary ID or itinerary link, with the same fields and settings as the automatic sync. It refuses an itinerary with no sync tag in WETU, because the automatic sync would not keep it up to date, unless `--force` is passed. `--queue` queues the sync with Action Scheduler instead.
- The automatic sync now respects the importer's content settings, as a manual import does. **Disable Descriptions** keeps tour, accommodation and destination descriptions, and **Disable Excerpts** keeps accommodation excerpts; a new post still gets them. **Enable Custom Titles** keeps titles. **Disable Featured Image** and **Disable Banner Image** stop the image job filling in destination images. A tour's featured and banner images are only set when it has none, which in practice means when it is new.
- Checkbox/radio button option for "AND" search logic in Tour search (Match All Keywords).
- UI and backend support for searching by full keyphrase or any keywords.
- Allowing the tours to be searched by the WETU "Identifier".
- "Title" now appears as a selectable sync option in the importer UI for accommodation, destinations, and tours when the corresponding "disable title" setting is enabled — allowing per-run opt-in to overwrite the post title even when auto-sync of titles is off.
- `README.md` added with plugin details, features, installation instructions, and FAQs.
- English (`en_EN`/`en_US`) `.po`/`.mo` language files added, and `languages/lsx-wetu-importer.pot` regenerated to match current strings.
- Sentry release workflow (TO-271). Tour Operator reports this plugin's errors from developers' local sites with the release `wetu-importer@<version>+<short commit>`. Each push now creates that release in the `tour-operator-server` and `tour-operator-frontend` projects, with linked commits for suspect commits. The workflow skips itself until the `TO_EXTENSIONS_ACTIONS` secret is set.

### Updated
- The automatic sync no longer publishes a tour it moved to draft once an editor has changed the tour's status, even if it is a draft again. ([#268](https://github.com/lightspeedwp/wetu-importer/pull/268))
- The importers now share their search, import, WETU request and import screen code. They work as before. ([#266](https://github.com/lightspeedwp/wetu-importer/pull/266))
- Tests now cover full tour, accommodation and destination imports, searches and the import screens. The plugin starts from its main file, at the same moment as before. ([#265](https://github.com/lightspeedwp/wetu-importer/pull/265))
- Tour, accommodation and destination imports, and the settings and welcome screens, now share code that was repeated. They work as before. ([#263](https://github.com/lightspeedwp/wetu-importer/pull/263))
- The importers now share one permission check for searching and importing. Saving the settings without permission shows an error instead of doing nothing. ([#264](https://github.com/lightspeedwp/wetu-importer/pull/264))
- Renovate now handles dependency updates, set by `renovate.json`: weekly on Monday mornings (Africa/Johannesburg) for npm, Composer and GitHub Actions, with a weekly lock-file refresh. Major updates and lock-file refreshes open as draft pull requests, and Mergify only merges a Renovate pull request once Node.js CI passes on Node 24 and 26.
- Node.js CI runs on pull requests into `develop` as well as `master`. The `Cancel` workflow, which failed on every run because GitHub disabled the `set-env` command, is replaced by a `concurrency` group.
- Minimum required PHP version raised to 8.2 (only non-EOL versions supported).
- JS and PHP logic to support new search logic parameter.
- Styles for search logic UI.
- Text domain added/corrected on translation function calls across the accommodation, tours, banner-integration, and main importer classes for proper localisation; `load_plugin_textdomain()` simplified to use WordPress auto-discovery.
- `.distignore` updated to exclude development-only files from the release package.
- Node.js CI tests Node 24 (Maintenance LTS) and 26 (Active LTS); Node 22 is no longer tested. Mergify waits for those two checks before merging a Renovate pull request.
- `10up/action-wordpress-plugin-deploy` is pinned to the commit for `2.3.0` instead of its moving `stable` branch, and the Sentry release workflow uses `getsentry/action-release` v3.9.2. The deploy workflow now declares a read-only `contents` token and does not persist checkout credentials.
- Composer development dependencies updated: `phpunit/phpunit` 13.5.4, `nikic/php-parser` 5.10.0 and the `sebastian/*` packages.

### Removed
- Unused files, the `LSX_WETU_Importer_Banner_Integration` class and unused public properties. Check custom code that extends or calls the importer classes. ([#260](https://github.com/lightspeedwp/wetu-importer/pull/260))
- Unused public methods `set_taxonomy()`, `selected()`, `cleanup_posts()` and `get_mobile_accommodation()`. ([#260](https://github.com/lightspeedwp/wetu-importer/pull/260))
- `check_if_image_is_used()` and its calls when choosing tour images, because it never excluded an image. Custom versions of it no longer run. ([#260](https://github.com/lightspeedwp/wetu-importer/pull/260))
- Unused `WETU_Automation` methods `get_current_tours()` and `clear_schedule()`. ([#260](https://github.com/lightspeedwp/wetu-importer/pull/260))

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
- A failed WETU request during a tour sync caused an undefined-variable warning and left no record. A failed sync is now marked **Failed** with the error and is not retried automatically. If WETU's tour list fails or comes back empty, the sync changes nothing, so an outage can't draft every tour.
- The automatic accommodation and destination sync read `last_modified` from the wrong level of WETU's response, so after the first sync it skipped every item.
- Importing a new tour with descriptions selected no longer reads a property of a missing post.
- PHPUnit 13 found no tests, because test file names didn't match their class names. The test files are renamed so `vendor/bin/phpunit` runs them.
- Itinerary `featured_image` values are now normalized to a real attachment URL and ID on every sync, self-healing entries corrupted by WordPress core's URL sanitizer and populating the `featured_image_id` field the itinerary renderer actually reads.
- Minor docblock and formatting fixes in related classes.
- Logic for the `departs_from` field when the tours import, it will now reconnect the destination correctly.
- Title-update guard for accommodation, destination, and tour imports now correctly checks for the presence of the `disable_*_title` option key before reading it, preventing a PHP notice when the option is not yet saved; the existing custom-title state is also respected when the "Title" checkbox is explicitly ticked during a manual sync run.
- Removed the unused `tester_init` action and its associated debug methods from `WETU_Automation`.
- Accommodation room images are no longer downloaded again on every sync (TSP-104). With "Replace Images" on, `attach_image()` never reused an existing image, and `set_room_data()` never removed the old copies, so each sync added up to two new attachments per room (about 157,000 abandoned room images on The Safari Partners). Room images now reuse the accommodation's existing attachment for the same WETU image (`lsx_wetu_id`), via the new `get_existing_wetu_attachment()` helper and a `$reuse_existing` argument on `attach_image()`.
- Room images that a sync drops from a room are now deleted. An image is only deleted if it was imported from WETU, is attached to the accommodation, and is not used as a featured image, gallery image, banner or any other meta value.
- Room image cleanup is now safer. It is skipped when any room image fails to download or the new rooms fail to save, so previous images aren't deleted after a failed sync. Images used in a serialized gallery, banner or room on any other post are kept. A per-accommodation lock (`lock_room_sync()`) stops two imports of the same accommodation from saving rooms at the same time; the second import leaves the rooms for the next sync.

### Security
- `composer/installers` updated from 2.3.0 to 2.4.0, fixing a path traversal when a package controls its install name (GHSA-cq4x-wmwc-7frq). `vendor/` is not part of the released plugin package, so the released plugin is unchanged.
- The automated accommodation and destination sync (`pins_sync_action()`) used a WETU API key written into the code. It now uses the key from the importer settings or the `WETU_API_KEY` constant, through `get_api_key()`, like the other WETU requests.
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
