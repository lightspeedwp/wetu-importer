# Findings: code to delete or merge

Checked against `origin/develop` at `572a9c4` on 2026-12-22, after #252 and #254 merged. The code in scope is 9,984 lines: `classes`, `includes`, `bin`, the main plugin file and the importer script. Line numbers are correct at that commit and move as items are removed. Savings are estimates.

Paths: `base` is `classes/class-lsx-wetu-importer.php`. `tours`, `accommodation`, `destination`, `settings` and `welcome` are the matching `classes/class-lsx-wetu-importer-*.php` files.

## Delete

| ID | Item | Where | Evidence | Lines |
|---|---|---|---|---|
| X1 | Old automation class | `bin/class-wetu-automation.php` | Nothing loads it; `bin` is excluded from releases. It also holds unauthenticated debug triggers | 503 |
| X2 | Banner re-sync screen | `classes/class-lsx-wetu-importer-banner-integration.php` | Never loaded by `base` | 294 |
| X3 | Banner and connect button scripts | `assets/js/lsx-wetu-importer.js:279-339` and their calls at `:14-15` | `#banners-filter` exists only in X2; nothing outputs `#connect-accommodation-filter` | ~62 |
| X4 | `set_taxonomy()` | `base:887-914` | Never called; uses undefined variables | ~28 |
| X5 | `selected()` | `base:722-739` | Never called; the settings screen uses the WordPress function | ~18 |
| X6 | `cleanup_posts()`, its property and its calls | `base:110-115`, `:865-883`, `:1523-1524`; `accommodation:449`; `tours:513`; `class-wetu-automation.php:618`, `:793`, `:904`, `:918` | The only line that fills the list is commented out | ~28 |
| X7 | `get_mobile_accommodation()` | `tours:1029` | Never called | ~20 |
| X8 | `check_if_image_is_used()` and both conditions | `tours:1266`, `:1303`, `:1335-1365` | Passes a whole image array where the query expects one WETU ID, so it never finds a tour. Keep the code inside both conditions | ~40 |
| X9 | `get_current_tours()` | `class-wetu-automation.php:343` | Only the old X1 copy calls a method of this name | ~14 |
| X10 | Write-only properties | `base`: `import_scaling_url`, `image_scaling_url` and the block that builds it (`:331-351`), `scale_images`, `debug_enabled`, `attachment_urls`, `relation_meta` (`:1526-1532`), `accommodation_settings`, `tour_settings`, `destination_settings` (`:300-305`) | Never read. Keep the options with similar names, such as `lsx_wetu_importer_tour_settings` | ~55 |
| X11 | `$min` switch | `base:472-478`, used at `:486-487` | Always overwritten with an empty string | ~7 |
| X12 | Unused minified files | `assets/js/datatables.min.js`, `assets/js/lsx-wetu-importer.min.js`, `assets/css/datatables.min.css` | Never loaded, because of X11 | not counted |
| X13 | `package.json.bak` | repository root | Left over from the old gulp build | not counted |
| X14 | Commented-out code | `accommodation:82-85`, `:88`; `destination:199-212`; `tours:347-349`, `:1293-1296`; `base:458`, `:482`, `:1152`, `:1453`; `assets/js/lsx-wetu-importer.js:18` | Does not run. In `accommodation`, keep the two live lines at `:86-87` | ~30 |
| X15 | `clear_schedule()` | `class-wetu-automation.php:189-197` | Never called. `lsx_wetu_importer_deactivate()` in the main plugin file already does the same two things | ~9 |

`assets/css/datatables.css` is not loaded either, and is deleted with X12 ([research.md](./research.md), R6).

## Merge

| ID | Item | Where | Shared version | Lines saved |
|---|---|---|---|---|
| M1 | 17 settings checkboxes | `settings:127-600` | One row helper. Keep field names, defaults, and differences in label and help text. The 18th, `sync_enabled`, already has different, cleaner markup and stays as it is | ~220 |
| M2 | Content-option `if` chains | `accommodation:569-629`; `destination:588-654`; `tours:604-635` | Option-to-step list and one loop. Keep the order and the extra conditions, such as `post_type_exists()` | ~80 |
| M3 | `format_row()`, `prepare_row_attributes()`, `remove_from_queue()` | `accommodation:340-403`; `destination:407-450`, `:505-515` | Move to `base`. Only the type label and a number cast differ; keep the cast, because without it an empty row key is a fatal error. Tours keeps its own `format_row()` | ~65 |
| M4 | Results table header and footer | `base:580-618`; `tours:1367-1407` | One column helper. Keep the tours Ref column, and the `no-sort` class that only the shared header has. Drop the shared header's 50% title width: it is a second `style` attribute, which browsers ignore | ~45 |
| M5 | Three welcome blocks | `welcome:114-173` | One block helper. Tours has no queue link | ~35 |
| M6 | Accommodation feature lists | `accommodation:968-999` | One helper for spoken languages, visitor types and special interests | ~20 |

## Correct

| ID | Fault | Where | Correction |
|---|---|---|---|
| C1 | Image captions are never saved | `trait-lsx-wetu-importer-images.php:171`, `:178` assign `$posdata`; `:187` uses `$postdata` | Use one variable name |
| C2 | Tour import fails when no boxes are ticked | `tours:633` calls `in_array()` on `false`, a fatal error in PHP 8 | Add the same guard the other options have, before M2 starts |

## Looked unused, but keep

| Item | Where | Reason |
|---|---|---|
| Tour `set_map_data()` | `tours:1047` | Off by default, but a site can switch it on with the `wetu_automation_tour_flags` filter |

## What changed in the re-check

- All 14 deletions, 6 merges and 2 corrections still apply.
- **X15 is new.** `clear_schedule()` was listed as "keep", on the grounds that deactivation left its schedule behind. That was wrong: the deactivation hook already clears it.
- **X14 is longer.** Six more commented-out lines or blocks were found.
- `should_import_title()` and `lsx_wetu_get_synced_post_status()`, added by #254, are used and stay. They run before the content options, so M2 doesn't touch them.

## Estimated total

About 1,110 lines deleted and 465 saved by merging, so roughly 1,575 in all. The target in the spec is 1,200, to allow for new helpers and items that turn out to be in use.

## Results

Checked against the final code on 2026-12-22. `classes`, `includes`, `bin` and the importer script are 1,397 lines shorter than at `572a9c4` (465 added, 1,862 removed). The target was 1,200.

| Items | Result |
|---|---|
| X1-X15 | Removed in #260 |
| C1, C2 | Corrected in #261 |
| M1 | Merged into `render_checkbox_row()`. It also takes the saved options, which the plan left out. `sync_enabled` keeps its own markup |
| M2 | Merged into `run_import_steps()` |
| M3 | Merged. The methods are in two traits, not in `base`, so that unit tests can load them. Tours keeps its own `format_row()` |
| M4 | Merged into `render_table_row()`. Tours keeps its own column list, with Ref |
| M5 | Merged into `render_content_block()` |
| M6 | Merged into `save_feature_list()` |

## Documentation to update

`docs/class-banner-integration.md` (delete), and `docs/README.md`, `docs/architecture.md`, `docs/known-issues.md`, `docs/class-wetu-automation.md`, `docs/class-lsx-wetu-importer.md`, `docs/class-tours.md`, `docs/class-accommodation.md`, `docs/class-destination.md`, `docs/class-settings.md` and `docs/class-welcome.md`. Add `specs` and `.specify` to `.distignore` (FR-017).
