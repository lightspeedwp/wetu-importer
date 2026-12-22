# Feature Specification: WETU Importer Code Cleanup

**Feature Branch**: `refactor/importer-code-cleanup`

**Created**: 2026-12-22

**Status**: Draft

**Input**: User description: "WETU Importer codebase cleanup: delete dead code and merge low-risk duplicated code with no change to importer behaviour, plus the image caption typo fix. Bigger merges of search/import/API code and new features are out of scope."

**Supporting evidence**: [findings.md](./findings.md) lists every item in scope, with file locations. This spec says what must be true when the work is done.

## User Scenarios & Testing *(mandatory)*

### User Story 1 - Remove code that is never used (Priority: P1)

A developer working on the WETU Importer opens the plugin and finds only code that runs. Old copies, abandoned features and unused helpers are gone, so nobody spends time reading, fixing or documenting code that has no effect.

**Why this priority**: It removes the most code for the least risk, and makes every later change easier to review.

**Independent Test**: Remove only the items marked for deletion, then use every importer screen, a manual import and an automatic sync. Everything works as before.

**Acceptance Scenarios**:

1. **Given** the deletions have been made, **When** a site manager opens each importer screen, **Then** each screen loads with the same content and controls, and without errors.
2. **Given** the deletions have been made, **When** an automatic sync runs, **Then** it queues, imports and reports the same tours, accommodation and destinations as before.
3. **Given** an item marked for deletion, **When** a reviewer checks the change, **Then** there is recorded evidence that nothing in the plugin uses it.
4. **Given** an item that a site can still switch on through a supported extension point, **When** it is assessed, **Then** it is kept.

---

### User Story 2 - Keep one copy of repeated code (Priority: P2)

A developer who needs to change a settings row, a results table or a shared import step changes it in one place, and the change applies everywhere it should. Site managers notice no difference.

**Why this priority**: Repeated copies drift apart and cause bugs. This is the main aim of the cleanup, but it carries slightly more risk than deletion.

**Independent Test**: Compare the screens, saved settings and import results before and after merging each group of repeated code. They match.

**Acceptance Scenarios**:

1. **Given** a site with saved importer settings, **When** the manager opens the settings screen after the cleanup, **Then** every option shows its saved value, with the same label and help text.
2. **Given** the settings screen, **When** the manager changes any option and saves, **Then** the same value is stored as before the cleanup.
3. **Given** the same WETU content and the same content boxes ticked, **When** a tour, accommodation or destination is imported before and after the cleanup, **Then** the saved content is identical, apart from the two corrections in User Story 3.
4. **Given** the tours list has a reference column that the other lists do not, **When** each list is shown, **Then** it keeps its own columns, order and sorting.

---

### User Story 3 - Correct two small faults in the code being merged (Priority: P3)

A site manager importing images gets the caption WETU supplies, which is lost today. A manager who runs a tour import with no content boxes ticked gets a completed import instead of an error.

**Why this priority**: Both are small and sit in or next to the code being cleaned up. They are the only intended changes in behaviour.

**Independent Test**: Import a new image that has a description in WETU and check its caption. Import a tour with no content boxes ticked and check that it completes.

**Acceptance Scenarios**:

1. **Given** a WETU image with a description and no section name, **When** it is downloaded for the first time, **Then** its caption is that description as plain text.
2. **Given** a WETU image with both a description and a section name, **When** it is downloaded for the first time, **Then** its caption is the section name as plain text.
3. **Given** a WETU image with neither, **When** it is downloaded, **Then** its caption is empty and the import succeeds.
4. **Given** an image already on the site, **When** a sync reuses it, **Then** its caption is not changed.
5. **Given** a tour import with no content boxes ticked, **When** it runs, **Then** it completes and changes none of the unticked content.

---

### Edge Cases

- A site has never saved the importer settings: every option shows the same default as before.
- A site has customised which content the automatic sync imports: those customisations still work, including any that switch on content the plugin leaves off by default.
- An import has only some content boxes ticked: only the matching steps run, in the same order as before.
- WETU sends no data for a ticked item: the result is the same as before the cleanup.
- The plugin is updated while sync jobs are waiting: those jobs still complete.
- An item listed as unused turns out to be used: it is kept, and the findings are corrected.

