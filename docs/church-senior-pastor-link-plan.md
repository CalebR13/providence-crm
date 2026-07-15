# Church Senior Pastor Link Plan

## Purpose

Replace the free-text `churches.pastor` value with a durable relationship between a church and the person who is currently designated as that church's senior pastor.

The relationship must support:

- An optional current senior pastor for every church.
- A direct link to the complete `Person` record.
- One-click navigation from a church record to the pastor's personal record and drawer.
- Automatic display of current pastor information when the person's name, contact information, or other profile data changes.
- Safe recovery of existing pastor data imported as text.
- Import behavior that never silently creates a stale second source of truth.

## Current State

The current church model has a nullable string field:

```text
churches.pastor
```

The application also has person and church relationship data:

- `people.home_church_id` links a person's primary church.
- `ministry_profiles.primary_role` stores a person's primary ministry role.
- `church_affiliations` links people to churches with roles, current status, primary status, and dates.
- `Church::affiliations()` exposes the church-side affiliation collection.
- `ChurchAffiliation::person()` exposes the linked person.

The current affiliation data is useful for recovery, but it is not sufficient as the canonical senior-pastor relationship because a church can have multiple pastoral roles and `role = pastor` does not explicitly distinguish senior pastor from associate, Spanish, emeritus, or other pastors.

The existing imports did not create a direct church-to-pastor link:

- `PipedriveMigrateCommand` writes the organization Pastor value to `churches.pastor`.
- The same import links people to organizations through `home_church_id` and creates ministry profiles and church affiliations from person titles.
- `EventsNwbbcImportCommand` also writes a church pastor as text.
- No current import path assigns a church's pastor to a specific person ID.

The data is likely partially recoverable because the person-side church and role relationships were imported. Existing architecture documentation also identifies `churches.pastor` as legacy text awaiting a person-matching workflow.

## Recommended Canonical Model

### Church foreign key

Add a nullable foreign key to `churches`:

```text
senior_pastor_id -> people.id
```

Recommended database behavior:

- Nullable, because a church may not have a known or linked senior pastor.
- Foreign key to `people.id` through a composite relationship that also verifies the person's `home_church_id`.
- A unique index on `churches.senior_pastor_id`, so one person cannot be the senior pastor of more than one church.
- A supporting unique index on `people (id, home_church_id)`.
- A composite foreign key from `churches (senior_pastor_id, id)` to `people (id, home_church_id)`.
- Restricted person deletion at the database level, with the application clearing the church assignment before deleting the person.

The composite foreign key enforces this invariant in the database:

```text
churches.senior_pastor_id = people.id
people.home_church_id = churches.id
```

This is intentionally stronger than a standalone nullable `senior_pastor_id` foreign key. A standalone FK would allow a church to reference a person whose `home_church_id` points to a different church.

The expected Laravel relationships are:

```php
// Church
public function seniorPastor(): BelongsTo
{
    return $this->belongsTo(Person::class, 'senior_pastor_id');
}

// Person
public function seniorPastorChurch(): HasOne
{
    return $this->hasOne(Church::class, 'senior_pastor_id');
}
```

The relationship should be named `seniorPastor`, not `pastor`, because the application already has multiple pastoral roles and the relationship specifically represents the church's current senior pastor.

### Relationship responsibilities

Use the direct foreign key as the authoritative current senior-pastor assignment.

Continue using `church_affiliations` for:

- Current and historical church roles.
- Pastoral tenure and dates.
- Associate pastors, Spanish pastors, staff, members, missionaries, and other affiliations.
- Recovery evidence during the backfill.

Do not derive the church's senior pastor on every read from `church_affiliations.role`. The direct FK makes the intended one-to-one current designation explicit and efficient.

When a senior pastor is assigned, the application should ensure there is a compatible current church affiliation where appropriate, but the affiliation should not become a competing source of truth. A conflicting ministry profile or affiliation should be reported as a data-quality issue rather than silently overwriting the person's existing role.

The assignment must only be allowed when the selected person's `home_church_id` is the church being edited. A person cannot be a church's senior pastor while their home church points elsewhere.

Changing a senior pastor's `home_church_id` requires an explicit transfer workflow. The application must not silently move the senior-pastor designation to the new home church or leave the old church pointing to the person. The transfer must clear or replace the old church assignment, update the person's home church, and optionally assign the person to the new church within one transaction.

### Why not use affiliations as the current pastor source

`church_affiliations` remains the correct place for church roles and history, but it should not be the ordinary church-to-pastor lookup:

- A church detail page would need to filter current affiliations and then load the related person.
- People lists showing home church and pastor would require an additional relationship hop.
- The existing `role = pastor` value does not uniquely identify the senior pastor.
- The direct FK provides a simpler, indexed church-side lookup while the composite FK guarantees it agrees with `home_church_id`.

