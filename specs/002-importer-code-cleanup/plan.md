# Implementation Plan: WETU Importer Code Cleanup

**Branch**: `refactor/importer-code-cleanup` | **Date**: 2026-12-22 | **Spec**: [spec.md](./spec.md)

**Input**: Feature specification from `specs/002-importer-code-cleanup/spec.md`, with the item list in [findings.md](./findings.md)

## Summary

Remove about 1,110 lines of unused code, merge about 465 lines of repeated code, and correct two small faults, without changing anything else the importer does. The work ships as three pull requests, each safe to release or revert alone. Tests that record today's behaviour are written first and must pass before and after each change.

## Technical Context

**Language/Version**: PHP 8.3 or later for the plugin runtime (plugin header `Requires PHP: 8.3`); browser JavaScript with jQuery, no build step

**Primary Dependencies**: WordPress, Tour Operator, Action Scheduler (used by the sync), DataTables (bundled)

**Storage**: WordPress posts, post meta, terms and options. No schema or option changes

**Testing**: PHPUnit 13 with the in-memory WordPress stand-ins in `tests/support/fake-wordpress.php`; PHPCS with WPCS; manual checks from [quickstart.md](./quickstart.md)

**Target Platform**: WordPress admin, WP-Cron and WP-CLI

**Project Type**: WordPress plugin

**Performance Goals**: No extra WETU requests, database queries or image downloads per import

**Constraints**: Public hooks, option names, AJAX actions, form field names and stored values stay the same ([contract](./contracts/preserved-interfaces.md))

**Scale/Scope**: 9,984 lines in scope; 15 deletions, 6 merges and 2 corrections

There are no open clarifications. The decisions behind this plan are in [research.md](./research.md).

## Constitution Check

The plugin has no constitution of its own (its WPML branch holds only a blank template), so this uses the LightSpeed one in the `.github` repository. Principles about running that repository don't apply.

| Principle | Before design | After design |
|---|---|---|
| Branch naming (V, VIII) | Pass: `refactor/` and `fix/` branches from `develop` | Pass |
| UK English, accessibility, WordPress standards, security (VI) | Pass: controls and labels are unchanged; output stays escaped | Pass: existing accessibility gaps are recorded, not made worse |
| Specification quality (VII) | Pass: checklist complete, caption rule confirmed | Pass |
| Changelog (IX) | Pass: entries of 250 characters or fewer, linked to their PR | Pass |
| Automated validation on every PR (X) | **Gap that already exists**: no workflow runs PHPUnit | Not widened. Tests run locally for each PR; see Follow-ups |

No violations need justifying.

## Delivery

**Start condition**: met on 2026-12-22. #252 and #254 are merged, this branch is at `572a9c4`, and every item in [findings.md](./findings.md) has been checked again.

| Order | Pull request | Branch | Contents |
|---|---|---|---|
| 1 | Remove unused code (User Story 1) | `refactor/importer-code-cleanup` | These planning documents, baseline tests, X1-X15, docs, `.distignore` |
| 2 | Correct two faults (User Story 3) | `fix/importer-captions-empty-selection` | C1 and C2, each with a test that fails first |
| 3 | Merge repeated code (User Story 2) | `refactor/importer-shared-code` | M1-M6 |

The corrections go before the merges, although their priority is lower. Merging can then be a pure like-for-like change, checked against one fixed baseline.

Within each pull request, use one commit per finding or closely related group, so that any one can be reverted.

### 1. Remove unused code

1. Add the baseline tests: import steps, feature lists, settings screen and saving, list rows, and welcome blocks (see [research.md](./research.md), R2, R3 and R9). They must pass on unchanged code.
2. Delete whole files: X1, X2, X12, X13.
3. Delete X3, then check that every remaining button on the importer screens works.
4. Delete unused methods and properties: X4-X11, X14 and X15. Search the whole repository for each name first, including strings and hooks.
5. Decide on `assets/css/datatables.css`: delete it, since nothing loads it (R6).
6. Update the documentation and changelog. Add `specs` and `.specify` to `.distignore`.

