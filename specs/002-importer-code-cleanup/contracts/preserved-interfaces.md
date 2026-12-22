# Contract: interfaces that must not change

Any change to an item here fails review, except where listed under Removed.

## Filters and actions

`lsx_wetu_language`, `lsx_wetu_importer_accommodation_type_term`, `lsx_wetu_importer_settings_before`, `lsx_wetu_itinerary_complete`, `lsx_wetu_start_end_args`, `lsx_wetu_departs_from_id`, `lsx_wetu_ends_in_id`, `lsx_wetu_importer_disable_tour_price_filter`, `lsx_wetu_importer_price_meta_key`, `lsx_wetu_importer_included_meta_key`, `lsx_wetu_importer_not_included_meta_key`, `lsx_wetu_importer_tour_travel_styles`, `lsx_wetu_importer_search_form`, `lsx_wetu_tour_refresh_url`, `lsx_wetu_sync_plan`, `lsx_wetu_sync_missing_images`, `wetu_automation_tour_flags`, `wetu_automation_destination_flags`, `wetu_automation_accommodation_flags`

Several pass the importer object, so its remaining public methods and properties also keep their names.

## AJAX actions

`lsx_tour_importer` and `lsx_import_items`, with the same request fields and HTML responses.

## Options

`lsx_wetu_importer_settings` (every key and default), `lsx_wetu_importer_que`, `lsx_wetu_importer_tour_settings`, `lsx_wetu_importer_accommodation_settings`, `lsx_wetu_importer_destination_settings`

## Page elements the scripts rely on

The `content[]` and `post[]` field names, the `.content` and `.team` classes, `#import-list`, `.completed-list-wrapper`, the `data-identifier` attribute, and the `no-sort` class on the first column of the shared table header.

## Scheduled jobs and commands

The `lsx_wetu_master_sync` hook, all queued job names, and `wp wetu` commands.

## Removed

- AJAX action `lsx_import_sync_banners`. It was never registered, because its class is never loaded.
- Class `LSX_WETU_Importer_Banner_Integration`. Never loaded.
- Public methods `set_taxonomy()`, `selected()`, `cleanup_posts()`, `get_mobile_accommodation()`, `check_if_image_is_used()`, `WETU_Automation::get_current_tours()` and `WETU_Automation::clear_schedule()`.
- The write-only properties listed as X10 in [findings.md](../findings.md), and `cleanup_posts`.
