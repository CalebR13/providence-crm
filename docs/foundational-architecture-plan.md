# Foundational Architecture Plan

> Historical planning context: this document records the original Bridge
> foundation plan. Its Old Paths event-integration recommendations are superseded
> by the accepted [Old Paths application ownership ADR](old-paths-2026/ARCHITECTURE.md).
> Current code and the ADR take precedence over incomplete or deferred statements
> below. All phase labels, "next milestone" statements, and claims that campaigns
> or integrations are deferred are frozen historical snapshots, not current
> implementation status.

This plan covers the foundational modeling work that should be implemented early for NW Bridge. The goal is to preserve core facts in durable models before the app accumulates data and workflows that would be hard to migrate later.

The current app centers on `people`, `churches`, `people_roles`, and `recruiting_activities`. Providence/prospect fields currently live directly on `people`, spouse is a one-way `spouse_id`, church pastor is a string, and activities are recruiting records tied mainly to churches. The vision requires richer optional profiles, households, relationship graphs, event attendance, mailouts, notes, timelines, external syncs, and scoring. Those should not all continue to be modeled as nullable columns on `people`.

## Recommendation

Treat this as one architecture initiative split into phases. Do not ship all items in a single implementation batch.

Phase 1 and Phase 2 are the critical foundation. Phase 3 and Phase 4 build on that foundation.

| Phase | Goal | Reason |
| --- | --- | --- |
| Phase 1 | Add foundational tables and backfill existing data with minimal UI disruption | Complete: durable architecture is in place without rewriting every screen |
| Phase 2 | Move current People/Church behavior onto the new models | Mostly complete: dual-writes, profile-backed reads/filters/sorts, and import matching exist; remaining work is data quality and household/pastor-specific workflows |
| Phase 3 | Add timeline, notes, attendance, and campaign primitives | Complete: notes, person timeline, events, attendance, and recruiting activity bridging are implemented; campaigns/audit remain deferred until needed |
| Import parity bridge | Move activity and remaining import fields onto foundation models | Next milestone before Phase 4; required so scoring has complete raw facts instead of only manually entered/timeline data |
| Phase 4 | Add scoring, search visibility rules, and legacy cleanup | Not ready yet; wait until import parity covers activities and other score/visibility-relevant fields |

## Core Modeling Principles

- Keep `people` for identity and universal contact basics.
- Use profile tables for optional domain-specific fields.
- Use relationships and affiliations for facts that can change over time.
- Store raw dated facts before implementing scoring algorithms.
- Use source/reference tables for integrations instead of adding one source ID column per system.
- Preserve legacy columns temporarily during migration, but stop adding new domain columns to `people` unless they apply to every person.

## Phase 1: Core Schema Foundation

Status: implemented on 2026-07-02.

Implemented migrations:

- `2026_07_02_000000_create_foundational_architecture_tables.php`
- `2026_07_02_000100_backfill_foundational_architecture_tables.php`

Implemented models and relationships:

- Profile models: `RecruitingProfile`, `AcademicProfile`, `MinistryProfile`, `GuestSpeakerProfile`
- Household models: `Household`, `HouseholdMember`
- Relationship and affiliation models: `PersonRelationship`, `ChurchAffiliation`
- Timeline/source models: `Activity`, `ActivityTarget`, `Note`, `ExternalReference`, `Event`, `EventAttendance`
- `Person` and `Church` now expose additive relationships for the new foundation tables.

Compatibility notes:

- Existing `people` columns remain the source used by current screens and import paths until Phase 2.
- First-class note records exist, but `people.notes` is still a legacy text attribute. Use `$person->notes()` for the new note relation until the legacy column is removed or renamed.
- `person_relationships` stores spouse links as one row, using `relationships` and `relatedRelationships` for bidirectional lookup.
- `people.visibility`, `people.is_minor`, and `people.searchable` were all added. Default search/index behavior has not yet been changed.
- `external_references` has been backfilled from `people.pipedrive_id` and `churches.pipedrive_id`; current imports still write the legacy columns until Phase 2.

Verification:

- `ddev php artisan migrate:fresh` passes.
- `ddev php artisan test` passes.
- Phase 1 coverage lives in `tests/Feature/Phase1ArchitectureTest.php`.

### 1. Profile Architecture

Current problem: `people` already contains Providence/prospect/student fields directly. Adding Ministry, Prospect, Student, Guest Speaker, and future profile fields as nullable columns will make the person model harder to reason about and harder to query cleanly.

