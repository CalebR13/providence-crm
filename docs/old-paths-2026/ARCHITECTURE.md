# ADR: Old Paths Application Ownership And Integration

Status: Accepted

Decision date: 2026-10-01

Consolidated: 2026-10-02

## Context

Old Paths needs a durable relationship system, an annual event operations system,
and a volunteer staffing system. Earlier plans assigned public registration and
event operations to Laravel Events, the marketing page to ProcessWire, flexible
planning to Coda, and lodging fulfillment to PBC Maverick. Those plans predate the
dedicated Old Paths application and no longer describe the target architecture.

## Decisions

### Ownership

| Domain | Canonical owner | Other systems may retain |
| --- | --- | --- |
| Durable people, churches, families, and reusable guest profiles | Bridge | Stable Bridge IDs and historical display snapshots |
| Campaigns, calling history, and confirmed speaker pipeline | Bridge | Deep links and annual speaker projections |
| Event series and integrated occurrence identity/dates/location | Bridge | Reviewed local occurrence link and operational snapshot |
| Annual participants, roles, public content, RSVP parties and rosters, basic party/service attendance, hosting, travel, lodging, attendee program, and planning completion | Old Paths | Narrow Bridge registration projections and staffing links |
| Volunteer applications, staffing slots, assignments, responses, and workforce agenda | Volunteers | Manually curated stable references and optional coarse coverage |

Bridge is not an event-operations application. Old Paths is not a durable CRM.
Volunteers is not the attendee schedule or registration owner.

### Retired Owners

- Laravel Events is not the Old Paths registration or operations owner.
- ProcessWire is not the target landing-page or RSVP owner.
- Coda is not an active source, import source, planning tool, or synchronization
  peer.
- PBC Maverick integration is deferred. If introduced later, Old Paths still owns
  guest lodging intent and the guest-facing workflow.
- Existing retired code or production data requires separately reviewed cleanup;
  this ADR does not authorize deletion.

## Identity

- Bridge `Person.public_uuid` and `Church.public_uuid` are canonical durable IDs.
- Old Paths annual participants are event-scoped operational records with multiple
  independent roles such as speaker, musician, staff, host, or organizer.
- A linked annual participant stores the Bridge person UUID and a revisioned display
  snapshot. It does not become a second durable CRM identity.
- Registration members are party-membership records. They may optionally link to an
  annual participant and, through it, a Bridge person.
- Names, email addresses, phone numbers, dates, and slugs may identify review
  candidates but are never cross-system keys.
- Ordinary attendees remain local unless staff explicitly approves a Bridge identity
  review. Household relationships do not create annual participation.

## Integrated Occurrences

An integrated occurrence is a Bridge `EventYear` exposed by a stable integration ID
with its event-series label, dates, timezone, location, and revision.

- Staff explicitly select an integrated occurrence for an Old Paths event.
- Old Paths stores the Bridge occurrence ID; Bridge does not need a separate mutable
  mapping aggregate containing the Old Paths ID.
- One Old Paths event links to at most one integrated occurrence, and one integrated
  occurrence is not silently reused or remapped.
- Names, years, and dates can help staff review but cannot create a link.
- Bridge remains canonical for occurrence dates and location. Old Paths stores the
  revision used operationally and proposes corrections rather than overwriting
  Bridge.
- Volunteers may independently store the same Bridge occurrence ID where useful;
  the Old Paths/Volunteers boundary does not require it for stable manual links.

## Speaker Feed And Publication

- Bridge exposes a scoped, pull-based v1 feed containing complete projections for
  confirmed annual speaker assignments in one integrated occurrence.
- V1 does not export prospect, invitation, delivery, or response-pending states.
- A projection is either `confirmed` or explicitly `withdrawn`. Bridge retains its
  richer internal workflow without making every internal state contractual.
- Old Paths imports by stable assignment and person IDs, records the source revision,
  and keeps its annual snapshot. Import is idempotent and never matches by name.
- Old Paths controls annual roles, hosting, schedule, publication order, event-only
  text, and the public landing page.
- A withdrawn projection becomes ineligible for publication. Old Paths unpublishes
  it while retaining private annual and operational history.
- Pulling and importing the feed does not require a Bridge outbox, webhook, message
  receipt, or speaker-delivery reconciliation protocol. Import runs record the feed
  revision/cursor and per-assignment result needed for safe reruns.

## Registration And Participation

- A registration party has scalar contact snapshots, demographic count buckets,
  zero or more `registration_members`, and annual status. Partial or unnamed rosters
  are valid, so aggregate counts do not depend on every attendee having a member row.
  Contact fields do not identify a person or imply attendance; when named attendees
  are recorded, `registration_members` is their canonical roster.
- Party membership does not follow from a Bridge household.
- Registration, confirmed speaking, volunteer assignment, and locally recorded
  attendance are independent facts.
- Old Paths sends Bridge a complete current registration projection, not relation
  deltas. The projection includes aggregate counts and the complete set of
  staff-approved linked registration members.
