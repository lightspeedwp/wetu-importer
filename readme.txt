=== Wetu Content Importer ===
Contributors: lightspeedwp, wetudev, feedmymedia , krugazul
Donate link: https://lightspeedwp.agency/donate/
Tags: lsx, tour operator, travel, tourism, itinerary
Requires at least: 6.7
Tested up to: 7.2
Requires PHP: 8.3
Stable tag: 1.5.6
License: GPLv3
License URI: http://www.gnu.org/licenses/gpl-3.0.html

Integrate with the Wetu Tour Operator system to import destination, accommodation, and tour content into the Tour Operator plugin format.

== Description ==
Wetu Content Importer integrates with the Wetu Tour Operator system to import destinations, accommodations, and tour content directly into the Tour Operator plugin format. This enables a seamless workflow for travel and tourism websites, ensuring rich itineraries and consistent data structures within your WordPress site.

**Key Features:**
- Imports Wetu destinations, accommodations, and tours.
- Aligns imported data to Tour Operator plugin format.
- Fully compatible with the Gutenberg (block) editor.
- Supports scheduled background processing for large-scale imports via Action Scheduler.
- Requires Tour Operator plugin for optimal functionality.

**Minimum Requirements:**
- WordPress 6.7 or higher
- PHP 8.3 or higher
- Tour Operator plugin active
- Action Scheduler for scheduled imports and background jobs (provided by a compatible plugin or library)