Plan:

- Add typed one-to-one profile tables keyed by `person_id`.
- Treat row existence as the profile toggle being ON.
- Keep frequently filtered and scored fields as typed columns, not generic JSON/EAV fields.
- Keep `people_roles` as display/filter tags for now, but derive roles from profile rows and church affiliations where practical.

Recommended tables:

| Table | Purpose |
| --- | --- |
| `recruiting_profiles` | Recruiting/prospect-specific fields |
| `academic_profiles` | Current student, alumni, former student, completion, and academic fields |
| `ministry_profiles` | Ministry-specific fields that are not church-role history |
| `guest_speaker_profiles` | Speaker-specific fields such as bio, headshot, snacks, shirt size |

Initial field mapping:

| Existing Field | Target |
| --- | --- |
| `people.relationship_status` | Split between `recruiting_profiles` and `academic_profiles` |
| `people.interest_level` | `recruiting_profiles.engagement_stage` |
| `people.hs_grad_year` | `recruiting_profiles.hs_grad_year` |
| `people.majors_of_interest` | `recruiting_profiles.majors_of_interest` initially JSON, later normalized if needed |
| `people.origin` | `recruiting_profiles.origin` |
| `people.recruited_church_id` | `recruiting_profiles.recruited_church_id` |
| `people.pbc_grad_year` | `academic_profiles.pbc_grad_year` |
| `people.major_studied` | `academic_profiles.major_studied` |
| `people.completion_status` | `academic_profiles.completion_status` |
| `people.ministry_role` | Prefer `church_affiliations.role`; copy into `ministry_profiles.primary_role` only if needed |

Implementation notes:

- Do not drop existing `people` columns in Phase 1.
- Backfill profile rows from existing `people` data.
- Add model relationships on `Person` for all profile tables.
- Add a small compatibility layer on `Person` for current UI while controllers/views are migrated in Phase 2.

Implementation status:

- Complete. Legacy columns were preserved, profile tables were added, existing data was backfilled, `Person` relationships were added, and compatibility helpers were added.

### 2. Split Providence, Prospect, And Student Status

Current problem: `relationship_status` currently indicates too many concepts: whether the person has a Providence profile, whether they are a prospect, whether they attended, and which role should be derived.

Plan:

- Model Providence affiliation separately from recruiting stage and student/alumni status.
- Do not make “Prospect” and “Student” mutually exclusive at the database level.
- Allow a person to have multiple enabled profiles: ministry contact, Providence alumnus, guest speaker, prospect contact, etc.

Recommended status fields:

| Field | Table | Examples |
| --- | --- | --- |
| `engagement_stage` | `recruiting_profiles` | aware, engaged, committed, not_interested, declined |
| `student_status` | `academic_profiles` | current_student, alumni, former_student |
| `completion_status` | `academic_profiles` | graduated, walked, withdrew, transferred, dismissed |

Validation checkpoint:

- A person can be a pastor and an alumnus.
- A person can be a guest speaker and a ministry contact.
- Prospect filters do not depend on `people.relationship_status`.

Implementation status:

- Schema support is complete. Prospect filters still depend on legacy `people.relationship_status` until Phase 2 moves query behavior to profile tables.

### 3. Households

Current problem: spouse, address, children, and church are currently person-level. Household-level synchronization will be painful after a lot of spouse/child data is entered.

Plan:

- Add `households` for shared address/church defaults.
- Add `household_members` to link people into households with role and visibility metadata.
- Keep person-level address/church fields temporarily as overrides or legacy data until UI is migrated.

Recommended schema:

`households`:

- `id`
- `name` nullable
- `church_id` nullable foreign key to `churches`
- `address_street` nullable
- `address_city` nullable
- `address_state` nullable
- `address_zip` nullable
- timestamps

`household_members`:

- `id`
- `household_id`
- `person_id`
- `role` such as adult, spouse, child, dependent, other
- `is_primary_contact` boolean
- `joined_at` nullable
- `left_at` nullable
- timestamps
- unique active membership constraint where practical

Implementation notes:

- Spouse linking should eventually create a household if neither spouse has one.
- Children should be normal `people` records connected through `household_members` and/or `person_relationships`.
- Household fields should be inherited by people unless explicitly overridden.

Implementation status:

