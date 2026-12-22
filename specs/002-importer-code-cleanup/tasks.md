# Tasks: WETU Importer Code Cleanup

**Input**: Design documents from `specs/002-importer-code-cleanup/`

**Prerequisites**: [plan.md](./plan.md), [spec.md](./spec.md), [findings.md](./findings.md), [research.md](./research.md), [data-model.md](./data-model.md), [contracts/preserved-interfaces.md](./contracts/preserved-interfaces.md), [quickstart.md](./quickstart.md)

**Tests**: Included, because FR-014 requires them.

**Organisation**: One phase per user story. User Story 3 comes before User Story 2, although its priority is lower: correcting the two faults first gives the merges one fixed baseline (research.md, R8).

## Format: `[ID] [P?] [Story] Description`

- **[P]**: can run at the same time as the other [P] tasks next to it (different files, no unfinished dependencies)
- **[Story]**: the user story the task belongs to
- X, M and C numbers refer to findings.md. Its line numbers are correct at `572a9c4` and move as code is removed, so find each item by name
- Paths are relative to the plugin folder

## Rules for every task

- Before deleting a name, search the whole repository for it, including strings and hooks. If something uses it, keep it and correct findings.md (FR-002).
- Change nothing listed in contracts/preserved-interfaces.md, except under "Removed".
- Record any other fault in findings.md. Don't fix it here (FR-013).
- Use one commit per task that changes code. PHPUnit must pass at every commit, except for the failing tests in T030 and T031, which are committed with their fixes.

---

## Phase 1: Setup

**Purpose**: A working test setup and a recorded starting point.

- [X] T001 Run `composer install` in the worktree, using the existing `composer.lock`, and confirm that neither `composer.json` nor `composer.lock` changes
- [X] T002 Run PHPUnit and PHPCS as described in specs/002-importer-code-cleanup/quickstart.md. Confirm the starting point: 103 tests pass; PHPCS reports 2,537 errors and 220 warnings
- [X] T003 [P] Add `specs` and `.specify` to `.distignore` (FR-017)

---

## Phase 2: Foundational (blocks all user stories)

**Purpose**: Tests that record today's behaviour, before any code changes.

**⚠️ CRITICAL**: No plugin code changes until every test here passes on the unchanged code. Save fixtures as JSON, because PHPUnit loads every `.php` file under `tests/`.

- [X] T004 Add the missing WordPress stand-ins to `tests/support/fake-wordpress.php`: creating posts, slugs, filters and actions, escaping and translation, options, nonces, and `checked()`
- [X] T005 Extend `tests/bootstrap.php` to load the settings and welcome classes, and add the properties and recording `save_custom_field()` that the base-class stand-in needs
- [X] T006 [P] Create `tests/Test_Import_Steps.php` and `tests/fixtures/import-steps.json`. Run the real `import_row()` of each importer on subclasses that record every step and its arguments. Cover each option alone, all options, an empty list, and `false` for accommodation and destinations only (research.md, R2)
- [X] T007 [P] Create `tests/Test_Feature_Lists.php` and `tests/fixtures/feature-lists.json`, recording what `set_spoken_languages()`, `set_friendly()` and `set_special_interests()` save with full, empty and missing data
- [X] T008 [P] Create `tests/Test_Settings_Screen.php` and `tests/fixtures/settings-screen.json`. Record every control, label and help text for never saved, all on and all off, and the values stored by `save_options()` for the same three cases (research.md, R3)
- [X] T009 [P] Create `tests/Test_List_Table.php` and `tests/fixtures/list-table.json`, recording `format_row()` for all three importers, `prepare_row_attributes()` and `remove_from_queue()` for accommodation and destinations, and the tours table header and footer (research.md, R9)
- [X] T010 [P] Create `tests/Test_Welcome_Screen.php` and `tests/fixtures/welcome-screen.json`, recording the text, links and counts of the three welcome blocks (research.md, R9)
- [X] T011 Run PHPUnit twice on the unchanged plugin code, and confirm that everything passes and no file in `tests/fixtures/` changes

**Checkpoint**: Today's behaviour is recorded. Deleting code can start.

---

## Phase 3: User Story 1 - Remove code that is never used (Priority: P1) 🎯 MVP

**Goal**: Only code that runs is left in the plugin.

**Independent Test**: With only the deletions made, every importer screen, a manual import and an automatic sync work as before.

**Pull request 1**: branch `refactor/importer-code-cleanup`, with Phases 1 and 2.

### Whole files