== Installation ==
1. Install and activate the [Tour Operator](https://wordpress.org/plugins/tour-operator/) plugin.
2. Download and install Wetu Content Importer from WordPress.org or upload it to `/wp-content/plugins/`.
3. Activate the plugin through the 'Plugins' menu in WordPress.
4. Enter your own Wetu API key under Tools -> Import -> Wetu Content Importer -> Settings.
5. Start importing Wetu data into your Tour Operator environment.

== Frequently Asked Questions ==
= Do I need the Tour Operator plugin? =
Yes. The Wetu Content Importer relies on Tour Operator to properly handle and display imported tour data.

= Where do I enter my Wetu API key? =
Open Tools -> Import -> Wetu Content Importer -> Settings and enter your own Wetu API key in the General section. If the `WETU_API_KEY` constant is defined in PHP it overrides the saved setting. When no key is configured, the plugin skips WETU API requests.

= What happens if I don't meet the minimum requirements? =
You must have WordPress 6.7 or newer and PHP 8.3 or newer. Without these, the plugin may not function as intended. Consider upgrading your environment before using this plugin.

= How does it handle large imports? =
The plugin uses Action Scheduler background processing to manage large imports efficiently, preventing timeouts and performance bottlenecks. The Sync -> Schedule setting controls the scheduled master sync when Action Scheduler is available.

== Screenshots ==
1. **Wetu Import Settings:** Easily configure and manage your Wetu API credentials.
2. **Imported Destinations:** View imported locations seamlessly integrated into Tour Operator.
3. **Itinerary Blocks:** Display your itineraries in beautiful, Gutenberg-compatible layouts.

== Changelog ==
= 1.5.6 =
* Fixed: WETU API error responses, non-200 responses, invalid JSON and records missing expected fields are treated as failures during automated syncs, manual imports, destination and country lookups, image requests and search requests.
* Fixed: import updates never replace non-empty content, excerpt, title or meta with an empty value, and failed items do not have their post status changed.

= 1.5.5 =
* Fixed: image imports no longer request Wetu's "raw" ImageHandler mode (which returns HTTP 500). When "raw" is selected, the importer uses the height-scaled mode (h) at the configured width/height, as releases before 1.5.4 did.
* Fixed: existing gallery, room, featured and banner images are kept when a replacement download fails.
* Fixed: image cleanup no longer deletes attachments that are still used elsewhere (featured images, galleries, room images, banner/image meta, post content, term meta, options).
* Fixed: re-importing the same item reuses unchanged images (matched by Wetu URL fragment) instead of creating duplicate attachments, with Replace Images on or off. Existing duplicates are not mass-deleted.
* Fixed: room images are no longer removed when a Wetu room image fails to download.
* Fixed: older images without stored size metadata are reused by Wetu handler mode (height for h, width for w, exact for others) instead of being downloaded again.
* Fixed: when Wetu sends no images for a room, the room's existing gallery is kept and not treated as replaced.
* Fixed: tour re-import keeps itinerary day images when itinerary meta is stored as a single wrapped array.
* Fixed: tour re-import keeps unticked itinerary fields instead of clearing them.
* Fixed: itinerary re-import keeps unticked fields when saved day titles contain no day numbers.
* Fixed: manually re-importing an existing tour keeps its draft, pending, private or scheduled status.
* Fixed: accommodation re-import no longer duplicates spoken languages, visitor types or special interests.
* Fixed: importing a tour with no content boxes ticked no longer causes a PHP error.
* Fixed: tour import no longer creates a duplicate accommodation when the existing one is pending, private or scheduled.
* Fixed: tour search finds imported tours beyond the first 500 and matches Wetu IDs case-insensitively.
* Fixed: accommodation rating authority is saved as the Tour Operator option value so it stays selected.
* Fixed: itinerary featured images with a bare ID or `https://<id>` are normalized and the featured image ID is set.
* Fixed: a newly created continent term is assigned to its destination.
* Fixed: automated tour sync accepts integer or string WETU modified dates, so tours are not re-synced on every run.
* Fixed: automated pin sync reads the modified date from list or single-item responses and accepts integer or string dates.
* Fixed: automated syncs with no team selection no longer remove existing team assignments.
* Fixed: when custom titles are enabled, posts whose title is still the WETU ID placeholder are renamed on re-import.
* Fixed: settings screen values take precedence over legacy `_lsx-to_settings` values when settings have been saved.
* Fixed: The Title checkbox is always shown on import screens. With custom titles disabled, titles are still updated on every import, as before.
* Fixed: scheduled syncs run at the configured Sync Hour in the site time zone (default 01:00).
* Fixed: automated pin sync no longer marks a draft placeholder as imported before the first import succeeds.
* Fixed: accommodation and destination re-imports keep draft, pending, private or scheduled status for posts that were fully imported before; draft placeholders without an import date are published.
* Fixed: importer term creation sets a temporary thumbnail nonce so Tour Operator term hooks do not block imports.
* Fixed: declared the image scaling URL property to avoid PHP 8.2+ dynamic property deprecation notices.
* Fixed: guarded missing tour tag data to avoid an undefined array key warning during import.

= 1.5.4 =
* PHP 8.3 is now required. Please confirm your site runs PHP 8.3 or higher before updating.
* Please check that your own Wetu API key is entered under Tools -> Import -> Wetu Content Importer -> Settings.
* Automated syncs now skip Wetu API requests when no API key is configured and record a clear status/log message instead of failing silently.
* Improved security and reliability: importer actions require the correct permission, settings and requests are validated, and Wetu values are escaped before display.
* Fixed import handling for failed Wetu responses, destination searches, image cleanup, and tour/destination data saving.
* The Refresh link next to Wetu Status now works, and the queue count shows the number of queued items.

= 1.5.3 =
* The automated accommodation and destination sync now uses the Wetu API key configured in the importer settings, or the `WETU_API_KEY` constant when defined.
* Enter your own Wetu API key under Tools -> Import -> Wetu Content Importer -> Settings.

= 1.5.2 =
* Added "AND" search logic and identifier search for tours.
* Added per-run title sync control and updated localisation/assets.
* Fixed destination mapping, title handling, and several import edge cases.

= 1.5.1 =
* Fixed the Category selection when selecting tour info to import.
* Updated references, links, and plugin assets.

== Upgrade Notice ==
= 1.5.5 =
Fixes image import failures when "raw" scaling is selected, prevents image loss on failed downloads, avoids deleting images still used elsewhere, and prevents duplicate image attachments on re-import.

= 1.5.4 =
Requires PHP 8.3 or higher. Please check that your own Wetu API key is entered under Tools -> Import -> Wetu Content Importer -> Settings. Automated syncs will not send Wetu API requests when no key is configured.
