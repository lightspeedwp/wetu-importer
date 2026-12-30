# Helpers & Bootstrap

## `includes/helpers.php`

Plain procedural helper functions (no classes), guarded by `if ( ! defined( 'ABSPATH' ) ) { exit; }`.

### `lsx_wetu_get_options()`

`function lsx_wetu_get_options()` → `array`
Retrieves the plugin's settings from the `lsx_wetu_importer_settings` option. If that option is empty, falls back to reading a legacy option `_lsx-to_settings` (checking `['lsx-wetu-importer']` and `['api']['wetu_api_key']` sub-keys) for backward compatibility with an older settings structure, merging the legacy API key into the returned array under `api_key`.
- **Side effects:** Reads two WordPress options (`lsx_wetu_importer_settings`, `_lsx-to_settings`); no writes.

### `lsx_wetu_get_post_count( $post_type = '', $post_status = '' )`

`function lsx_wetu_get_post_count( $post_type = '', $post_status = '' )`
Returns the count of posts of the given `$post_type`/`$post_status` combination. Special-cased for `'tour'`: rather than trusting the raw count, it cross-references the `lsx_ti_tours` transient (cached list of Wetu tours) against each matching post's `lsx_wetu_id` meta (lower-cased) to count only tours that still exist in the current Wetu tour list; if the transient is unavailable, returns `0` for tours regardless of the raw DB count.
- **Side effects:** Direct uncached `$wpdb` queries (`SELECT COUNT`, and for tours, a second `SELECT ID` query); reads the `lsx_ti_tours` transient; reads `lsx_wetu_id` post meta per matched tour post (N+1 style loop).

### `lsx_wetu_get_queue_count( $post_type = '' )`

`function lsx_wetu_get_queue_count( $post_type = '' )`
Reads the flat, de-duplicated `lsx_wetu_importer_que` list of post IDs and returns how many queued posts are of `$post_type` (or the total when `$post_type` is empty). Returns `0` when there is nothing queued.
- **Side effects:** Reads the `lsx_wetu_importer_que` option and calls `get_post_type()` for each queued ID.

### `lsx_wetu_get_tour_count( $post_type = '' )`

`function lsx_wetu_get_tour_count( $post_type = '' )`
Reads the `lsx_ti_tours` transient (defaulting to `array()`) and returns its count, i.e. the number of tours currently cached from the Wetu API. The `$post_type` parameter is accepted but never used inside the function body.
- **Side effects:** Reads the `lsx_ti_tours` transient only.

### `lsx_wetu_merge_legacy_options( $options, $legacy )`

`function lsx_wetu_merge_legacy_options( $options, $legacy )` → `array|false`
Returns `$legacy` only when `$options` is empty and `$legacy` is a non-empty array; otherwise returns `$options` unchanged. Despite the name it does not merge key by key (an unticked checkbox is not saved, so a key merge could bring back a stale `'on'`). Used by `LSX_WETU_Importer_Accommodation::set_variables()` and `LSX_WETU_Importer_Destination::set_variables()` after `parent::set_variables()` has already applied `lsx_wetu_get_options()`'s legacy fallback.
- **Side effects:** None (pure).

### `lsx_wetu_get_synced_post_status( $post_id )`

`function lsx_wetu_get_synced_post_status( $post_id )` → `string`
Returns `'private'` when the post is currently private, otherwise `'publish'`. Used by `LSX_WETU_Importer_Accommodation::import_row()` and `LSX_WETU_Importer_Destination::import_row()` so a sync publishes the post but does not turn a private post public.
- **Side effects:** Reads the post status via `get_post_status()`.

---

## `lsx-importer-for-wetu.php` (main plugin bootstrap file)

Not a class — plain WordPress plugin header + minimal bootstrap logic.

**Plugin metadata (from header):** Name "Wetu Content Importer", Version `1.5.3`, requires WP 6.7+/PHP 8.3+, requires the `tour-operator` plugin, text domain `lsx-wetu-importer`. The plugin's own runtime compatibility check (`LSX_WETU_Importer::compatible_version()`) also checks for PHP 8.3 or higher.

### What it does

- Exits immediately if `ABSPATH` isn't defined (direct-access guard).
- Defines four constants:
  - `LSX_WETU_IMPORTER_PATH` = `plugin_dir_path( __FILE__ )` — absolute filesystem path to the plugin root.
  - `LSX_WETU_IMPORTER_CORE` = `__FILE__` — path to this bootstrap file itself (used as the activation-hook file reference).
  - `LSX_WETU_IMPORTER_URL` = `plugin_dir_url( __FILE__ )` — public URL to the plugin root.
  - `LSX_WETU_IMPORTER_VER` = `'1.5.3'` — plugin version string, matching the header.
- Registers the plugin's activation hook: `register_activation_hook( LSX_WETU_IMPORTER_CORE, array( 'LSX_WETU_Importer', 'register_activation_hook' ) )` — delegates activation logic to the static `register_activation_hook()` method on `LSX_WETU_Importer`.
- Registers the plugin's deactivation hook: `register_deactivation_hook( LSX_WETU_IMPORTER_CORE, 'lsx_wetu_importer_deactivate' )`.
- Defines `lsx_wetu_importer_deactivate()` (`lsx-importer-for-wetu.php:37-40`): calls `wp_clear_scheduled_hook( 'lsx_wetu_master_sync' )`, deletes `lsx_wetu_sync_schedule`, `lsx_wetu_sync_upgrade_notice` and `lsx_wetu_importer_que`, and cancels the plugin's Action Scheduler hooks in groups `lsx_wetu_sync` (`lsx_wetu_sync_tour`, `lsx_wetu_sync_new_tour`, `lsx_wetu_sync_que`, `lsx_wetu_sync_pin`, `lsx_wetu_sync_images`) and `lsx_wetu_titles` (`lsx_wetu_fill_placeholder_title`) when Action Scheduler is available.
- Requires `classes/class-lsx-wetu-importer.php`, which bootstraps the entire class hierarchy (see [architecture.md](architecture.md)).

`uninstall.php` (guarded by `WP_UNINSTALL_PLUGIN`) removes the plugin's options, transients and room-sync lock options; imported content is left in place.