- [X] T012 [P] [US1] Delete `bin/class-wetu-automation.php` and the empty `bin/` folder (X1)
- [X] T013 [P] [US1] Delete `classes/class-lsx-wetu-importer-banner-integration.php` (X2)
- [X] T014 [P] [US1] Delete `package.json.bak` (X13)

### Scripts and styles

- [X] T015 [US1] Delete `watchBannerButton`, `watchConnectButton`, their two calls and the commented-out `watchSelectAll` call from `assets/js/lsx-wetu-importer.js` (X3, X14)
- [X] T016 [US1] Remove the `$min` switch and the commented-out stylesheet line from `admin_scripts()` in `classes/class-lsx-wetu-importer.php`, keeping the loaded script addresses the same (X11, X14)
- [X] T017 [US1] Delete `assets/js/datatables.min.js`, `assets/js/lsx-wetu-importer.min.js`, `assets/css/datatables.min.css` and `assets/css/datatables.css` (X12; depends on T016)

### Methods and properties

- [X] T018 [US1] Delete `set_taxonomy()` and `selected()` from `classes/class-lsx-wetu-importer.php`, keeping `checked()` and `itemd()` (X4, X5)
- [X] T019 [US1] Delete the `cleanup_posts()` method, its property and its commented-out line from `classes/class-lsx-wetu-importer.php`, and all its calls from `classes/class-lsx-wetu-importer-accommodation.php`, `classes/class-lsx-wetu-importer-tours.php` and `classes/class-wetu-automation.php` (X6)
- [X] T020 [US1] Delete `get_mobile_accommodation()` and `check_if_image_is_used()` from `classes/class-lsx-wetu-importer-tours.php`. In `set_featured_image()` and `set_banner_image()`, remove only the condition and keep the code inside it (X7, X8)
- [X] T021 [US1] Delete `get_current_tours()` and `clear_schedule()` from `classes/class-wetu-automation.php`. Confirm that `lsx_wetu_importer_deactivate()` in `lsx-importer-for-wetu.php` still clears the schedule and its option (X9, X15)
- [X] T022 [US1] Delete the unread properties and the code that only fills them from `classes/class-lsx-wetu-importer.php`, keeping the options with similar names (X10)
- [X] T023 [US1] Delete the remaining commented-out code from `classes/class-lsx-wetu-importer.php`, `classes/class-lsx-wetu-importer-accommodation.php`, `classes/class-lsx-wetu-importer-destination.php` and `classes/class-lsx-wetu-importer-tours.php`, keeping the two live lines inside the accommodation block (X14)

### Documentation and checks

- [X] T024 [P] [US1] Delete `docs/class-banner-integration.md`, and remove deleted code from `docs/README.md`, `docs/architecture.md`, `docs/known-issues.md`, `docs/class-wetu-automation.md`, `docs/class-lsx-wetu-importer.md`, `docs/class-tours.md` and `docs/class-accommodation.md` (FR-015)
- [X] T025 [P] [US1] Add an entry to `changelog.md`, of 250 characters or fewer and linked to the pull request, that says unused public methods were removed (FR-015)
- [X] T026 [US1] Search the repository for every name removed in T012-T023, and confirm that the only matches are in `changelog.md` and `specs/`
- [X] T027 [US1] Run PHPUnit and PHPCS as in specs/002-importer-code-cleanup/quickstart.md. Confirm that all tests pass, no file in `tests/fixtures/` has changed, and PHPCS reports no more problems than in T002
- [ ] T028 [US1] On a local or staging site, follow "Compare imports before and after" and "Check the screens" in specs/002-importer-code-cleanup/quickstart.md, and record the results in the pull request
  - Done with simulated WETU replies on two disposable sites (before: `572a9c4`): five screens, searches, first and repeat imports, saving settings, and `wp wetu sync` gave the same output and saved data. Search, sort, select all, add to list, import and clear worked in a browser on all three lists.
  - Still to do: import a real tour, accommodation and destination from WETU, and add the results to the pull request.
  - T026: three matches remain on purpose. `languages/` has source comments that are rebuilt with the translation files, `.codeclimate.yml` and `.scrutinizer.yml` exclude a `bin/` folder, and `unique_banner_image` is still read by the base class.
- [X] T059 [US1] Before releasing pull request 1, search client repositories for the names under "Removed" in specs/002-importer-code-cleanup/contracts/preserved-interfaces.md, list any matches in the pull request, and resolve them before the release
  - Searched the plugins and themes on the local beta site, which include client code. Nothing calls or extends the removed code. SearchWP and Yoast SEO have unrelated methods with the same names. Client code that isn't on that site was not searched.

**Checkpoint**: Pull request 1 can be reviewed on its own, and released once T059 is done.

---