- Tables, models, and relationships are complete. Automatic spouse-to-household creation and inherited address/church behavior remain Phase 2/3 workflow work.

### 4. Person Relationships

Current problem: `spouse_id` handles only one relationship type and only one direction. The vision includes family relations and ministry influence connections.

Plan:

- Add a generic person relationship graph.
- Represent spouse, sibling, parent, child, youth pastor, mentor, ministry connection, referral, and similar links as rows.
- Preserve inverse semantics either by storing paired rows or deriving inverse labels from relationship type definitions.

Recommended schema:

`person_relationships`:

- `id`
- `person_id`
- `related_person_id`
- `category` such as family, ministry, referral, other
- `type` such as spouse, sibling, parent, child, youth_pastor, mentor
- `label` nullable custom label
- `inverse_label` nullable custom inverse label
- `started_at` nullable
- `ended_at` nullable
- `notes` nullable
- timestamps

Implementation notes:

- Add a database guard to prevent self-relationships.
- Decide whether spouse is stored as two rows or one row with inverse lookup. One row is simpler for data integrity; two rows can simplify querying. Prefer one row unless UI needs drive otherwise.
- Keep `people.spouse_id` during migration, but write new spouse links into `person_relationships`.

Implementation status:

- Table, model, relationships, and spouse backfill are complete. Spouse links are stored as one row. New UI/import writes still need to write `person_relationships` in Phase 2.

### 5. Church Affiliations

Current problem: `churches.pastor` is a string, `people.home_church_id` is a single current church, and ministry role lives on `people`. This cannot model historical ministry tenure or linked pastors well.

Plan:

- Add church affiliation history that links people to churches with roles and date ranges.
- Use this to model pastors, assistant pastors, members, school staff, missionaries, and related positions.
- Eventually derive a church’s current pastor from current affiliations instead of `churches.pastor`.

Recommended schema:

`church_affiliations`:

- `id`
- `person_id`
- `church_id`
- `role` such as pastor, assistant_pastor, member, missionary, teacher
- `title` nullable display title
- `started_at` nullable
- `ended_at` nullable
- `is_current` boolean
- `is_primary` boolean
- `source` nullable
- timestamps

Implementation notes:

- Backfill current `people.home_church_id` into member affiliations where useful.
- Backfill `people.ministry_role` into current church affiliations when a home church exists.
- Backfill `churches.pastor` as either a text-only pending affiliation or leave it as legacy until matched to a person.
- Keep `people.home_church_id` temporarily for current screens.

Implementation status:

- Table, model, relationships, and current `people.home_church_id`/`people.ministry_role` backfill are complete. `churches.pastor` remains legacy text until a person-matching workflow exists.

### 6. Generic Activities And Timeline Facts

Current problem: `recruiting_activities` are event-like records tied mainly to churches. The vision needs calls, texts, emails, event attendance, mailouts, notes, QR visits, coupon redemptions, tour contacts, and score-impacting activities.

Plan:

- Add a generic activity model that can target people, churches, households, events, and campaigns.
- Keep activities as dated facts with type/category/source.
- Add score metadata now, but defer final score calculation.

Recommended schema:

`activities`:

- `id`
- `type` such as call, text, email, mailout, event_attendance, campus_visit, tour_stop, note_activity, import_event
- `category` such as recruiting, ministry, event, communication, system
- `title`
- `body` nullable
- `occurred_at`
- `created_by` nullable foreign key to users
- `source` nullable such as manual, pipedrive, events_nwbbc, pbcmaverick, mail_merge
- `source_reference` nullable
- `score_weight` nullable
- `score_category` nullable
- `decays` boolean default true
- `decay_floor` nullable
- timestamps

`activity_targets`:

- `id`
- `activity_id`
- `target_type`
- `target_id`
- `role` nullable such as recipient, attendee, speaker, church, household
- timestamps

Implementation notes:

- Existing `recruiting_activities` can remain during Phase 1.
- In Phase 3, either migrate them to `activities` or create activities when recruiting activities are created.
- A single bulk mailout activity should have many person targets.

Implementation status:

- Tables, models, relationships, and score metadata fields are complete. Existing `recruiting_activities` remain separate until Phase 3 bridging/migration.

### 7. First-Class Notes

Current problem: `people.notes` is a single text field. It cannot preserve author, timestamp, rich text, edit history, or timeline order.

Plan:

- Add notes as first-class records targetable to people, churches, households, events, campaigns, or activities.
- Add author/timestamp fields immediately.
- Add note revisions or audit logging before notes become heavily edited.

