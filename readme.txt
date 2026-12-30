=== Wetu Content Importer  ===
Contributors: lightspeedwp, wetudev, feedmymedia , krugazul
Donate link: https://lightspeedwp.agency/donate/
Tags: lsx, tour operator, travel, tourism, itinerary
Requires at least: 6.7
Tested up to: 7.0
Requires PHP: 8.3
Stable tag: 1.5.5
License: GPLv3
License URI: http://www.gnu.org/licenses/gpl-3.0.html

Integrate with the Wetu Tour Operator system to import destination, accommodation, and tour content into the Tour Operator plugin format.

== Description ==
Wetu Content Importer integrates with the Wetu Tour Operator system to import destinations, accommodations, and tour content directly into the Tour Operator plugin format. This enables a seamless workflow for travel and tourism websites, ensuring rich itineraries and consistent data structures within your WordPress site.

**Key Features:**
- Imports Wetu destinations, accommodations, and tours.
- Aligns imported data to Tour Operator plugin format.
- Fully compatible with the Gutenberg (block) editor.
- Supports background processing for large-scale imports.
- Optional automatic tour sync from Wetu (Enable Sync + Sync Tags), with a WETU Sync column, Sync Status panel and Retry/Retry All.
- WP-CLI commands `wp wetu sync` and `wp wetu fix-titles`.
- Requires Tour Operator plugin for optimal functionality.

**Minimum Requirements:**
- WordPress 6.7 or higher
- PHP 8.3 or higher
- Tour Operator plugin active
- Action Scheduler (for the automatic sync and background jobs)

== Installation ==
1. Install and activate the [Tour Operator](https://wordpress.org/plugins/tour-operator/) plugin.
2. Download and install Wetu Content Importer from WordPress.org or upload it to `/wp-content/plugins/`.
3. Activate the plugin through the 'Plugins' menu in WordPress.
4. Configure your Wetu API credentials in the plugin’s settings page.
5. Start importing Wetu data into your Tour Operator environment.

== Frequently Asked Questions ==
= Do I need the Tour Operator plugin? =
Yes. The Wetu Content Importer relies on Tour Operator to properly handle and display imported tour data.

= What happens if I don’t meet the minimum requirements? =
You must have WordPress 6.7 or newer and PHP 8.3 or newer. Without these, the plugin may not function as intended. Consider upgrading your environment before using this plugin.

= How does it handle large imports? =
The plugin uses background processing to manage large imports efficiently, preventing timeouts and performance bottlenecks.

== Automatic Sync ==
The automatic sync is configured under **Tools → Import → Wetu Content Importer → Settings** in the **Sync** section:
- **Enable Sync**: turns the automatic sync on. It is off by default.
- **Schedule** and **Sync Hour**: daily or weekly by weekday, at the chosen hour in the site timezone (default daily at 01:00).
- **Sync Tags**: comma-separated WETU tags. Itineraries with any of these tags are synced; the sync needs at least one tag.
- **Tours No Longer in WETU**: **Move to draft** (the default) drafts published tours that are no longer returned by the tagged Wetu list; **Leave alone** keeps them published.

The automatic sync requires Action Scheduler. A **WETU Sync** column on the Tours list shows OK, Failed, Queued, Not in WETU or Not tagged, and the Sync Status panel shows the next/last sync and failed items with **Retry** / **Retry All**. If Wetu returns no itineraries or an error, the sync changes nothing.

== WP-CLI ==
`wp wetu sync <tour>... [--force] [--queue]` imports or updates tours by post ID, WETU itinerary ID or itinerary link. Without `--force` it refuses itineraries that have none of the configured Sync Tags; `--queue` queues the sync with Action Scheduler.

`wp wetu fix-titles [--post_type=<post_type>] [--dry-run]` queues name lookups for accommodation and destinations whose title is still a WETU ID.

== Upgrade Notice ==
= 1.5.3 =
Upgrading from 1.5.2 or earlier: automatic sync is off after the upgrade because **Enable Sync** and **Sync Tags** are new settings. An existing `lsx_wetu_master_sync` WP-Cron event is cleared on the first request and an admin notice is shown; the previous hardcoded tag was `Website`. Set your Sync Tags and review **Tours No Longer in WETU** (default **Move to draft**) before enabling sync. The minimum PHP version check now enforces PHP 8.3 or higher, matching the plugin header.

== Changelog ==
= 1.5.3 =
* Added configurable automatic tour sync, WETU Sync column, Sync Status panel, background image job, WP-CLI `wp wetu sync` and `wp wetu fix-titles`.
* Added `lsx_wetu_sync_plan` and `lsx_wetu_sync_missing_images` filters.
* "Tours No Longer in WETU" defaults to **Move to draft**; upgrades that clear a legacy schedule show an admin notice.
* Added authorization checks to search/import AJAX actions and settings; removed `wp_ajax_nopriv_*` registrations; masked the saved API key.
* Escaped AJAX list rows; corrected tour search AND/OR matching.
* Requires PHP 8.3 or higher.
See `changelog.md` for the complete history.

== Screenshots ==
1. **Wetu Import Settings:** Easily configure and manage your Wetu API credentials.
2. **Imported Destinations:** View imported locations seamlessly integrated into Tour Operator.
3. **Itinerary Blocks:** Display your itineraries in beautiful, Gutenberg-compatible layouts.