## Phase 4: User Story 3 - Correct two small faults (Priority: P3)

**Goal**: New images get their WETU caption, and a tour import with no boxes ticked completes.

**Independent Test**: Import a new image that has a WETU description and check its caption. Import a tour with no boxes ticked and check that it completes.

**Pull request 2**: branch `fix/importer-captions-empty-selection`, from `develop` after pull request 1 merges.

- [X] T029 [US3] Create branch `fix/importer-captions-empty-selection` from the updated `develop`, and check the C1 and C2 line numbers in specs/002-importer-code-cleanup/findings.md

### Tests (must fail first)

- [X] T030 [P] [US3] Create `tests/Test_Image_Captions.php`, covering all four rows of the "Image caption" table in data-model.md, HTML removal, and both cases where an existing image is reused and its caption is left alone (FR-010, FR-011)
- [X] T031 [P] [US3] Add a tours case for `false` to `tests/Test_Import_Steps.php`, expecting only the steps marked "always" in data-model.md (FR-012)

### Corrections

- [X] T032 [US3] Use one caption variable in `attach_image()` in `classes/trait-lsx-wetu-importer-images.php`, following the "Image caption" table in data-model.md (C1; depends on T030)
- [X] T033 [US3] Add the missing `false !==` guard to the map step of `import_row()` in `classes/class-lsx-wetu-importer-tours.php` (C2; depends on T031)
- [X] T034 [US3] Record the tours `false` case in `tests/fixtures/import-steps.json`, and confirm that no other recorded case changes

### Documentation and checks

- [X] T035 [P] [US3] Add an entry for each correction to `changelog.md`, of 250 characters or fewer and linked to the pull request. Say that only newly downloaded images get captions
- [X] T036 [P] [US3] Update the image and tour import descriptions in `docs/class-lsx-wetu-importer.md` and `docs/class-tours.md`
- [ ] T037 [US3] Run PHPUnit and PHPCS, then follow "Check the corrections" in specs/002-importer-code-cleanup/quickstart.md, and record the results in the pull request
  - PHPUnit and PHPCS pass as expected. "Check the corrections" passes on a disposable site with simulated WETU data. Still to do: add the results to the pull request.
  - T029: the branch was cut from `refactor/importer-code-cleanup`, because pull request 1 was still open.
  - T035: add the pull request link to both changelog entries once the pull request exists.

**Checkpoint**: Pull request 2 can be reviewed and released on its own. From here, `tests/fixtures/` must not change, except for the addition in T047.

---

## Phase 5: User Story 2 - Keep one copy of repeated code (Priority: P2)

**Goal**: Settings rows, results tables and import steps are each defined in one place.

**Independent Test**: Screens, saved settings and import results match those from before the merges.

**Pull request 3**: branch `refactor/importer-shared-code`, from `develop` after pull request 2 merges.

- [ ] T038 [US2] Create branch `refactor/importer-shared-code` from the updated `develop`, and check the M1-M6 line numbers in specs/002-importer-code-cleanup/findings.md

### Import steps (M2, first)

- [ ] T039 [US2] Create `classes/trait-lsx-wetu-importer-import-steps.php` with `run_import_steps( $importable, array $steps )`. It runs each selected step in list order, does nothing for `false` or an empty list, and compares options as data-model.md describes for `Import step.Option`. Load and use it in `classes/class-lsx-wetu-importer.php` and `tests/bootstrap.php`
- [ ] T040 [US2] Replace the option chain in `import_row()` in `classes/class-lsx-wetu-importer-tours.php` with a step list, following `Import step.Order` for Tours in data-model.md. Keep the checks for legs and routes
- [ ] T041 [US2] Replace the option chain in `import_row()` in `classes/class-lsx-wetu-importer-accommodation.php` with a step list, following `Import step.Order` for Accommodation in data-model.md. Keep the check that the destination type exists
- [ ] T042 [US2] Replace the option chain in `import_row()` in `classes/class-lsx-wetu-importer-destination.php` with step lists, following `Import step.Order` for Destinations in data-model.md. Keep the second search for attachments before the image steps, and pass the full selection to the travel information and banner steps

### Accommodation feature lists (M6)

- [ ] T043 [US2] Add `save_feature_list( $data, $id, $feature )` to `classes/class-lsx-wetu-importer-accommodation.php`, and call it from `set_spoken_languages()`, `set_friendly()` and `set_special_interests()`, which keep their names

### List rows, queue and tables (M3, M4)