### 2. Correct two faults

- **C1**: use one variable for the caption in `attach_image()`. The section name replaces the description when both exist. The early returns for reused images stay above it, so existing captions are not touched.
- **C2**: add the missing `false !==` guard to the tour map step.

### 3. Merge repeated code

| Item | Design |
|---|---|
| M2 | `run_import_steps( $importable, array $steps )` in a new trait. Each importer lists its steps in order: option name to callable ([data-model.md](./data-model.md)). Steps that always run, or have extra conditions, keep them |
| M3 | `format_row()`, `prepare_row_attributes()` and `remove_from_queue()` move to the traits. The type label comes from `$tab_slug`. Tours keeps its own `format_row()` |
| M4 | `render_table_row( $columns )` prints the header and footer from a column list. Tours supplies its own list |
| M1 | `render_checkbox_row( $options, $key, $label, $help, $help_tag )` in the settings class. Labels stay as literal translation calls where the helper is used, so translations are still found |
| M5 | One private block helper in the welcome class, with the queue link optional |
| M6 | `save_feature_list( $data, $id, $feature )` in the accommodation class. The feature name and saved field name are the same for all three |

Do M2 first. It is the only merge that affects imported content.

## Project Structure

### Documentation (this feature)

```text
specs/002-importer-code-cleanup/
├── spec.md
├── findings.md
├── plan.md
├── research.md
├── data-model.md
├── quickstart.md
├── contracts/preserved-interfaces.md
├── checklists/requirements.md
└── tasks.md              # created by /speckit-tasks
```

### Source Code (repository root)

```text
bin/                                                    # deleted
assets/js/lsx-wetu-importer.js                          # two watchers removed
classes/
├── class-lsx-wetu-importer.php                         # uses the new traits
├── class-lsx-wetu-importer-accommodation.php
├── class-lsx-wetu-importer-destination.php
├── class-lsx-wetu-importer-tours.php
├── class-lsx-wetu-importer-settings.php                # checkbox row helper
├── class-lsx-wetu-importer-welcome.php                 # block helper
├── class-lsx-wetu-importer-banner-integration.php      # deleted
├── class-wetu-automation.php                           # unused method and calls removed
├── trait-lsx-wetu-importer-images.php                  # from #252; caption correction
├── trait-lsx-wetu-importer-import-steps.php            # new: import steps, queue removal
└── trait-lsx-wetu-importer-list-table.php              # new: rows, table header and footer
tests/
├── fixtures/                                           # recorded baselines
├── Test_Import_Steps.php                               # new
├── Test_Settings_Screen.php                            # new
├── Test_Feature_Lists.php                              # new
├── Test_List_Table.php                                 # new
├── Test_Welcome_Screen.php                             # new
└── Test_Image_Captions.php                             # new
```

**Structure Decision**: Shared code goes into two traits used by the base class, following the pattern #252 introduces. The base class can't be loaded in unit tests because it starts the plugin when included; a trait can, so the tests run the real shared code.

## Risks

| Risk | Reduced by |
|---|---|
| A merge changes the order or conditions of import steps | Baseline test covers every option alone, all together, none, and an empty selection |
| A removed method is used by a client site | Listed in the changelog. Search the client code on the local beta site before release |
| Captions appear on a site that didn't show them before | Tour Operator doesn't display captions, but a theme or lightbox might. Changelog entry, and only new downloads are affected |
| Other work changes the same files before the third pull request | Keep the pull requests small, and check line numbers again at the start of each |

## Follow-ups (not in this work)

- Access checks on the search, import and settings actions (security).
- Run PHPUnit on every pull request.
- Settings labels aren't linked to their checkboxes, because the checkboxes have no `id`.
- `queue_item()` and `lsx_wetu_get_queue_count()` faults.
- Wider import tests, then the larger search and import merges.
