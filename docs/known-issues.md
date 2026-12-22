# Known Issues & Code Smells

Discovered while documenting the plugin's classes/functions. These are observations for maintainers, not a fixed backlog — verify before relying on any of them, since behavior may have shifted since this guide was written.

## Bugs

- **Re-importing an accommodation repeats its feature lists.** `save_feature_list()` adds a row for each spoken language, visitor type and special interest without removing the ones from the last import.
- **A lost connection to WETU stops an accommodation import or search, and a destination search, with a PHP error.** They read the response without checking for a `WP_Error`.
- **Importing a new destination together with a new country** saves an unused `_to_destination` field on the country, because the destination has no post yet when its country is set.
- **`LSX_WETU_Importer_Accommodation::set_facilities()`** ([class-accommodation.md](class-accommodation.md)) doesn't guard the inner facility loop with `isset()`, and doesn't reset `$parent_id` per outer-loop iteration if a facility group is missing from the Wetu payload — a stale parent term ID from a previous group could leak into the next group's term assignment.
- **`LSX_WETU_Importer_Destination::check_for_parent( $data = array(), $id )`** ([class-destination.md](class-destination.md)) has a required parameter (`$id`) after an optional one (`$data`) — valid but unusual PHP, and easy to call incorrectly.
- **`classes/class-wetu-automation.php` → `pins_sync_action()`** calls the Wetu Pins API using a hardcoded API key literal (`[redacted]`) baked into the URL instead of `get_api_key()` — likely a leftover placeholder/debug value that should use the configured key. Rotate this credential if it was ever a real/active key.

## Security

- **`LSX_WETU_Importer::attach_external_image2()`** doesn't validate that `preg_match()` found a file extension before using `$matches` — a malformed Wetu URL could trigger a PHP warning/fatal rather than failing gracefully.

## Dead code / no-ops

- **`LSX_WETU_Importer::queue_item()`** has a redundant duplicate-check: both branches of its `if/else` append the same value to `$this->import_queue`, so the `in_array()` check has no effect (deduplication only actually happens later in `save_queue()` via `array_unique()`).
- **`LSX_WETU_Importer_Settings::display_page()`** has a `foreach ( $options as $key => $value ) { $value = trim( $value ); }` loop that never writes `$value` back into `$options` — the trim has no effect.
- **`LSX_WETU_Importer_Post_Columns::register_sortable_columns()`** is not wired to any hook in `__construct()` (unlike `register_tour_columns()`/`output_tour_ref_column()`/`tour_search_by_wetu_ref()`), so it appears to be dead/unused code unless attached elsewhere. It also maps `wetu_ref` to sort key `price_per_month` instead of `lsx_wetu_ref` — if it is ever wired up, the Ref column would sort by monthly price rather than by Wetu reference.

## PHP 8.2+ compatibility

- **Dynamic properties**: `LSX_WETU_Importer::set_destination()` / `set_country()` read/write `$this->current_destinations` and `$this->destination_images` — neither is declared in the class's property block. This triggers `Deprecated: Creation of dynamic property` warnings on PHP 8.2+ unless the classes are updated to either declare the properties or implement `#[\AllowDynamicProperties]`.

## Minor inconsistencies

- Several helper functions in `includes/helpers.php` (`lsx_wetu_get_post_count()`, `lsx_wetu_get_queue_count()`, `lsx_wetu_get_tour_count()`) have `@return void` in their docblocks despite actually returning a count value — the docblocks should be corrected to `@return int|string`.
- `LSX_WETU_Importer_Destination::set_continent()` echoes a `WP_Error` message directly (`echo wp_kses_post( $term->get_error_message() )`) rather than routing it through the shared `format_error()` helper used elsewhere for consistent error-row rendering.
- Several `$_GET`/`$_POST` reads in `update_options()` and `set_variables()` lack nonce verification but are marked with `// phpcs:ignore` comments, since they are read-only/non-state-changing usages. Worth re-confirming this is still true if those methods are modified.