Recommended schema:

`notes`:

- `id`
- `notable_type`
- `notable_id`
- `body`
- `format` such as plain, markdown, rich_text
- `created_by` nullable foreign key to users
- `updated_by` nullable foreign key to users
- timestamps

Optional future schema:

`note_revisions`:

- `id`
- `note_id`
- `body`
- `format`
- `created_by`
- `created_at`

Implementation notes:

- Migrate `people.notes` into one legacy note per person.
- Keep `people.notes` during migration, but stop writing new notes there.
- Show notes in the person timeline in Phase 3.

Implementation status:

- Table, model, relationships, and legacy note backfill are complete. Current forms still write `people.notes`; Phase 3 should move UI writes to `notes`. Because `people.notes` exists, call `$person->notes()` for the relation.

### 8. External Identity And Source Mapping

Current problem: Pipedrive IDs are stored directly on `people` and `churches`. Future systems include PBC Maverick, events.nwbbc.com, QR URLs, mail/coupon systems, and possibly email providers.

Plan:

- Add a generic external references table.
- Backfill Pipedrive person and church IDs.
- Use external references in future imports/syncs.

Recommended schema:

`external_references`:

- `id`
- `referencable_type`
- `referencable_id`
- `source` such as pipedrive, pbcmaverick, events_nwbbc, smarty, mail_merge
- `external_id`
- `external_url` nullable
- `metadata` nullable JSON
- `last_synced_at` nullable
- timestamps
- unique index on `source`, `external_id`, `referencable_type`

Optional schema:

`import_runs`:

- `id`
- `source`
- `status`
- `started_at`
- `finished_at`
- `created_by` nullable
- `summary` JSON nullable
- `error` text nullable

Implementation notes:

- Keep `pipedrive_id` columns temporarily for current import compatibility.
- New sync/import code should prefer `external_references`.

Implementation status:

- Table, model, relationships, and Pipedrive reference backfill are complete. Current import paths still rely on legacy `pipedrive_id` columns until Phase 2.

### 9. Event Attendance

Current problem: event attendance is core to engagement and scoring, but there is no durable model for it.

Plan:

- Add events and attendance records before syncing external event data.
- Allow attendance to link to a person, church, or both.
- Preserve external IDs for matching.

Recommended schema:

`events`:

- `id`
- `name`
- `type` such as camp, conference, church_service, tour_stop, college_event
- `season` nullable
- `starts_at` nullable
- `ends_at` nullable
- `location` nullable
- `source` nullable
- timestamps

`event_attendances`:

- `id`
- `event_id`
- `person_id` nullable
- `church_id` nullable
- `status` such as attended, registered, declined, no_show
- `role` such as attendee, speaker, sponsor, pastor, student
- `occurred_at` nullable
- `source` nullable
- `external_reference_id` nullable
- timestamps

Implementation notes:

- Attendance can create or be represented by an `activities` row in Phase 3.
- Church-level attendance should not always be inferred from person attendance. Store explicit church attendance when known.

Implementation status:

- Tables, models, and relationships are complete. Event screens/imports and activity bridging remain Phase 3 work.

### 10. Score Input Model

Current problem: The app eventually needs sophisticated scoring with decay, category breakdowns, profile facts, activity facts, and church rollups. The exact algorithm should wait, but the raw facts must be stored now.

Plan:

- Store score-relevant data as dated activities/profile facts.
- Add score metadata to activity/profile/event records where practical.
- Defer final aggregate score calculation until facts exist.

Recommended initial approach:

- Store `score_weight`, `score_category`, `decays`, and `decay_floor` on `activities`.
- Store relevant profile facts in profile tables with dates where possible.
- Add score rules in Phase 4.

Optional Phase 4 schema:

`score_rules`:

- `id`
- `name`
- `subject_type` such as person, church
- `fact_type` such as activity, profile, calculation
- `category`
- `weight`
- `decay_strategy`
- `decay_floor`
- `is_active`
- timestamps

`score_snapshots`:

- `id`
- `subject_type`
- `subject_id`
- `category`
- `score`
- `calculated_at`
- `breakdown` JSON nullable
- timestamps

Implementation notes:

- Do not store only a final score.
- Always keep enough raw facts to recalculate when rules change.

Implementation status:

- Activity score input fields are complete. Score rules, calculations, and snapshots remain Phase 4 work.