## Requirements *(mandatory)*

### Functional Requirements

**Removing unused code**

- **FR-001**: The cleanup MUST remove every item marked "delete" in the findings, unless the check in FR-002 fails.
- **FR-002**: Before an item is removed, it MUST be confirmed that nothing in the plugin, its scheduled jobs, its commands or its screens uses it.
- **FR-003**: Anything a site can still reach through a supported extension point MUST be kept.
- **FR-004**: Unused files that are only useful to developers MUST be removed from the repository as well as from the released plugin.

**Merging repeated code**

- **FR-005**: Each group of repeated code marked "merge" in the findings MUST be reduced to one shared version.
- **FR-006**: Importer screens MUST keep the same controls, labels, help text, columns, sorting and links.
- **FR-007**: Saved settings MUST keep the same names, values and defaults. No site may need to save its settings again.
- **FR-008**: Each content option MUST trigger the same import steps in the same order as before.
- **FR-009**: Existing extension points MUST keep their names, inputs and timing.

**Corrections**

- **FR-010**: Newly downloaded images MUST be saved with the caption supplied by WETU. The section name is used when there is one, otherwise the description.
- **FR-011**: Captions of images already on a site MUST NOT be changed.
- **FR-012**: A tour import with no content boxes ticked MUST complete without an error.
- **FR-013**: Any other fault found during the work MUST be recorded separately and not fixed as part of this cleanup.

**Checking and recording the work**

- **FR-014**: Repeatable automated checks MUST cover the content-option steps (FR-008), both corrections (FR-010 to FR-012), and settings display and saving (FR-007). The checks for unchanged behaviour MUST pass on the code both before and after the change.
- **FR-015**: Developer documentation MUST no longer describe removed code, and the changelog MUST record the cleanup and both corrections.
- **FR-016**: Each group of related changes MUST be reviewable and reversible on its own.
- **FR-017**: Planning documents, including this one, MUST NOT be included in the released plugin.

### Out of Scope

- Merging the search, import, post-saving, page layout, itinerary-day and WETU connection code. This needs wider import tests first and will have its own spec.
- The access-control gaps in the search, import and settings actions. These are a separate security fix and should not wait for this work.
- Open Linear issues: TO-53, TO-136, TO-210, TO-211, TO-218, TO-220, TO-221 and TO-282.
- New features, visual changes, and changes to how or when syncs run.
- Adding captions to images imported before this change.

## Success Criteria *(mandatory)*

### Measurable Outcomes

- **SC-001**: The plugin has at least 1,200 fewer lines of maintained code than before the cleanup (about 12%), not counting tests, documentation and third-party files.
- **SC-002**: No item marked "delete" or "merge" in the findings remains, except those kept with a recorded reason.
- **SC-003**: For the same WETU content and options, sample imports of a tour, an accommodation and a destination give identical results before and after, apart from the two corrections.
- **SC-004**: All existing importer settings keep their values after the update, with no action by site managers.
- **SC-005**: 100% of newly downloaded images with a WETU description or section name have a caption.
- **SC-006**: Every importer screen, a manual import and an automatic sync complete with no new errors or warnings.
- **SC-007**: A change to a settings row, or to the shared columns of the results tables, is made in one place instead of up to 17.

## Assumptions

- **Dependency**: Pull requests #252 (TO-221) and #254 (TO-210) change the same files, and #252 moves the image code that contains the caption fault. Both merged on 2026-12-22, and the findings were checked again against the merged code.
- When an image has both a section name and a description, the section name is used (confirmed 2026-12-22).
- No client site calls the removed code directly. The plugins on the local development site were not found to use it, but client-specific code elsewhere has not been checked.
- Site managers use the importer through its screens, the automatic sync or the documented commands.
- The number of lines removed is an estimate. Unchanged behaviour matters more than reaching the target.
