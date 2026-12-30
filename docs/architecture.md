# Architecture Overview

## Plugin bootstrap

`lsx-importer-for-wetu.php` is the plugin's main file. It:

1. Defines constants: `LSX_WETU_IMPORTER_PATH`, `LSX_WETU_IMPORTER_CORE`, `LSX_WETU_IMPORTER_URL`, `LSX_WETU_IMPORTER_VER` (`1.5.3`).
2. Registers `register_activation_hook()` → `LSX_WETU_Importer::register_activation_hook()` and `register_deactivation_hook()` → `lsx_wetu_importer_deactivate()` (clears the master cron, schedule/upgrade-notice/queue options and cancels the plugin's Action Scheduler hooks).
3. Requires `classes/class-lsx-wetu-importer.php`, which at the bottom of the file instantiates the plugin's single global instance:

   ```php
   $lsx_wetu_importer = LSX_WETU_Importer::get_instance();
   ```

   That single line triggers the entire hook-registration cascade for the whole plugin.

## Class map

```text
LSX_WETU_Importer (base/bootstrap + shared helpers, singleton; uses LSX_WETU_Importer_Images trait)
├── LSX_WETU_Importer_Accommodation      (extends LSX_WETU_Importer, "accommodation" tab)
├── LSX_WETU_Importer_Destination        (extends LSX_WETU_Importer, "destination" tab)
└── LSX_WETU_Importer_Tours              (extends LSX_WETU_Importer, "tour" tab)

Standalone classes:
- LSX_WETU_Importer_Welcome              (singleton, "Home" tab)
- LSX_WETU_Importer_Settings             (singleton, "settings" tab)
- LSX_WETU_Importer_Post_Columns         (singleton, tour list-table column/search)
- WETU_Automation                         (singleton, WP-Cron/Action Scheduler background sync)
- WETU_Sync_Rules                         (pure static rules: tags, schedule, plan, date parsing)
- WETU_Placeholder_Titles                 (Action Scheduler jobs filling placeholder titles)
- WETU_Sync_Status                        (Tours list "WETU Sync" column, Sync Status panel, Retry handler)
- WETU_CLI                                 (WP-CLI `wp wetu sync` and `wp wetu fix-titles`)
- LSX_WETU_Importer_Images (trait)        (image download/usage helpers used by the base class)
```

`LSX_WETU_Importer` is not abstract, but it functions as a shared base class: the tab classes (`Accommodation`, `Destination`, `Tours`) extend it directly (`extends LSX_WETU_Importer`) to reuse its API/media/taxonomy/queue helper methods, while `Settings`, `Post_Columns`, `Welcome`, `WETU_Automation`, `WETU_Sync_Rules`, `WETU_Placeholder_Titles`, `WETU_Sync_Status` and `WETU_CLI` are standalone classes (most in the `lsx\wetu_importer\classes` namespace).

Code shared by the importers is in three traits that `LSX_WETU_Importer` uses: images, import steps, and the results list. See [Shared traits](class-lsx-wetu-importer.md#shared-traits).

## Request lifecycle

1. WordPress loads the plugin; loading the class file calls `LSX_WETU_Importer::get_instance()`, which in turn invokes `__construct()`:
   - Hooks `admin_init`, `init`, `admin_enqueue_scripts`, `admin_menu`.
   - `set_variables()` reads options and determines the current tab (`$_GET['tab']` / AJAX `$_POST['type']`) into `$tab_slug`.
   - Requires the other class files.
   - If not on the default (Welcome) tab, registers the two authenticated AJAX actions:
     - `wp_ajax_lsx_tour_importer` → search
     - `wp_ajax_lsx_import_items` → import
2. On `init`, `load_class()` instantiates the correct tab-specific object into `$this->current_importer` based on `$tab_slug`.
3. `register_importer_page()` (on `admin_menu`) registers the plugin with WordPress's built-in importer system (`register_importer()`), so it appears under **Tools → Import**, rendered by `display_page()`.
4. `LSX_WETU_Importer::display_page()` renders the shared page chrome (tab navigation; for tabs other than `default` and `settings`, the post-status sub-nav, plus the Wetu connection status on the Tour tab only) and then delegates to `$this->current_importer->display_page()` for the tab body.
5. Admin JS (search form, import buttons) calls the two AJAX actions, which `LSX_WETU_Importer::process_ajax_search()` / `process_ajax_import()` gate with `current_user_can( 'import' )` and proxy to `$this->current_importer->process_ajax_search()` / `process_ajax_import()`. The subclass handlers still verify the `lsx_wetu_ajax_action` nonce.
6. `WETU_Automation` hooks `init` and reconciles the `lsx_wetu_master_sync` WP-Cron event from the Sync settings on every request; `WETU_Placeholder_Titles::register()` registers its Action Scheduler job; in admin, `WETU_Sync_Status` registers its column/panel/retry hooks; under WP-CLI, `WETU_CLI` registers `wp wetu`.

## Import flow (per content type)

Each tab class (`Accommodation`, `Destination`, `Tours`) follows the same shape:

1. **`process_ajax_search()`** — either filters already-imported/queued local posts by status, or performs a live keyword search against the Wetu Search/List API, and renders result rows via `format_row()`.
2. **`process_ajax_import()`** — persists the admin's "content to sync" checkbox selections to a per-type option (e.g. `lsx_wetu_importer_accommodation_settings`), fetches the full record from the Wetu `Get` API, and delegates to `import_row()`.
3. **`import_row()`** — the core mapping routine: creates or updates the WordPress post (`wp_insert_post`/`wp_update_post`), then passes a list of steps to `run_import_steps()`, which runs the `set_*()` helper methods for the content types that were checked (taxonomies, custom fields, media, related posts).

Tours additionally cascade into creating/linking `accommodation` and `destination` posts per itinerary day (see [class-tours.md](class-tours.md#process_itineraries)), queuing them via `queue_item()` for later sync.

## Cross-cutting concerns (in the base class)

- **Media**: the `LSX_WETU_Importer_Images` trait provides `attach_image()` / `is_image_being_used()` / `get_existing_wetu_attachment()` / `save_temp_image()`, and `attach_external_image2()` downloads and sideloads Wetu-hosted images into the Media Library, with `get_scaling_url()` building Wetu's `ImageHandler` CDN URL. `find_attachments()` pre-loads existing attachments per post to avoid duplicate downloads.
- **Taxonomies**: `set_term()` / `taxonomy_checkboxes()` find-or-create and assign terms. `set_term()` returns `0` when `wp_insert_term()` fails.
- **Custom fields**: `save_custom_field()` is the universal post-meta writer; it detects Tour Operator "connection" meta keys via `get_post_connections()` and delegates to `save_merged_field()` to append rather than overwrite.
- **Import queue**: `queue_item()` / `save_queue()` / `find_current_accommodation()` implement a simple queue (persisted in the `lsx_wetu_importer_que` option) so that importing a tour automatically queues its related accommodation/destinations for later sync (either manually via the Accommodation/Destination tabs, or automatically via `WETU_Automation::que_sync_action()`).
- **Background sync**: `WETU_Automation` (in `classes/class-wetu-automation.php`) uses WP-Cron plus [Action Scheduler](https://actionscheduler.org/) to run the same import logic on the schedule configured in **Sync** settings. The master hook `lsx_wetu_master_sync` runs `run_main_actions()`, which uses `WETU_Sync_Rules::plan()` and queues `lsx_wetu_sync_tour`, `lsx_wetu_sync_new_tour`, `lsx_wetu_sync_que`, `lsx_wetu_sync_pin` and `lsx_wetu_sync_images` actions, reusing the interactive importer classes' `import_row()` methods rather than duplicating mapping logic. `WETU_Placeholder_Titles` queues `lsx_wetu_fill_placeholder_title` jobs in group `lsx_wetu_titles` to fill titles of posts created with their WETU ID as a placeholder.

## Settings & options reference

| Option name | Written by | Read by | Purpose |
|---|---|---|---|
| `lsx_wetu_importer_settings` | `LSX_WETU_Importer_Settings::save_options()` | `lsx_wetu_get_options()` (helper), all tab classes | Global plugin settings (API key, per-CPT toggles, image sizing, cron schedule). |
| `lsx_wetu_importer_accommodation_settings` | `LSX_WETU_Importer_Accommodation::process_ajax_import()` | `set_variables()` | Last-used "content to sync" checkbox selection for Accommodation. |
| `lsx_wetu_importer_destination_settings` | `LSX_WETU_Importer_Destination::process_ajax_import()` | `set_variables()` | Same, for Destination. |
| `lsx_wetu_importer_tour_settings` | `LSX_WETU_Importer_Tours::process_ajax_import()` | `set_variables()` | Same, for Tours. |
| `lsx_wetu_importer_que` | `save_queue()` / `remove_from_queue()` | `set_variables()`, `WETU_Automation::que_sync_action()` | The cross-type import queue. |
| `lsx_ti_tours` (transient) | `LSX_WETU_Importer::update_options()` | `process_ajax_search()` (Tours), `lsx_wetu_get_post_count()`/`lsx_wetu_get_tour_count()` helpers | 4-hour cache of the Wetu tour/itinerary list. |
| `lsx_ti_tours_api_options` | `update_options()` | `update_options_form()` | Which list filter (Personal/Sample) was last used to populate the transient above. |
| `lsx_wetu_sync_schedule` | `WETU_Automation::schedule_main_action()` | `schedule_main_action()` | Last schedule signature (`off` or `schedule\|hour\|timezone`); deleted on deactivation. |
| `lsx_wetu_sync_last_run` | `WETU_Automation::record_run()` | `WETU_Sync_Status::render_panel()` | Last main sync time/status/message/counts. |
| `lsx_wetu_sync_failed_new` | `WETU_Automation::tour_failed()` / `forget_failed_new_tour()` | `WETU_Sync_Status` | New WETU itineraries that failed before a tour existed, keyed by WETU ID. |
| `lsx_wetu_sync_upgrade_notice` | `WETU_Automation::schedule_main_action()` | `WETU_Automation::render_admin_notices()` | Set when an upgrade clears a legacy master cron event. |
| `lsx_wetu_master_sync_lock` / `lsx_wetu_new_tour_lock_<hash>` / `lsx_wetu_import_queue_lock` | `WETU_Automation` / `LSX_WETU_Importer` | same | Option-based locks for the main sync, new-tour import and queue updates. |
| `lsx_wetu_room_sync_lock_{post_id}` | `LSX_WETU_Importer_Accommodation::lock_room_sync()` | same | Per-accommodation room sync lock (600 s stale timeout). |
| `lsx_wetu_failed_items` (transient) / `lsx_wetu_tagged_tours_<hash>` (transient) | `WETU_Automation` | `WETU_Automation` | Short-lived caches for failed item IDs (60 s) and tagged WETU tour lists (5 min). |
| `_lsx-to_settings` (legacy) | Tour Operator plugin | `lsx_wetu_get_options()` (fallback) | Legacy settings location, kept for backward compatibility. |

Post meta written by the sync: `lsx_wetu_sync_status`, `lsx_wetu_sync_error`, `lsx_wetu_last_synced`, `lsx_wetu_sync_action_id`. Action Scheduler groups: `lsx_wetu_sync` (sync/tour/pin/image jobs) and `lsx_wetu_titles` (placeholder title jobs). `uninstall.php` removes plugin options, transients and plugin lock options on uninstall; imported content is retained.

## Key WordPress hooks

| Hook | Type | Fired/registered by | Purpose |
|---|---|---|---|
| `admin_init` | action | `LSX_WETU_Importer`, `LSX_WETU_Importer_Settings` | Compatibility check; settings-form save handling. |
| `init` | action | `LSX_WETU_Importer`, `WETU_Automation`, `LSX_WETU_Importer_Post_Columns` | Text domain loading, class loading, automation bootstrap. |
| `admin_menu` (priority 200) | action | `LSX_WETU_Importer::register_importer_page()` | Registers the importer under Tools → Import. |
| `admin_enqueue_scripts` (priority 11) | action | `LSX_WETU_Importer::admin_scripts()` | Enqueues admin CSS/JS only on the importer's own screen. |
| `wp_ajax_lsx_tour_importer` | action | `LSX_WETU_Importer` constructor | Search AJAX endpoint (requires `current_user_can( 'import' )`). |
| `wp_ajax_lsx_import_items` | action | `LSX_WETU_Importer` constructor | Import AJAX endpoint (requires `current_user_can( 'import' )`). |
| `lsx_wetu_language` | filter | Applied in each `process_ajax_import()` and `WETU_Automation::get_itinerary()` | Lets other code localize/modify the Wetu fetch URL. |
| `lsx_wetu_tour_refresh_url` | filter | `update_options()` | Lets other code modify the tour-list refresh URL. |
| `lsx_wetu_itinerary_complete` | action | `LSX_WETU_Importer_Tours::process_itineraries()` (`:852`) | Fires once a tour's itinerary import completes. |
| `lsx_wetu_importer_search_form` | action | `LSX_WETU_Importer::search_form()` | Lets extensions inject extra search-form fields. |
| `lsx_wetu_importer_settings_before` | action | `LSX_WETU_Importer_Settings::display_page()` | Lets extensions inject extra settings fields; `WETU_Sync_Status::render_panel()` uses it for the Sync Status panel. |
| `wetu_automation_tour_flags` / `_destination_flags` / `_accommodation_flags` | filter | `WETU_Automation` | Lets other code customize which fields the cron sync imports. |
| `lsx_wetu_sync_plan` | filter | `WETU_Automation::run_main_actions()` (`:237`) | Receives `( $plan, $wetu_tours )`; lets code change sync/create/draft/untagged lists. |
| `lsx_wetu_sync_missing_images` | filter | `WETU_Automation::get_missing_images()` (`:846`) | Receives `( $missing, $item_id )`; lets code change which images the image job fills. |
| `lsx_wetu_master_sync` | action | WP-Cron → `WETU_Automation::run_main_actions()` | Main sync hook, scheduled on `daily` or `weekly` at Sync Hour only when Enable Sync + a Sync Tag are set. |
| `lsx_wetu_sync_tour` / `lsx_wetu_sync_new_tour` / `lsx_wetu_sync_que` / `lsx_wetu_sync_pin` / `lsx_wetu_sync_images` | action (Action Scheduler) | `WETU_Automation::init()` | Background sync jobs in group `lsx_wetu_sync`. |
| `lsx_wetu_fill_placeholder_title` | action (Action Scheduler) | `WETU_Placeholder_Titles::register()` | Fills a placeholder title from WETU in group `lsx_wetu_titles`. |
| `admin_post_lsx_wetu_retry_sync` | action | `WETU_Sync_Status::handle_retry()` | Handles Retry/Retry All links (requires `manage_options` + nonce). |
| `admin_notices` | action | `WETU_Sync_Status::retry_notice()`, `WETU_Automation::render_admin_notices()` | Shows the retried count after a Retry redirect, the upgrade-cleared-schedule warning and the Action Scheduler prerequisite warning. |
| `manage_tour_posts_columns`, `manage_tour_posts_custom_column` | filter/action | `LSX_WETU_Importer_Post_Columns`, `WETU_Sync_Status` | Add the "Ref" and "WETU Sync" columns to the Tours list table. |
| `pre_get_posts`, `posts_search` | action/filter | `LSX_WETU_Importer_Post_Columns` | Extends admin search to match `lsx_wetu_ref` meta. |

See [Known Issues](known-issues.md) for remaining bugs/inconsistencies and [Operations Runbook](runbook.md) for upgrade, disable, recovery and rollback procedures.
