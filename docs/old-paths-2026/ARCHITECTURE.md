# ADR: Old Paths Application Ownership And Integration

Status: Accepted

Decision date: 2026-10-01

Roadmap: [Old Paths issue 1](https://github.com/nbbc/oldpaths.nwbbc.com/issues/1)

Architecture issue: [Bridge issue 1](https://github.com/rastographics/bridge.nwbbc.com/issues/1)

## Context

Old Paths needs a durable relationship system, an annual event operations system,
and a volunteer staffing system. Earlier plans assigned public registration and
event operations to Laravel Events, the marketing page to ProcessWire, flexible
planning to Coda, and college lodging fulfillment to PBC Maverick. Those plans
predate the dedicated Old Paths application and no longer describe the target
architecture.

This decision replaces those operational-owner assumptions. Historical documents
and contracts remain available as evidence of previous work, but they are not an
implementation target.

## Established Requirements

These requirements came from the October 2026 review and are not optional design
recommendations:

- Bridge is canonical for guest speakers, family relationships, reusable
  preferences, and cross-ministry relationship history.
- Bridge manages campaigns and the speaker prospect, invitation, and confirmation
  pipeline. Campaign membership is not registration.
- Old Paths owns its public landing page, public RSVP, annual event operations,
  guest hosting, travel, lodging, attendee program, and guest experience.
- Guests can receive secure email or SMS links without creating staff accounts.
- Ordinary attendees do not automatically become Bridge contacts.
- A registration organizer need not attend, and household membership does not
  imply event participation.
- An observation that someone in a group was seen is not named-person attendance.
- Volunteers owns volunteer applications, staffing assignments, and responses.
- Historical facts and annual snapshots must remain understandable after current
  Bridge data changes.

## Decisions

### System Ownership

| Domain | Canonical owner | Other systems may retain |
| --- | --- | --- |
| Durable people and churches | Bridge | Stable Bridge IDs and historical display snapshots |
| Family and household relationships | Bridge | The operationally necessary subset delivered for one event |
| Reusable guest profile and preferences | Bridge | Revisioned annual snapshot and approved event-only overrides |
| Outreach campaigns and calling history | Bridge | Deep links and resulting registration references |
| Speaker prospects and invitations | Bridge | Revisioned annual assignment projection after handoff |
| Event series and annual occurrence identity | Bridge | Explicit mapping to one Bridge `EventYear` |
| Annual occurrence dates and location | Bridge | Operational snapshot; proposed corrections return to Bridge |
| Annual participants and additive roles | Old Paths | Bridge engagement facts after delivery |
| Public landing page and published event content | Old Paths | Bridge supplies approved reusable speaker data |
| Public RSVP and registration parties | Old Paths | Narrow registration facts and optional Bridge identity links |
| Guest hosting, travel, and lodging | Old Paths | Only explicitly approved coarse facts |
| Attendee and guest program | Old Paths | Stable references needed for staffing |
| Group-seen observations | Old Paths | Honest participation evidence in Bridge |
| Volunteer applications and volunteers | Volunteers | Links and coarse coverage summaries |
| Staffing slots, assignments, and responses | Volunteers | Stable staffing references and coverage summaries |
| Workforce-facing operational agenda | Volunteers | References to related Old Paths program items when applicable |
| Planning responsibilities and completion | Old Paths | Staffing state is supporting evidence, not completion |

PBC Maverick integration is deferred. If it is introduced later, Old Paths remains
the owner of guest lodging intent and the guest-facing lodging workflow. A future
Maverick contract may expose room inventory or placement without transferring
ownership of the registration or guest-care record.

### Retired Operational Owners

- Laravel Events is not the Old Paths registration or event-operations owner.
- ProcessWire is not the Old Paths landing-page or RSVP owner.
- Coda is not an active source, import source, planning tool, or synchronization
  peer for the target system.
- Existing Coda and Laravel Events integration code is retired but will be removed
  in separately reviewed cleanup work. This ADR does not authorize code deletion
  or production data removal.
- Historical source records may remain read-only according to normal retention
  policy. Their presence does not make them canonical.

## Domain Model

```text
Bridge Event (series)
  |
  +-- Bridge EventYear (annual occurrence; dates and location owner)
        |
        +-- EventSpeaker (annual speaker pipeline)
        |     |
        |     +-- Bridge Person -- GuestSpeakerProfile
        |
        +-- Campaign -- CampaignMember -- Bridge Person
        |
        +== explicit mapping == Old Paths Event
                                  |
                                  +-- AnnualParticipant -- zero or one Bridge Person
                                  |     +-- many additive AnnualRoles
                                  |
                                  +-- RegistrationParty
                                  |     +-- organizer (may not attend)
                                  |     +-- PartyMember -- optional AnnualParticipant
                                  |     +-- lodging/travel member subsets
                                  |
                                  +-- ProgramItem
                                  +-- GroupObservation
                                  +-- PlanningResponsibility
                                  |
                                  +== stable references == Volunteers Event
                                                               |
                                                               +-- Volunteer
                                                               +-- StaffingSlot
                                                               +-- Assignment
                                                               +-- WorkforceAgendaItem
```

The diagram describes domain concepts, not required table names. Additive schema
changes and migration details belong to the dependent implementation issues.

### Identity

- Bridge `Person.public_uuid` and `Church.public_uuid` are canonical durable IDs.
- Old Paths annual participants remain event-scoped operational records. A
  participant may hold multiple independent roles such as speaker, musician,
  staff, host, or organizer.
- A linked annual participant stores the Bridge person UUID and a revisioned
  display snapshot. It does not become a second durable CRM identity.
- An unlinked recurring staff or attendee may retain an opaque Old Paths continuity
  key. That key must not accumulate cross-ministry relationship history or be used
  to auto-merge a Bridge person.
- Registration members are party membership records. They may optionally link to
  an annual participant and, through it, a Bridge person.
- Names, email addresses, phone numbers, dates, and slugs may identify review
  candidates but are never cross-system primary keys.

### Event Mapping

- One Old Paths event maps to exactly one Bridge `EventYear`.
- The mapping uses stable IDs from both systems and requires an explicit reviewed
  action. Matching by year, name, or date alone is prohibited.
- Bridge remains canonical for annual occurrence dates and location.
- Old Paths stores the values and source revision used for operations. A local
  date or location correction is proposed to Bridge rather than silently becoming
  canonical.
- A mapped occurrence cannot be silently remapped. Changing it requires an
  authorized correction with a reason and audit record.
- Volunteers stores an explicit reference to the same occurrence and the related
  Old Paths event. Its local event slug is not the integration identity.

## Speaker Lifecycle

Campaign stages and speaker-assignment states answer different questions.
Campaign membership records outreach; it does not register or confirm attendance.

| State | Meaning | Delivered to Old Paths by default |
| --- | --- | --- |
| `potential` | A candidate under consideration | No |
| `invite_approved` | Staff approved invitation intent | No |
| `invitation_sent` | An invitation was sent through an approved channel | Optional explicit early handoff |
| `response_pending` | Delivery occurred and a response is outstanding | Optional explicit early handoff |
| `accepted` | The guest accepted, subject to staff confirmation | Yes |
| `confirmed` | Staff confirmed the annual assignment | Yes |
| `declined` | The guest declined before confirmation | Retraction if previously handed off |
| `withdrawn` | Bridge withdrew the assignment | Retraction |
| `cancelled` | A previously confirmed assignment will not occur | Retraction with retained history |

Intent, delivery, response, and confirmation are separate facts. State changes are
append-only events with a current projection, actor, timestamp, source revision,
and optional reason. Removing a candidate or speaker from a screen must not erase
the history.

Old Paths may prepare hosting or scheduling after `accepted`, or earlier only when
Bridge sends an explicit early-handoff flag. Public publication still requires an
Old Paths publication decision.

## Contact Creation And Linking

| Person represented in Old Paths | Bridge policy |
| --- | --- |
| Speaker or invited guest owned by Bridge | Existing Bridge identity is required before normal handoff |
| Registering delegate or organizer | Match or create only after explicit staff review |
| Staff or musician | Optional reviewed link when cross-ministry continuity is useful |
| Ordinary named attendee | Remains local unless explicitly promoted after review |
| Unnamed party member | Never creates a Bridge person |
| Spouse, child, or household member | Household relationship alone does not create event participation or authorize promotion |

No process may match or merge solely by name. Shared phone numbers, household
email addresses, same-name people, and annual copies must enter review when the
stable Bridge ID is not already known.

## Registration And Participation Semantics

- A registration party has one organizer/contact, zero or more attending members,
  and annual status. The organizer may be absent.
- Party membership does not follow automatically from a Bridge household.
- A named party member may be local-only or linked to one annual participant.
- Registration, planned service selection, speaker confirmation, volunteer
  assignment, and observed presence are independent facts.
- Cancelling a party does not delete its members, observations, hosting history,
  or prior facts.
- Bridge may receive registration facts for linked people and aggregate party
  context. It must not create people for every named member.

### Group-Seen Evidence

An Old Paths observation means that at least one person associated with a party
was seen at a specified program item. It does not prove which person was present.

Bridge stores this as party-level participation evidence with the source party,
program item, observation time, event year, source revision, and correction state.
Linked Bridge person IDs may be included as party context but must not be converted
to individual `attended` assertions. Future scoring may use the evidence only under
an explicitly approved policy.

## Profile Corrections And Snapshots

- Bridge owns reusable biography, identity, family, contact, and preference data.
- A Bridge-to-Old-Paths handoff contains a revisioned snapshot, not a live shared
  record.
- Old Paths may store event-specific instructions and approved annual overrides.
- A proposed reusable correction is sent to Bridge as a field-level proposal with
  the observed Bridge revision, source, actor, and reason.
- Bridge accepts, rejects, or supersedes the proposal. Old Paths never overwrites a
  Bridge profile through whole-record synchronization.
- Historical Old Paths snapshots remain unchanged when the current Bridge profile
  changes, except through an explicit annual refresh before publication.

## Publication

- Old Paths controls annual publication, speaker order, event-specific display
  text, and the public landing page.
- Bridge supplies reusable profile data and whether a handoff remains active. It
  does not directly publish into the Old Paths website.
- Publishing records the Bridge profile revision and annual snapshot used.
- Event-specific overrides do not update Bridge unless separately submitted and
  approved as reusable profile corrections.
- A Bridge withdrawal or cancellation immediately makes the Old Paths projection
  ineligible for publication. Old Paths retains the historical snapshot privately
  and removes it from public responses.
- Old Paths remains able to serve its last approved published snapshot during a
  temporary Bridge outage.

## Lodging And Travel

- Old Paths owns guest lodging intent, assignments, travel, and guest-care state.
- Lodging and travel identify the applicable party-member subset. They do not
  automatically apply to the organizer or every attendee.
- Members of one registration party may have different lodging participation or
  travel itineraries when operations require it.
- Sensitive lodging and travel details are not replicated to Bridge or Volunteers.
- A future inventory provider receives only the minimum data required by a
  separately approved contract.

## Volunteers Boundary

- Old Paths owns attendee-facing and guest-facing program items.
- Volunteers owns staffing slots, assignments, responses, volunteer applications,
  and its workforce-facing operational agenda.
- A Volunteers agenda item may reference an Old Paths program item but can also
  represent setup, teardown, security, or other staffing work with no attendee
  program equivalent.
- Old Paths may show coarse staffing minimum, accepted, pending, declined, standby,
  and open-position counts plus management links and an observation time.
- A staffed slot does not complete an Old Paths planning responsibility, and a
  completed planning responsibility does not imply adequate staffing.
- Personal application details and signed applicant URLs are not copied to Old
  Paths.

## Messaging And Access

### Message Purpose

- Bridge sends campaign and speaker prospect/invitation communications.
- Old Paths sends RSVP, secure guest access, hosting, schedule, and event-update
  communications.
- Volunteers sends application, assignment, shift, and staffing communications.
- A registration or profile update does not grant general marketing consent.
- Bridge channel restrictions, suppression, and known contact corrections are
  included where operationally necessary. Receiving systems enforce the supplied
  restriction and do not broaden its purpose.
- Secure guest links are purpose-limited, revocable, expire according to policy,
  and expose only the event data needed by the recipient.

### Staff Access

Authorized staff access is global across Old Paths event years; annual membership
is not required. Capabilities remain role-scoped. Registration, hosting,
publication, reusable-profile correction, archived correction, and administration
are separate permissions. Global access does not grant every staff member every
capability.

Integration credentials are application identities, not staff identities. They
use narrow scopes, revocation, rotation, request audit, and no interactive user
session.

## Integration Rules

All contracts follow these rules:

- The owning system assigns opaque stable IDs.
- Mutating messages carry a provider message ID, aggregate ID, monotonic aggregate
  revision, occurred-at timestamp, and schema version.
- Business deduplication uses the provider message ID and is independent of the
  current credential, so credential rotation cannot duplicate facts.
- Reusing a message ID with a different body is a conflict.
- Older aggregate revisions never replace newer projections.
- Corrections, cancellations, withdrawals, and retractions are explicit messages;
  disappearance from a list is not deletion.
- Consumers persist enough receipt state to acknowledge duplicates and replay
  safely.
- Local operational saves do not depend synchronously on another application.
- Each integration exposes reconciliation status and an authorized replay path.
- Contracts exchange field-owned facts and projections, not whole-record mirrors.
- No application shares another application's database.

## Merge And Deletion Behavior

- Bridge person merges retain the duplicate and survivor UUIDs and expose the
  resolution to authorized consumers.
- Old Paths changes its current link to the survivor while retaining the historical
  UUID and display snapshot on prior facts.
- If two annual participants resolve to one survivor, Old Paths opens a review; it
  does not silently collapse parties, roles, schedules, lodging, or observations.
- A legal or policy deletion is distinct from a merge. Consumers receive a
  tombstone containing only the stable ID, effective time, and required handling.
- Speaker assignments, registrations, and observations use withdrawal or
  retraction rather than hard deletion after exchange.
- Profile conflict resolution is reviewed. A merge must not silently discard two
  different nonblank reusable preference values.

## Archive And Correction Policy

- Closing an event makes normal operational editing read-only.
- An authorized administrator may append a reasoned correction or retraction
  without reopening ordinary editing.
- Corrections retain the original fact, actor, reason, time, and replacement or
  retraction reference.
- Corrected integration facts receive a new message ID and aggregate revision.
- Guest links become read-only or are revoked at closeout according to their
  purpose. They do not provide a path around archive controls.

## Failure Recovery

- Producers write outbound work durably in the same transaction as the owned
  business change when delivery is required.
- Delivery retries use bounded backoff and preserve the same provider message ID.
- Authentication and validation failures become staff-visible terminal failures;
  transient failures remain retryable.
- Consumers return duplicate success for an identical replay, conflict for a body
  mismatch, stale-revision status for an older aggregate revision, and a resolvable
  error for unknown event or identity mappings.
- Reconciliation compares provider and consumer receipts by stable ID and revision,
  never by mutable names or totals alone.
- An outage in Bridge or Volunteers does not prevent Old Paths from accepting a
  valid local RSVP or recording an observation.

## Worked Examples

### Returning Speaker

Bridge links a confirmed `EventSpeaker` to an existing person and reusable profile,
then hands the assignment and profile revision to the mapped Old Paths event. Old
Paths creates an annual participant with speaker roles, prepares hosting and an
annual publication snapshot, and later publishes it. A corrected snack preference
is proposed to Bridge; a private event-only arrival instruction remains solely in
Old Paths.

### Delegate Party

A pastor submits an RSVP for a spouse and two children. Old Paths stores one
organizer and four attending members if the pastor is attending. Staff may review
and link the pastor to Bridge; the other members remain local. Their household
relationship in Bridge, if any, does not create attendance records.

### Non-Attending Organizer

A church secretary submits an RSVP for three delegates but is not attending. Old
Paths retains the secretary as organizer/contact and the three delegates as party
members. No participation fact is created for the secretary. A reviewed Bridge
link may be added for contact continuity without changing that result.

### Group Observation

An usher records that someone from a five-person party was seen at Tuesday evening
service. Old Paths records one party/program observation. Bridge receives one group
evidence fact. It does not mark five people, or any named person, attended.

### Staff And Volunteer

A globally authorized Old Paths staff member has a staff annual role and a planning
responsibility. The same human may separately apply in Volunteers and receive a
staffing assignment. Stable links allow Old Paths to show coverage, but neither
record is created or completed automatically from the other.

## Deferred Capabilities

This ADR does not approve or design:

- An engagement scoring engine.
- Public individual check-in or named-person attendance inference.
- Meal attendance or meal headcounts.
- Broad CRM replication into Old Paths or Volunteers.
- A shared database or general-purpose event bus.
- PBC Maverick inventory or room-placement integration.
- Automated deletion of retired Coda or Laravel Events data or code.

## Consequences

- Bridge remains the durable relationship owner without becoming an operational
  event application.
- Old Paths can operate during integration outages while preserving annual facts.
- Volunteers remains focused on workforce operations and does not become the
  attendee schedule owner.
- Existing Events, ProcessWire, Coda, and Maverick integration work requires a
  reviewed retirement plan rather than incremental activation.
- Additive identity, role, mapping, history, outbox, and observation work is still
  required in dependent issues before the contracts can be activated.