The affiliation record may be created or updated alongside a senior-pastor assignment for role history, but `churches.senior_pastor_id` remains the current designation source.

## Legacy Text Transition

The existing `churches.pastor` column must not remain an editable second source of truth.

Use a staged transition:

1. Add `senior_pastor_id`, the supporting indexes, and the composite home-church foreign key while retaining `pastor` temporarily.
2. Update all application reads and writes to use `senior_pastor_id` and `seniorPastor`.
3. Treat the old text as transition-only data. Do not use it as the displayed pastor when a relationship exists.
4. Rename the remaining text to `legacy_pastor_name` or `unlinked_pastor_name` after all code paths stop using `pastor`.
5. Use the renamed field only for unresolved migration/import review.
6. Clear it when a person is successfully linked.
7. Remove the legacy column after the backfill and review queue are complete.

The first migration should not drop or rename the old column before the application release that stops reading and writing it. This keeps deployment order safe.

There should be no long-term `senior_pastor_name` or equivalent denormalized display field. The person's name should always be read from the related `Person` record.

## Backfill and Recovery

### Backfill delivery

Use an additive schema migration plus an idempotent data backfill command. Do not put fuzzy matching and manual-review decisions inside a one-time schema migration.

Recommended command shape:

```text
churches:backfill-senior-pastors
churches:backfill-senior-pastors --dry-run
churches:backfill-senior-pastors --apply
```

The command should process churches in chunks, be safe to rerun, and produce a per-record report containing:

- Church ID and display name.
- Legacy pastor name.
- Selected person ID, if any.
- Candidate person IDs.
- Match reason and confidence category.
- Conflict or review reason.

### Pre-backfill inventory

Before writing links, collect counts for:

- Churches with a nonblank legacy pastor name.
- Churches with no legacy name but exactly one current pastor affiliation.
- Churches with one exact candidate.
- Churches with multiple candidates.
- Churches with no candidate.
- Churches where the legacy name conflicts with the only current pastor affiliation.
- People assigned as senior pastor to more than one church, if any existing data is introduced during testing.

The inventory should be saved with the deployment or import run so the result can be audited.

### Candidate sources

Candidates should be assembled from the following evidence:

1. Current `church_affiliations` for the church with `role = pastor` and `is_current = true`.
2. People whose `home_church_id` is the church and whose `ministry_profiles.primary_role = pastor`.
3. People with a matching visible role of Pastor and a current relationship to the church.
4. Imported source identity mappings when the source provides a person identifier.

Affiliation and ministry-role evidence may suggest candidates, but a candidate is not eligible for the final link unless the candidate's `home_church_id` equals the church ID.

`associate_pastor`, `spanish_pastor`, `pastor_emeritus`, and pastor-spouse roles must not be treated as senior-pastor matches automatically.

### Matching rules

Normalize names consistently before comparison:

- Trim and collapse whitespace.
- Case-fold.
- Remove punctuation and accents.
- Remove leading titles such as `Pastor`, `Rev`, or `Reverend` when they are clearly titles.
- Compare normalized full names, not only first or last names.

Automatically link only high-confidence matches:

- The normalized legacy name exactly matches one candidate's normalized full name.
- The candidate's `home_church_id` equals the church ID.
- The candidate may also have a current affiliation or pastor ministry role for supporting confidence.
- There is only one valid candidate.

If the legacy name is blank and there is exactly one current `pastor` affiliation whose person's `home_church_id` equals the church ID, the command may propose that person, but it should report the reason separately from an exact text match.

Do not automatically apply fuzzy matches, partial-name matches, or common-name matches. Fuzzy matching may be used to generate review suggestions only.

### Review categories

The backfill must leave unresolved records visible for follow-up:

- No matching person record exists.
- Multiple people have the same normalized name.
- The source pastor name differs from the only pastor affiliation.
- The candidate is not currently associated with the church.
- The candidate's `home_church_id` differs from the church.
- The person is already the senior pastor of another church when the unique constraint applies.
- The legacy value contains insufficient or non-person data.

The initial review workflow can be a data-quality report plus the existing person search selector. A dedicated review table can be added later if import conflicts need persistent workflow state.

## Church Assignment Workflow

### Church create and edit

Replace the free-text Pastor input with a person search selector using the existing person-search component.

The form should submit `senior_pastor_id` and allow an empty selection. The selector should show enough context to distinguish duplicate names, such as home church, location, ministry profile, or contact details.

When saving:

- Validate that the selected person exists and is visible to the current user.
- Validate that the selected person's `home_church_id` equals the church ID.
- Enforce the unique assignment rule at the database level.
- Rely on the composite foreign key as the final protection against a home-church mismatch.
- Handle a uniqueness conflict with a user-facing validation message.
- Use a transaction for the church assignment and any associated affiliation update.
- Do not silently create a new person from a free-text name.
- If no person record exists, leave the relationship null and preserve the unresolved name through the review mechanism during transition.

### Assignment service

Centralize assignment behavior in a small domain method or service rather than duplicating it across church forms, imports, and future workflows.

The service should:

- Assign or clear `senior_pastor_id`.
- Reject an assignment when the person's `home_church_id` does not equal the church ID.
- Coordinate senior-pastor assignments with home-church transfers.
- Optionally create or update the compatible current `church_affiliations` row.
- Preserve affiliation history when replacing a previous senior pastor.
- Avoid overwriting an existing non-pastor ministry profile without explicit user action.
- Emit an audit or data-quality event when the selected person's profile or affiliation conflicts with the assignment.

## Church and Person Display Changes

Update all church-facing displays to use the relationship:

- Church index Pastor column.
- Church exports.
- Church detail page.
- Church detail drawer.
- Person drawer church card.
- Person search subtitles where church pastor information is shown.
- Global church search results.
- Data-quality filters and metrics.

On church detail and drawer views:

- Eager-load `seniorPastor` with only the fields needed for display and drawer navigation.
- Show the pastor's current name and useful person information.
- Make the pastor name a person record link.
- Use the existing HTMX drawer link behavior so the pastor's personal drawer opens without losing the church context.
- Show a clear unlinked state when the church has legacy text but no linked person during transition.

## Recruiting Segment Column

After the relationship is available, add the recruiting column using the same optional-column pattern already used by the segment table:

- Available column key: `senior_pastor`.
- Label: `Pastor`.
- Do not include it in the recruiting default column list.
- Display the home church's `seniorPastor` name for the recruit.
- Link the name to the pastor's personal drawer.
- Display `N/A` when the recruit has no church or the church has no linked senior pastor.

The recruiting controller should eager-load the relation only when the optional column is selected, unless the shared church relation is already needed for another selected column.

## Search and Performance

### Database performance

- Add an index or unique index on `churches.senior_pastor_id`.
- Add the composite home-church foreign key so a linked senior pastor must have the church as `home_church_id`.
- Eager-load the relation for church pages and tables that display it.
- Select only the required person columns for list views.
- Avoid per-row queries from Blade templates.
- Keep the foreign-key lookup direct instead of joining through the full affiliation history for ordinary display.
- Load a recruit's pastor through `homeChurch.seniorPastor` without recursively loading the pastor's home church again.

### Church search

Do not copy the person's current name into a permanent church display column. That would recreate the drift problem.

After the legacy text is removed:

- Keep `search_text` for church-owned fields.
- Add a relation-aware pastor search branch using `whereHas('seniorPastor', ...)` or an equivalent indexed join.
- Search the current person record directly so a person name change is immediately reflected.
- Keep the `has_pastor` filter based on `senior_pastor_id`, not the legacy text.

During transition, expose separate states for `has linked pastor` and `has unresolved legacy pastor name` so the old text does not falsely count as a completed link.

## Import Changes

### Pipedrive

The Pipedrive import currently processes organizations before people. Preserve that ordering and add a post-people linking phase.

The linking phase should:

- Use a direct external person ID if the source provides one.
- Otherwise match the source Pastor value against people belonging to the imported organization.
- Prefer a person with a current pastor affiliation and exact normalized name.
- Require the matched person's `home_church_id` to equal the imported church before assigning the link.
- Assign only high-confidence matches.
- Never clear an existing `senior_pastor_id` because an incoming source value is blank.
- Never replace an existing link because a source text value changed without review.
- Record source-name conflicts for data-quality review.
- Keep the source value in the transition field only while it remains unresolved.

The import should be idempotent. Re-running the same source data must not create duplicate people, duplicate affiliations, or change an established senior-pastor link unexpectedly.

### Other imports

Update `EventsNwbbcImportCommand` and any other church import path to use the same assignment/matching service. No import should write the canonical relationship through a free-text `pastor` attribute.

### Recruiting intake

When creating a new church during recruiting intake:

- Offer an existing church selector first.
- Allow selecting an existing senior pastor person when known.
- Allow the relationship to remain null.
- Preserve an unresolved source name only through the transition review field.
- Do not auto-create a person solely from a pastor name without duplicate review.

## Migration and Rollout Order

### Phase 1: Additive schema

1. Add nullable `senior_pastor_id`.
2. Add the unique index on `churches.senior_pastor_id`.
3. Add the supporting unique index on `people (id, home_church_id)`.
4. Add the composite foreign key from `churches (senior_pastor_id, id)` to `people (id, home_church_id)`.
5. Add required model relationships and deletion handling.
6. Retain `churches.pastor` unchanged temporarily.

