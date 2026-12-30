# Known Issues & Code Smells

Observations for maintainers, current at 1.5.3. Verify before relying on any of them.

## Bugs / API oddities

- **Importing a new destination together with a new country** saves an unused `_to_destination` field on the country, because the destination has no post yet when its country is set.
- **`LSX_WETU_Importer_Destination::check_for_parent( $data = array(), $id )`** ([class-destination.md](class-destination.md)) has a required parameter (`$id`) after an optional one (`$data`) — valid but unusual PHP, and easy to call incorrectly.
- **`WETU_CLI::fix_titles`** and `WETU_Placeholder_Titles::find()` are intentionally manual/CLI tools; the SQL uses `TRIM()` on post titles, so on very large sites it is a full join without pagination (`classes/class-wetu-placeholder-titles.php:107-131`).
- **`WETU_Sync_Status::render_panel()`** lists up to 200 failed posts (`WETU_Automation::get_failed_items()`) and does not keep a run history; only the latest main-sync result is stored in `lsx_wetu_sync_last_run`.

## Performance / concurrency notes

- **`is_image_being_used_excluding()`** (`classes/trait-lsx-wetu-importer-images.php`) uses existence checks (`SELECT 1 ... LIMIT 1`) and a per-request cache, but still performs unbounded `LIKE`/`REGEXP` scans over postmeta, termmeta, posts and options/usermeta when replacing images. Batching or a maintained usage index would help large sites.
- **First automatic sync fan-out:** `WETU_Automation::run_main_actions()` queues one Action Scheduler action per new/updated/needed place and one placeholder-title action per new accommodation/destination. Large first syncs can create long queues; see `docs/class-wetu-automation.md`.
- **Room sync lock:** `LSX_WETU_Importer_Accommodation::lock_room_sync()` is an option-based lock with a 600 s stale timeout. The lock is released in a `finally` block, but `add_option()` is not a guaranteed atomic mutex under all database/cache conditions.
- **Main sync input list:** `WETU_Automation::get_wetu_tours()` makes one sequential WETU list request per Sync Tag with `results=10000` and caches the result for 5 minutes. `get_site_tours()` still loads every site tour for the main plan and WP-CLI resolution.

## PHP / WordPress version notes

- The plugin requires **PHP 8.3 or higher** (plugin header, readme, runtime guard and changelog are aligned). It is intended to run cleanly on PHP 8.3, 8.4, 8.5 and 8.6.
- WordPress `Tested up to` is left at its existing value until verification testing is completed.
- The bundled `assets/js/datatables.js` is DataTables 1.11.4 (2021); update it if a maintained copy is adopted. The existing source map comment was removed from `assets/css/lsx-wetu-importer.css` because no `.map` file ships.

## Minor inconsistencies

- `LSX_WETU_Importer::attach_image()` keeps its original 4-argument signature. Room-image reuse is done with `get_existing_wetu_attachment()` in `LSX_WETU_Importer_Accommodation::set_room_data()`.
- `LSX_WETU_Importer::is_image_being_used()` keeps its original 2-argument signature; the 3-argument variant with `$ignore_meta_key` is `is_image_being_used_excluding()`.
- `WETU_Sync_Rules::parse_wetu_id()` uses PHP's `parse_url()`, so the rules class can be unit-tested without WordPress (its file still has the standard `ABSPATH` guard).

## Previously reported items fixed in 1.5.3

- AJAX list rows now escape values (`format_row()` in accommodation, destination and tours).
- AJAX search/import endpoints are authenticated (`require_import_permission()`, which needs the `import` capability) and the `wp_ajax_nopriv_*` hooks were removed.
- `LSX_WETU_Importer_Settings::save_options()` now answers 403 without `manage_options`, unslashes input, keeps a saved API key when the field is blank, and masks the API key in the form.
- `set_term()` returns `0` instead of indexing a `WP_Error`; `multineedle_stripos()` uses an array accumulator; dynamic destination properties are declared on the base class.
- `Tours::import_row()` uses `lsx_wetu_get_synced_post_status()`, so private tours stay private; `set_map_data()` no longer reads past the points array; `set_facilities()` guards missing groups.
- `save_merged_field()` starts connection lists with the new connection instead of an empty element; `set_continent()` assigns a newly created term.
- `queue_item()`/`lsx_wetu_get_queue_count()` handle the flat queue list; the Ref column sort uses `lsx_wetu_ref`; dead settings were removed from the Settings screen.
- Deactivation cancels the plugin's Action Scheduler hooks and queue; `uninstall.php` removes plugin options/transients.
