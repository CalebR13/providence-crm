# Foundational Architecture Plan

This plan covers the foundational modeling work that should be implemented early for the Providence CRM. The goal is to preserve core facts in durable models before the app accumulates data and workflows that would be hard to migrate later.

The current app centers on `people`, `churches`, `people_roles`, and `recruiting_activities`. Providence/prospect fields currently live directly on `people`, spouse is a one-way `spouse_id`, church pastor is a string, and activities are recruiting records tied mainly to churches. The vision requires richer optional profiles, households, relationship graphs, event attendance, mailouts, notes, timelines, external syncs, and scoring. Those should not all continue to be modeled as nullable columns on `people`.

## Recommendation

Treat this as one architecture initiative split into phases. Do not ship all items in a single implementation batch.

Phase 1 and Phase 2 are the critical foundation. Phase 3 and Phase 4 build on that foundation.

| Phase | Goal | Reason |
| --- | --- | --- |
| Phase 1 | Add foundational tables and backfill existing data with minimal UI disruption | Locks in durable architecture without rewriting every screen at once |
| Phase 2 | Move current People/Church behavior onto the new models | Keeps existing workflows working while reducing `people` table overload |
| Phase 3 | Add timeline, notes, attendance, and campaign primitives | Enables scoring, mailouts, event sync, and history views |
| Phase 4 | Add scoring, search visibility rules, and legacy cleanup | Depends on profiles, activities, households, and attendance existing first |

## Core Modeling Principles

- Keep `people` for identity and universal contact basics.
- Use profile tables for optional domain-specific fields.
- Use relationships and affiliations for facts that can change over time.
- Store raw dated facts before implementing scoring algorithms.
- Use source/reference tables for integrations instead of adding one source ID column per system.
- Preserve legacy columns temporarily during migration, but stop adding new domain columns to `people` unless they apply to every person.

## Phase 1: Core Schema Foundation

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
| `providence_profiles` | General Providence identity/status for someone related to Providence/PBC |
| `prospect_profiles` | Recruiting/prospect-specific fields |
| `student_profiles` | Current student, alumni, former student, completion, and academic fields |
| `ministry_profiles` | Ministry-specific fields that are not church-role history |
| `guest_speaker_profiles` | Speaker-specific fields such as bio, headshot, snacks, shirt size |

Initial field mapping:

| Existing Field | Target |
| --- | --- |
| `people.has_providence_profile` | Existence of `providence_profiles` row |
| `people.relationship_status` | Split between `providence_profiles.status` and/or `student_profiles.status` |
| `people.interest_level` | `prospect_profiles.engagement_stage` |
| `people.hs_grad_year` | `prospect_profiles.hs_grad_year` |
| `people.majors_of_interest` | `prospect_profiles.majors_of_interest` initially JSON, later normalized if needed |
| `people.origin` | `prospect_profiles.origin` |
| `people.recruited_church_id` | `prospect_profiles.recruited_church_id` |
| `people.pbc_grad_year` | `student_profiles.pbc_grad_year` |
| `people.major_studied` | `student_profiles.major_studied` |
| `people.completion_status` | `student_profiles.completion_status` |
| `people.ministry_role` | Prefer `church_affiliations.role`; copy into `ministry_profiles.primary_role` only if needed |

Implementation notes:

- Do not drop existing `people` columns in Phase 1.
- Backfill profile rows from existing `people` data.
- Add model relationships on `Person` for all profile tables.
- Add a small compatibility layer on `Person` for current UI while controllers/views are migrated in Phase 2.

### 2. Split Providence, Prospect, And Student Status

Current problem: `relationship_status` currently indicates too many concepts: whether the person has a Providence profile, whether they are a prospect, whether they attended, and which role should be derived.

Plan:

- Model Providence affiliation separately from recruiting stage and student/alumni status.
- Do not make “Prospect” and “Student” mutually exclusive at the database level.
- Allow a person to have multiple enabled profiles: ministry contact, Providence alumnus, guest speaker, prospect contact, etc.

Recommended status fields:

| Field | Table | Examples |
| --- | --- | --- |
| `status` | `providence_profiles` | active, inactive, archived |
| `engagement_stage` | `prospect_profiles` | aware, engaged, committed, not_interested, declined |
| `student_status` | `student_profiles` | current_student, alumni, former_student |
| `completion_status` | `student_profiles` | graduated, walked, withdrew, transferred, dismissed |

Validation checkpoint:

- A person can be a pastor and an alumnus.
- A person can be a guest speaker and a ministry contact.
- Prospect filters do not depend on `people.relationship_status`.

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

## Phase 2: Move Existing Behavior Onto New Models

Phase 2 updates the current app to use the new foundation while preserving existing user workflows.

Tasks:

| Area | Work |
| --- | --- |
| Models | Add Eloquent relationships for profiles, households, relationships, affiliations, notes, activities, events, and external references |
| Person forms | Save Providence/prospect/student fields into profile tables instead of `people` |
| Person show page | Read profile fields through relationships |
| People index filters | Query profile tables for Providence/prospect/student filters |
| Recruiting Central | Query `prospect_profiles` instead of `people.interest_level`, `people.hs_grad_year`, `people.origin`, and `people.majors_of_interest` |
| ImportController | Create/update prospect profiles and external references during interest-card import |
| Pipedrive import | Upsert people/churches/profiles/roles/external references without relying only on `pipedrive_id` columns |
| Role derivation | Rework derived roles so they come from profile rows and church affiliations |
| Data quality | Update checks to use households/profiles/affiliations where appropriate |

Validation checkpoints:

- Existing People list still works.
- Existing person create/edit/show flows still work.
- Recruiting Central returns the same expected prospects.
- Pipedrive dry run/import still works.
- Interest-card import still creates prospects.
- Existing roles remain visible.

## Phase 3: Timeline, Notes, Events, And Campaign Primitives

Phase 3 turns the new data model into visible CRM behavior.

Tasks:

| Area | Work |
| --- | --- |
| Notes UI | Replace single person notes field with authored notes |
| Legacy note migration | Convert `people.notes` text into legacy note records |
| Timeline card | Show merged notes, activities, event attendance, profile changes, and future changelog entries |
| Recruiting activities | Bridge or migrate `recruiting_activities` into generic `activities` |
| Events | Add basic event and attendance screens or import stubs |
| Campaigns | If mailouts are near-term, add `campaigns` and `campaign_recipients`; otherwise keep activity targets ready |
| Changelog | Add audit package or internal audit records before heavy editing starts |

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

- Person timeline displays notes and activities in date order.
- Bulk event attendance can target people and churches.
- Legacy notes are not lost.
- Future mailout QR/coupon tracking can attach to recipient rows.

## Phase 4: Scoring, Visibility, And Cleanup

Phase 4 builds the scoring layer and removes legacy fields after the app has been migrated.

Tasks:

| Area | Work |
| --- | --- |
| Score rules | Add configurable weights, categories, decay strategies, and floors |
| Score calculation | Calculate person scores from activities, profile facts, events, and calculations |
| Score snapshots | Cache current score totals and category breakdowns if query performance requires it |
| Church score | Derive from explicit church activities, attendance, affiliations, pastor score, and member scores |
| Search visibility | Hide minor/hidden people from default global search and People index |
| Legacy cleanup | Drop old `people` profile/status columns after all screens/imports use new tables |

Validation checkpoints:

- Score can be recalculated from raw facts.
- Score breakdowns explain the final number.
- Child records do not appear in default search.
- Legacy columns are unused before removal.

## Suggested Implementation Order

1. Add migrations and models for profile tables.
2. Add migrations and models for households, household members, person relationships, and church affiliations.
3. Add migrations and models for external references.
4. Backfill existing people/church data into profile and external reference tables.
5. Add migrations and models for activities, activity targets, notes, events, and event attendance.
6. Update `Person`, `Church`, and related controllers to use new relationships while preserving current UI.
7. Update import paths to populate new models.
8. Add timeline and first-class notes UI.
9. Add search visibility behavior.
10. Add score rules/calculation/snapshots.
11. Remove legacy fields only after verification.

## Testing Plan

| Test Area | Required Coverage |
| --- | --- |
| Profile backfill | Existing people produce correct profile rows and roles |
| Person create/edit | New profile data is saved to profile tables |
| Person show/index | Existing displays and filters still work |
| Recruiting Central | Prospect filters and pipeline counts match expected data |
| Pipedrive import | Upserts people, churches, profiles, roles, spouse links, and external references |
| Interest-card import | Creates/updates prospects and their profile data |
| Household linking | Spouse links and household memberships are created predictably |
| Person relationships | Family/ministry links are queryable in both directions |
| Church affiliations | Current pastors and ministry roles can be represented by linked people |
| Notes | Notes preserve body, author, timestamps, and timeline order |
| Activities | Activities can target people, churches, households, and events |
| Event attendance | Attendance can be linked to person and/or church |
| Search visibility | Hidden children do not appear in default search/index |
| Score inputs | Activities/profile facts can be queried by category/date for scoring |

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

## Open Decisions Before Implementation

Resolve these before starting Phase 1 migrations:

- Whether spouse relationships should be stored as one row or mirrored rows.
- Whether household church/address should replace person-level fields immediately or only after a transition period.
- Whether `majors_of_interest` should remain JSON initially or be normalized immediately.
- Whether to add an audit package now or build a small internal changelog table.
- Whether campaign/mailout models are needed in Phase 3 or can wait until the first mailout feature.
- Whether `people.visibility` should be a string enum, separate booleans, or both.