- Unlinked names, children, contact details, and private operational notes are not
  sent. Program selections are not part of registration v1.
- Cancelling a party produces a complete cancelled projection and retains history.

- Old Paths may record basic party/service attendance for local operations. Bridge
  attendance and group-observation delivery are deferred and are not part of the
  active registration exchange.

## Profile Corrections And Snapshots

- Bridge owns reusable biography, identity, family, contact, and preference data.
- A speaker feed item is a revisioned snapshot, not a live shared record.
- Old Paths may store event-specific instructions and approved annual overrides.
- A proposed reusable correction is an asynchronous one-field proposal containing
  the observed Bridge profile revision, source, opaque actor reference, and sanitized
  reason. It requires an explicitly exposed occurrence and a confirmed speaker link
  for that person and exact occurrence; identity is never inferred or redirected.
- Bridge accepts, rejects, or supersedes the immutable proposal after field-level
  review. Acceptance rechecks the observed revision and normalized prior value,
  applies through existing mutation authorization, and increments Bridge's reusable
  profile revision. Intake never applies a change, and Old Paths never overwrites a
  Bridge profile through whole-record synchronization.
- Old Paths polls the minimized proposal outcome after delivery or on demand. Profile
  corrections have no webhook.
- Historical Old Paths snapshots remain unchanged unless staff explicitly refreshes
  the annual projection before publication.

## Lodging And Travel

- Old Paths owns guest lodging intent, assignments, travel, and guest-care state.
- Lodging and travel identify the applicable party-member subset. They do not
  automatically apply to the scalar party contact or every attendee.
- Members of one registration party may have different lodging participation or
  travel itineraries.
- Sensitive lodging and travel details are not replicated to Bridge or Volunteers.

## Volunteers Boundary

- Volunteers owns staffing work; Old Paths owns attendee program and planning work.
- Staff manually curate stable cross-links and authenticated management URLs between
  selected records. Neither application sends link mutations to the other.
- A Volunteers agenda item may have no Old Paths counterpart, and an Old Paths
  program item or responsibility may have no staffing counterpart.
- A later Volunteers endpoint may expose privacy-safe, read-only coarse coverage for
  an explicitly linked reference. Old Paths may poll it and display its observation
  time and unavailable state.
- Staffing state never completes, reopens, or cancels an Old Paths planning record.
- Applications, volunteer identities, contact details, notes, responses, and signed
  applicant URLs are not copied to Old Paths.

## Messaging And Access

- Bridge sends campaign and speaker invitation communications.
- Old Paths sends RSVP, secure guest access, hosting, schedule, and event updates.
- Volunteers sends application, assignment, shift, and staffing communications.
- A registration or profile update does not grant general marketing consent.
- Secure guest links are purpose-limited, revocable, and expose only needed event
  data.
- Staff permissions remain capability-scoped. Integration credentials are narrow
  application identities, not interactive staff sessions.

## Integration Rules

Rules common to every capability:

- The owning system assigns opaque stable IDs and exchanges only needed fields.
- No application shares another application's database.
- Local operational saves do not depend synchronously on another application.
- Names and mutable labels never reconcile identities or occurrences.
- Contracts exchange owned facts and projections, not whole-record mirrors.

Additional rules for asynchronous mutations only:

- The producer writes an outbox record in the same transaction as the owned change.
- Each message carries a stable message ID, aggregate ID, monotonic aggregate
  revision, occurred-at timestamp, and schema version.
- Identical replay succeeds; a reused message ID with a different body conflicts;
  an older revision cannot replace a newer projection.
- Consumers persist receipt state and expose enough status for authorized replay and
  reconciliation.
- Corrections and cancellations are explicit higher-revision messages, not
  disappearance from a list.

Pull-based speaker imports use complete projections, feed revisions/cursors, and
import-run evidence instead. Manual links and optional read-only coverage do not
require outboxes, message IDs, receipt ledgers, or bidirectional reconciliation.

## Merge, Deletion, And Archive

- Bridge person merges retain duplicate and survivor UUIDs. Old Paths updates the
  current link while retaining original IDs and snapshots on historical facts.
- A collision between annual participants opens review; it never silently collapses
  parties, roles, schedules, lodging, or local attendance records.
- Legal/policy deletion is distinct from merge and exposes only the tombstone data
  required by an approved capability.
- Closing an event makes normal operational editing read-only. Authorized corrections
  append actor, reason, time, and replacement references.
- Guest links become read-only or are revoked at closeout according to purpose.

## Deferred Capabilities

- Bridge attendance or group-observation delivery and engagement scoring from that
  evidence.
- Public individual check-in or named-person attendance inference.
- Meal attendance or meal headcounts.
- Broad CRM replication.
- Automated attendee program-selection delivery to Bridge.
- Automated Old Paths/Volunteers link synchronization.
- PBC Maverick room inventory or placement integration.
- Automated deletion of retired Coda or Laravel Events data or code.
