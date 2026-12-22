# Research: WETU Importer Code Cleanup

Code checked at `origin/develop` `572a9c4`, which includes #252 and #254.

## R1. Where shared code lives

- **Decision**: Two new traits used by the base class.
- **Rationale**: The base class file loads every other class and creates the plugin instance when included, so unit tests replace it with a stand-in. Methods added directly to it would be out of reach of tests. #252 already solves this with `trait-lsx-wetu-importer-images.php`.
- **Alternatives considered**: Methods on the base class (untestable as things stand); a separate helper class (more changes to every call); making the base class loadable (worthwhile, but belongs with the larger refactor).

## R2. Proving that import steps don't change

- **Decision**: Run the real `import_row()` on test subclasses that record each `set_*` call instead of saving. Record the calls for each option alone, all options, an empty list and `false`. Save the result as a fixture from the unchanged code.
- **Rationale**: This checks which steps run, in what order and with which arguments. That is exactly what M2 could break.
- **Limits**: It doesn't check what each step saves, which M2 doesn't change. M6 does change saving code, so it gets its own test of saved fields. For the whole flow, the quickstart compares real imports.
- **Alternatives considered**: A full WordPress test suite with recorded WETU responses. It is needed for the later refactor, but too much for these merges.

`false` crashes the tour importer today, so its baseline is recorded after C2.

## R3. Proving that the settings screen doesn't change

- **Decision**: Render the screen for three cases (never saved, all on, all off). Compare the list of controls: name, type, value, checked state, label and help text. Test saving with the same three cases.
- **Rationale**: Comparing raw HTML would fail on harmless spacing. The controls are what managers see and what is saved.
- **Note**: Today's screen prints `checked=&quot;checked&quot;`, which browsers treat as ticked. The helper will use the WordPress `checked()` function. The result for the manager is the same.

## R4. The 18 settings checkboxes

- **Decision**: Merge 17. Leave `sync_enabled` alone.
- **Rationale**: `sync_enabled` already uses short, clean markup and has an `id`. Forcing it into the helper would mean either losing the `id` or adding one to the rest, which is a separate improvement.
- **Variations to keep**: help text sits in `<small>` for most, `<p>` for `image_replacing`, `accommodation_images_cron` and `accommodation_images_cron_featured`, and is absent for `image_scaling`.

## R5. Captions

- **Decision**: Section name, otherwise description, for new downloads only. Confirmed by the product owner on 2026-12-22.
- **Rationale**: The code already sets them in this order; only the variable name is wrong. Reused images return before this point, so they are unaffected.
- **Impact**: No code in Tour Operator, Specials, Team, Reviews or Search was found that displays image captions. Themes weren't checked.

## R6. `datatables.css`

- **Decision**: Delete it with the unused minified files.
- **Rationale**: Its only reference is a commented-out line. The importer stylesheet has its own rules for the table controls.

## R7. Unused code that is kept

- **Tour `set_map_data()`**: the `wetu_automation_tour_flags` filter can switch it on.

`clear_schedule()` was first listed here. It has moved to the deletions (X15), because the deactivation hook already does the same work.

## R8. Order of work

- **Decision**: Delete, correct, then merge.
- **Rationale**: Deleting first leaves less to merge. Correcting before merging means the merge has to match one fixed baseline, with no exceptions.

## R9. Proving that lists and welcome blocks don't change

- **Decision**: Record the rows and welcome blocks from the unchanged code, and compare parsed elements as in R3. The shared table header and footer can't be loaded in a unit test today, so move them unchanged into the new trait first, record them there, then simplify them.
- **Rationale**: The move and the simplification are separate commits, so a reviewer can see that the recorded baseline is the original output.
- **Allowed differences**: spacing, empty `style` attributes, and the ignored second `style` attribute on the Title column.