### 11. Child And Search Visibility

Current problem: The vision needs child records that are real people but hidden from default search/index behavior.

Plan:

- Add visibility fields before importing/creating children at scale.
- Update global search and People index in later phases.

Recommended fields on `people`:

- `visibility` enum/string such as normal, hidden, private
- `is_minor` boolean default false
- `searchable` boolean default true, or derive from `visibility`

Implementation notes:

- Children should usually be `visibility = hidden` or `searchable = false` by default.
- Direct links from household/person detail pages should still show children.

Implementation status:

- Fields are complete. People index and global search visibility behavior remains Phase 4 work unless child import/creation arrives sooner.

## Phase 2: Move Existing Behavior Onto New Models

Status: mostly complete as of 2026-07-02; keep Phase 2 open until the remaining legacy compatibility edges below are intentionally closed.

Phase 2 updates the current app to use the new foundation while preserving existing user workflows.

Updated after Phase 1:

- Schema, models, relationships, and legacy backfills are already complete.
- Phase 2 should focus on dual-writing and then reading/querying from the new tables, not adding more foundation tables.
- Keep existing user workflows stable while each controller/import path is moved.

Completed so far:

- Person create/update saves legacy fields and syncs recruiting, academic, ministry, church affiliation, spouse relationship, and Pipedrive external reference records through `Person::syncFoundationFromLegacy()`.
- Interest-card import syncs recruiting profile data through the same foundation path.
- People and Recruiting filters query profile tables for recruiting stage, academic status/year, origin, recruited church, and majors where applicable.
- Current People/Recruiting/dashboard/detail views read profile and affiliation data first, with legacy columns retained as transition fallback.
- Person forms initialize profile fields from profile rows first so profile-only data can be edited safely.
- People/Recruiting sorting uses profile/affiliation joins for profile-backed columns.
- Pipedrive import creates/updates profile rows, roles, spouse relationships, church affiliations, and external references while retaining legacy `pipedrive_id` compatibility.
- Pipedrive import matching now prefers `external_references` before legacy `pipedrive_id` columns.
- Phase 2 happy-path coverage exists in `tests/Feature/Phase2ArchitectureTest.php`.

Remaining before Phase 2 is complete:

- Data quality checks should be reviewed for household-specific behavior once household workflows exist.
- `churches.pastor` remains legacy text until a pastor-to-person matching workflow exists.
- Legacy columns remain compatibility fallbacks and should not be removed until Phase 3 notes/timeline work and Phase 4 cleanup are ready.

Tasks:

| Area | Work |
| --- | --- |
| Models | Already complete for Phase 1; add only query scopes/helper methods needed by migrated screens |
| Person forms | Dual-write Providence/prospect/student fields into profile tables, then stop writing legacy columns once all readers are migrated |
| Person show page | Read profile fields through relationships while preserving current display behavior |
| People index filters | Query profile tables for Providence/prospect/student filters instead of legacy `people` fields |
| Recruiting Central | Query `recruiting_profiles` instead of `people.interest_level`, `people.hs_grad_year`, `people.origin`, and `people.majors_of_interest` |
| ImportController | Dual-write prospect profiles and external references during interest-card import |
| Pipedrive import | Upsert people/churches/profiles/roles/external references while keeping legacy `pipedrive_id` compatibility during transition |
| Spouse links | Write new spouse changes to `person_relationships` as the durable source while preserving `people.spouse_id` for old screens |
| Church affiliation writes | Save home church/ministry role changes to `church_affiliations` while preserving legacy fields during transition |
| Role derivation | Rework derived roles so they come from profile rows and church affiliations, with `people_roles` still used as visible tags |
| Data quality | Update checks to use households/profiles/affiliations where appropriate |

Validation checkpoints:

- Existing People list still works.
- Existing person create/edit/show flows still work.
- Recruiting Central returns the same expected prospects.
- Pipedrive dry run/import still works.
- Interest-card import still creates prospects.
- Existing roles remain visible.
- Legacy and foundation data stay in sync during the transition.

## Phase 3: Timeline, Notes, Events, And Campaign Primitives

Status: implemented on 2026-07-02, with campaigns and audit/changelog intentionally deferred.

Phase 3 turns the new data model into visible CRM behavior.

Updated after Phase 1:

- `notes`, `activities`, `activity_targets`, `events`, and `event_attendances` already exist.
- Phase 3 should build UI, imports, timelines, and bridges on top of those tables.
- Legacy `people.notes` has already been backfilled into `notes`, but existing forms still write `people.notes` until the notes UI is replaced.

Tasks:

| Area | Work |
| --- | --- |
| Notes UI | Complete: person notes are authored records written to `notes`; legacy `people.notes` is no longer updated by person forms |
| Legacy note migration | Complete from Phase 1; legacy `people.notes` remains available as timeline/drawer fallback only |
| Timeline card | Complete for person detail pages: notes, person-targeted activities, and event attendance are merged by date |
| Recruiting activities | Complete for new/updated rows: `recruiting_activities` bridge to generic `activities` and church `activity_targets` through `activity_id` |
| Events | Complete: basic event CRUD and manual attendance for people/churches use existing `events` and `event_attendances` tables |
| Campaigns | Deferred: no campaign tables were added because no immediate mailout workflow was required; generic activity targets remain ready |
| Changelog | Deferred: notes are create-only in Phase 3, so broad audit/revision tracking can wait until editable notes/profile history are introduced |

Optional campaign schema:

`campaigns`:

- `id`
- `type` such as mailout, email, sms
- `title`
- `sent_at` nullable
- `file_path` nullable
- `created_by` nullable
- timestamps

`campaign_recipients`:

- `id`
- `campaign_id`
- `person_id`
- `status`
- `unique_token` nullable
- `metadata` JSON nullable
- timestamps

Validation checkpoints:

- Person timeline displays notes, activities, and event attendance in date order.
- Manual event attendance can target people and churches.
- Legacy notes are not lost and remain visible as fallback.
- Existing `people.notes` is no longer the destination for new UI notes before cleanup begins.
- Future mailout QR/coupon tracking can still attach to campaign recipient rows if campaigns are added later.

Verification:

- `ddev php artisan test` passes.
- Phase 3 coverage lives in `tests/Feature/Phase3ArchitectureTest.php`.

## Import Parity Bridge: Required Before Phase 4

Status: next milestone before Phase 4.

Phase 3 added the visible CRM primitives, but Phase 4 scoring would be premature if imported activity history and remaining import fields are incomplete. This bridge makes imports produce the same durable facts that manual screens now produce.

Tasks:

| Area | Work |
| --- | --- |
| Recruiting activity import parity | Ensure any imported recruiting visits/presentations/events create or update `recruiting_activities` and bridge to generic `activities` with correct `activity_targets` |
| Pipedrive activity import | Import Pipedrive notes/activities where available into `activities` and/or `notes`, preserving external IDs in `external_references` or `source_reference` |
| Event import parity | Map external event attendance data into `events`, `event_attendances`, and timeline-visible activity facts when source data is available |
| Profile field parity | Audit interest-card and Pipedrive imports for fields still written only to legacy `people` columns and move them to profile/affiliation/reference models |
| Source identity | Prefer `external_references` for imported people, churches, events, activities, and attendance records so reruns update instead of duplicate |
| Import idempotency | Add tests that re-running imports updates existing foundation records without duplicating notes, activities, attendance, or references |
| Import coverage | Add feature tests for imported activities/notes/events appearing in person timelines and being available as score inputs |

Validation checkpoints:

- Imported activities appear in person/church timelines through `activities` and `activity_targets`.
- Imported notes are first-class `notes` records, not new writes to legacy text fields.
- Imported event attendance creates durable `event_attendances` and remains linked to external source IDs.
- Re-running the same import does not duplicate timeline facts.
- Score-relevant imported facts have dates, source metadata, categories, and stable references.
- Legacy fields are not the only destination for any field needed by Phase 4 scoring, search visibility, or cleanup.

After this bridge is complete, Phase 4 can start with confidence that scoring is not biased toward only manually entered records.

## Phase 4: Scoring, Visibility, And Cleanup

Status: planned after the import parity bridge.

Phase 4 builds the scoring layer and removes legacy fields after the app has been migrated and imports populate equivalent foundation facts.

Updated after Phase 3:

- `activities` already include `score_weight`, `score_category`, `decays`, and `decay_floor`.
- Person timelines already display notes, person-targeted activities, and event attendance.
- `people.visibility`, `people.is_minor`, and `people.searchable` already exist, but search/index behavior has not been changed.
- Scoring should use both manually entered and imported foundation facts.

Tasks:

| Area | Work |
| --- | --- |
| Score rules | Add configurable weights, categories, decay strategies, and floors |
| Score calculation | Calculate person scores from activities, profile facts, events, and calculations |
| Score snapshots | Cache current score totals and category breakdowns if query performance requires it |
| Church score | Derive from explicit church activities, attendance, affiliations, pastor score, and member scores |
| Search visibility | Apply existing `visibility`, `is_minor`, and `searchable` fields to default global search and People index |
| Legacy cleanup | Drop old `people` profile/status columns only after all screens and imports use new tables |

Validation checkpoints:

- Score can be recalculated from raw facts.
- Score breakdowns explain the final number.
- Child records do not appear in default search.
- Imported and manually entered activity facts contribute consistently to scores.
- Legacy columns are unused by screens and imports before removal.

## Suggested Implementation Order

1. Complete: add migrations and models for profile tables.
2. Complete: add migrations and models for households, household members, person relationships, and church affiliations.
3. Complete: add migrations and models for external references.
4. Complete: backfill existing people/church data into profile and external reference tables.
5. Complete: add migrations and models for activities, activity targets, notes, events, and event attendance.
6. Mostly complete: update `Person`, `Church`, and related controllers to use new relationships while preserving current UI.
7. Partially complete: update import paths to populate new models; next work is activity/import parity before Phase 4.
8. Complete: add timeline and first-class notes UI.
9. Next: improve import parity for activities, notes, event attendance, source identity, and remaining profile fields.
10. Add search visibility behavior.
11. Add score rules/calculation/snapshots.
12. Remove legacy fields only after verification.

## Testing Plan

| Test Area | Required Coverage |
| --- | --- |
| Profile backfill | Covered in `Phase1ArchitectureTest`; maintain coverage as fields move |
| Person create/edit | New profile data is saved to profile tables |
| Person show/index | Existing displays and filters still work |
| Recruiting Central | Prospect filters and pipeline counts match expected data |
| Pipedrive import | Upserts people, churches, profiles, roles, spouse links, and external references; activity/note parity still needed before Phase 4 |
| Interest-card import | Creates/updates prospects and their profile data |
| Household linking | Phase 1 table/model coverage exists; add workflow tests when spouse/children UI writes households |
| Person relationships | Covered for spouse backfill and bidirectional querying in `Phase1ArchitectureTest`; expand for family/ministry UI |
| Church affiliations | Covered for current home church/ministry role backfill; add pastor matching tests when implemented |
| Notes | Covered for legacy backfill, relation behavior, first-class UI writes, and person timeline display |
| Activities | Covered for targets, score fields, and recruiting activity bridge; add import parity tests before Phase 4 |
| Event attendance | Covered for person/church/event links and manual attendance screens; add import parity tests before Phase 4 |
| Search visibility | Fields are covered; add default search/index exclusion tests when behavior is implemented |
| Score inputs | Activity score input fields are covered; add import parity tests before scoring and scoring rule/calculation tests in Phase 4 |

## Deferrable Work That Depends On This Foundation

These features can wait as long as the foundational models above are in place:

- Guest speaker screen polish and speaker-specific workflows.
- Exact connection score algorithm.
- Church aggregate score algorithm.
- Rich text editor for notes.
- PBC Maverick sync implementation.
- events.nwbbc.com sync implementation.
- Smarty Streets integration.
- Mileage calculation.
- Detailed ministry tenure UI.
- Full spouse/household merge conflict UI.

## Resolved And Remaining Decisions

Resolved for Phase 1:

- Spouse relationships are stored as one `person_relationships` row, with inverse lookup through `relatedRelationships`.
- Household church/address does not replace person-level fields yet; legacy person fields remain during the transition.
- `majors_of_interest` remains JSON in `recruiting_profiles` initially.
- Visibility uses all three fields: `people.visibility`, `people.is_minor`, and `people.searchable`.

Still open for future phases:

- Whether to add an audit package or build a small internal changelog table before heavy timeline/profile editing.
- Campaign/mailout models are deferred until the first concrete mailout workflow requires them.
- When to stop dual-writing legacy `people` profile fields and treat profile tables as the only write target.
- When to remove or rename `people.notes` so `$person->notes` no longer conflicts conceptually with `$person->notes()`.
- How to match legacy `churches.pastor` text to real `people` records for current pastor affiliations.
- Which imported activity/note/event sources need parity before Phase 4 scoring can start.