- [ ] T044 [US2] Create `classes/trait-lsx-wetu-importer-list-table.php` with one `format_row()` and one `prepare_row_attributes()`. Take the type label from `$tab_slug` and keep the number cast. Load and use it in `classes/class-lsx-wetu-importer.php` and `tests/bootstrap.php`
- [ ] T045 [US2] Add `remove_from_queue()` to `classes/trait-lsx-wetu-importer-import-steps.php`
- [ ] T046 [US2] Delete the copies of `format_row()`, `prepare_row_attributes()` and `remove_from_queue()` from `classes/class-lsx-wetu-importer-accommodation.php` and `classes/class-lsx-wetu-importer-destination.php`. Tours keeps its own `format_row()` (depends on T044, T045)
- [ ] T047 [US2] Move the shared `table_header()` and `table_footer()` unchanged from `classes/class-lsx-wetu-importer.php` to `classes/trait-lsx-wetu-importer-list-table.php`. In the same commit, record their output in `tests/Test_List_Table.php` and `tests/fixtures/list-table.json` (research.md, R9)
- [ ] T048 [US2] Add `render_table_row( $columns )` to `classes/trait-lsx-wetu-importer-list-table.php` and use it for the shared header and footer. Keep the `no-sort` class, which only the shared header has. The only differences allowed are those listed in research.md, R9
- [ ] T049 [US2] Replace the header and footer markup in `classes/class-lsx-wetu-importer-tours.php` with a column list that includes the Ref column (depends on T048)

### Settings and welcome screens (M1, M5)

- [ ] T050 [P] [US2] Add `render_checkbox_row( $key, $label, $help, $help_tag )` to `classes/class-lsx-wetu-importer-settings.php`, and use it for the 17 checkboxes in M1. Leave `sync_enabled` as it is. Keep each row's order and help text element (research.md, R4), the current test for a ticked box, and literal translation calls
- [ ] T051 [P] [US2] Add a private block helper to `classes/class-lsx-wetu-importer-welcome.php`, and call it from `tour_block()`, `accommodation_block()` and `destination_block()`. Only accommodation and destinations have a queue link

### Documentation and checks

- [ ] T052 [P] [US2] Describe the two traits and the new helpers in `docs/README.md`, `docs/architecture.md`, `docs/class-lsx-wetu-importer.md`, `docs/class-accommodation.md`, `docs/class-destination.md`, `docs/class-tours.md`, `docs/class-settings.md` and `docs/class-welcome.md`
- [ ] T053 [P] [US2] Add an entry to `changelog.md`, of 250 characters or fewer and linked to the pull request
- [ ] T054 [US2] Run PHPUnit and PHPCS. Confirm that `git diff develop -- tests/fixtures/` shows only the addition from T047
- [ ] T055 [US2] On a local or staging site, follow "Compare imports before and after" and "Check the screens" in specs/002-importer-code-cleanup/quickstart.md, and record the results in the pull request

**Checkpoint**: All three user stories are complete.

---

## Phase 6: Final checks

- [ ] T056 Measure the lines removed since `572a9c4` with the "Check the size" command in specs/002-importer-code-cleanup/quickstart.md, and compare the result with the target of 1,200 (SC-001)
- [ ] T057 Check every X, M and C item in specs/002-importer-code-cleanup/findings.md against the final code, and record its result: removed, merged, corrected, or kept with a reason (SC-002)
- [ ] T058 Build a release copy using `.distignore`, and confirm that it contains no `specs`, `.specify`, `tests` or `docs` folder, and that every file the plugin loads is present (FR-017)

---

## Dependencies

```text
Phase 1 Setup → Phase 2 Baseline tests → Phase 3 US1 (PR 1) → Phase 4 US3 (PR 2) → Phase 5 US2 (PR 3) → Phase 6
```

- **US1** needs only the baseline tests.
- **US3** doesn't depend on US1's code. It comes second so that each pull request starts from a merged `develop`.
- **US2** needs US3, because the merges are checked against the corrected behaviour.
- T015-T023 run one at a time, because several of them change the same files. The same applies to T039-T049.

## Tasks that can run at the same time

| Phase | Tasks |
|---|---|
| Baseline tests | T006, T007, T008, T009, T010, after T004 and T005 |
| US1 | T012, T013, T014; later T024 and T025 |
| US3 | T030 and T031; later T035 and T036 |
| US2 | T050 and T051, alongside T039-T049; later T052 and T053 |

## Delivery

1. **First release (MVP)**: Phases 1-3. This removes about 1,110 of the estimated 1,575 lines, at the lowest risk.
2. **Corrections**: Phase 4, a small pull request that is easy to review.
3. **Merges**: Phase 5, checked against the fixed baseline.

Stop at any checkpoint. Each pull request can be released or reverted without the ones after it. The final checks run once, after the last one.
