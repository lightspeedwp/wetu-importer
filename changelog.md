# Change log
#
## [[1.5.6]]() - unreleased

### Fixed
- WETU API error responses, non-200 responses, invalid JSON and records missing expected fields are treated as failures during automated syncs, manual imports, destination and country lookups, image requests and search requests. No content is written, the stored modified date is kept, and the reason is logged and shown to the administrator, including when the API key has no access to the requested content.
- Import updates never replace non-empty content, excerpt, title or meta with an empty value, and failed items do not have their post status changed.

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
- Scheduled syncs run at 01:00 in the site time zone.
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