### Phase 2: Application reads and writes

1. Add centralized senior-pastor assignment behavior.
2. Update church forms and validation.
3. Update church detail and drawer loading.
4. Update church list, exports, filters, search, and person displays.
5. Update recruiting optional column.
6. Update all imports and recruiting intake to stop writing the old field as canonical data.
7. Add transition display for unresolved legacy values.

### Phase 3: Deterministic backfill

1. Run the inventory in dry-run mode.
2. Review the proposed exact matches.
3. Apply only high-confidence matches in chunks.
4. Verify uniqueness and relationship counts.
5. Export unresolved and conflicting records for review.

### Phase 4: Manual review

1. Add or use a data-quality view for unresolved church pastor names.
2. Select the correct person for each unambiguous record.
3. Resolve duplicate-name and conflicting-role cases explicitly.
4. Create missing person records only through the normal person workflow.
5. Ensure selected people have appropriate ministry and church affiliation data.

### Phase 5: Legacy cleanup

1. Rename `pastor` to `legacy_pastor_name` if unresolved source data still needs to be retained.
2. Stop displaying it as the church's pastor when no link exists; show it only as an unresolved data-quality value.
3. After all records and import paths are migrated, remove the legacy column.
4. Remove legacy validation, selectors, search-text generation, and tests.

## Testing Plan

### Model and database tests

- A church can have a null senior pastor.
- A church can link to a person through `senior_pastor_id`.
- A church cannot link to a person whose `home_church_id` points elsewhere.
- Deleting a senior pastor requires clearing the church assignment first.
- The uniqueness constraint prevents duplicate church assignments.
- The inverse person relationship returns the assigned church.

### Backfill tests

- Exact normalized name plus current pastor affiliation links automatically.
- A leading `Pastor` title is normalized correctly.
- A blank legacy name with one unambiguous current pastor affiliation is reported separately.
- A candidate with a different `home_church_id` remains unresolved.
- Multiple matching people remain unresolved.
- Name conflicts remain unresolved.
- Associate, Spanish, emeritus, and spouse roles are not auto-linked as senior pastor.
- Dry-run mode performs no writes.
- Apply mode is idempotent.
- Unresolved legacy names remain available for review.

### Workflow tests

- Church create can select a senior pastor.
- Church edit can replace and clear the senior pastor.
- Church edit rejects a selected person whose home church differs.
- Duplicate assignment returns a validation error.
- A senior pastor cannot change home churches without an explicit transfer.
- A church detail page displays the linked pastor's current name.
- The church drawer links to and opens the pastor's personal drawer.
- A person's name change is reflected immediately on church views.
- Deleting the person through the application workflow clears the assignment first and leaves the church usable with no linked pastor.

### Import tests

- Pipedrive organization and person records with an exact pastor match create the direct link.
- A source blank does not clear an established link.
- A changed or conflicting source pastor name is reported and does not silently replace the link.
- Re-running an import does not create duplicate links.
- Event and recruiting intake imports use the same behavior.

### Recruiting tests

- Pastor is available in the recruiting column selector.
- Pastor is not visible in the default recruiting columns.
- Selecting Pastor displays the linked senior pastor.
- The displayed name links to the pastor's personal drawer.
- Missing church or missing senior pastor displays the empty state.

### Search and performance tests

- Church search finds a church by its linked pastor's current name.
- Renaming the person changes search results without rebuilding a church name field.
- `has_pastor` uses the foreign key, not unresolved legacy text.
- A linked church and senior pastor always agree on `home_church_id` and church ID.
- Church and recruiting list views do not issue one query per row for pastor display.

## Acceptance Criteria

The work is complete when:

- `Church::seniorPastor()` is the canonical current pastor relationship.
- `people.home_church_id` remains the person's indexed current home-church pointer.
- Every linked senior pastor has the same church as their `home_church_id`, enforced by application workflow and database constraint.
- No normal application workflow writes a pastor name as canonical church data.
- Existing high-confidence pastor records are linked automatically.
- Ambiguous records are not guessed and are available for review.
- Church detail and drawer views show enriched pastor information with a working personal drawer link.
- The recruiting Pastor column is optional and hidden by default.
- Imports preserve established links and surface conflicts instead of silently drifting.
- Legacy text is either removed or explicitly isolated as unresolved transition data.
- Database and feature tests cover the relationship, recovery, imports, UI, and no-drift behavior.

## Resolved Cardinality

The model treats the relationship as one-to-one in both directions:

- Each church has at most one current senior pastor.
- A person can be the senior pastor of at most one church.
- A linked senior pastor's `home_church_id` must equal that church's ID.
