# Bridge To Old Paths Contract

Status: Architecture approved; implementation pending

Contract version: Proposed v1

Provider: Bridge

Consumer: Old Paths

Canonical architecture: [Old Paths application ownership](../ARCHITECTURE.md)

## Purpose

This contract maps an Old Paths occurrence to a Bridge `EventYear` and delivers
annual guest-speaker assignments with revisioned reusable-profile snapshots. It
does not replicate the Bridge CRM or give Bridge control of Old Paths publication,
hosting, schedules, registration, or lodging.

## Owned Facts

Bridge owns:

- Event series and `EventYear` identity.
- Annual occurrence dates and location.
- Durable person and church IDs.
- Reusable guest profile and approved family relationships.
- Speaker prospect and invitation lifecycle.
- Profile and assignment revisions, merges, withdrawals, and tombstones.

Old Paths owns the resulting annual operational participant, annual roles,
event-only overrides, public publication decision, schedule, hosting, travel, and
lodging.

## Authorization

Bridge issues a revocable application credential with only the required scopes:

| Scope | Allows |
| --- | --- |
| `old-paths:event-years:read` | Read mapped occurrence identity, dates, location, and revision |
| `old-paths:speakers:read` | Read speaker handoffs and reusable-profile snapshots |
| `old-paths:speakers:acknowledge` | Acknowledge receipt or report a resolvable mapping failure |
| `old-paths:identity-resolution:read` | Resolve authorized person merge redirects and tombstones |
| `old-paths:identity-reviews:read` | Read outcomes for identity candidates submitted by Old Paths |
| `old-paths:profile-correction-outcomes:read` | Read review outcomes for reusable-profile proposals |

Credentials do not grant interactive Bridge access. Requests and responses are
audited by credential, scope, request ID, event year, and resource ID. Secrets and
guest profile contents are not written to request logs.

## Identifiers And Revisions

- `event_year_id`: stable Bridge occurrence ID exposed to integrations.
- `old_paths_event_id`: stable Old Paths occurrence ID stored in an explicit
  reviewed mapping.
- `assignment_id`: stable Bridge annual speaker-assignment ID.
- `person_id`: Bridge `Person.public_uuid`.
- `profile_revision`: monotonic revision of reusable fields represented in the
  snapshot.
- `assignment_revision`: monotonic revision of the annual assignment projection.
- `aggregate_revision`: monotonic delivery revision incremented when any represented
  assignment, profile, publication-eligibility, or contact-restriction value changes.
- `message_id`: provider-owned UUID for one delivery fact.

Dates, names, slugs, and calendar years are descriptive and cannot create or
change a mapping.

## Event Mapping

Mapping is a reviewed administrative operation, not automatic matching.

```json
{
  "schema": "bridge-old-paths.event-mapping.v1",
  "message_id": "55b9a72f-0f08-41be-b6e4-f636ae5ac307",
  "aggregate_id": "01K6...MAPPING",
  "aggregate_revision": 4,
  "occurred_at": "2026-10-15T14:30:00Z",
  "event_year_id": "01K6...BRIDGE",
  "old_paths_event_id": "01K6...OLDPATHS",
  "event_series": {
    "id": "01K6...SERIES",
    "name": "National Old Paths Conference"
  },
  "occurrence": {
    "name": "National Old Paths Conference 2027",
    "starts_on": "2027-09-20",
    "ends_on": "2027-09-23",
    "timezone": "America/Chicago",
    "location": "Northwest Bible Baptist Church"
  },
  "occurrence_revision": 4,
  "reviewed_at": "2026-10-15T14:30:00Z"
}
```

One Old Paths event maps to one Bridge event year. Remapping requires an authorized
correction with a reason. Bridge date or location changes increment the occurrence
revision and produce a new delivery; Old Paths retains the previous snapshot in
history and updates its current operational projection.

## Speaker Handoff

Bridge delivers an assignment by durable message, not by requiring Old Paths to
poll mutable whole records. A reconciliation endpoint may expose current
projections by event year and revision.

```json
{
  "schema": "bridge-old-paths.speaker-handoff.v1",
  "message_id": "7ae7358c-7f86-4382-a31b-458f94edec51",
  "aggregate_id": "01K6...ASSIGNMENT-DELIVERY",
  "aggregate_revision": 10,
  "occurred_at": "2026-10-15T15:02:11Z",
  "event_year_id": "01K6...BRIDGE",
  "old_paths_event_id": "01K6...OLDPATHS",
  "assignment": {
    "id": "01K6...ASSIGNMENT",
    "revision": 7,
    "status": "accepted",
    "early_handoff": false,
    "person_id": "96c28e72-e537-4d6d-bae6-b35f91fdb27e",
    "roles": ["speaker"],
    "publication_eligible": true
  },
  "profile": {
    "revision": 12,
    "first_name": "Alex",
    "last_name": "Example",
    "title": "Pastor",
    "organization": "Example Baptist Church",
    "biography": "Approved reusable biography.",
    "headshot": {
      "asset_id": "01K6...ASSET",
      "url": "https://bridge.example/integrations/assets/01K6...ASSET",
      "expires_at": "2026-10-15T15:17:11Z"
    },
    "email": "alex@example.test",
    "phone": "+13125550100",
    "preferences": {
      "shirt_size": "L",
      "snack_notes": "No peanuts"
    }
  },
  "contact_restrictions": {
    "email_operational": true,
    "sms_operational": false
  }
}
```

The example is synthetic. Production URLs and credentials are never fixtures.

The handoff aggregate is the complete represented projection for one annual
assignment. Bridge increments `aggregate_revision` when any included assignment,
profile, publication-eligibility, asset, or contact-restriction value changes,
even if the underlying assignment state itself did not change. The source-specific
`assignment.revision` and `profile.revision` remain available for audit and profile
correction preconditions.

### Eligible States

- `accepted` and `confirmed` are handed off by default.
- `invitation_sent` and `response_pending` require `early_handoff: true` from an
  authorized Bridge workflow.
- `potential` and `invite_approved` are not delivered.
- `declined`, `withdrawn`, and `cancelled` are delivered as retractions when an
  earlier revision was handed off.

Old Paths may create or update one annual participant projection per assignment.
It must not turn the snapshot into a new durable CRM identity.

## Retraction

```json
{
  "schema": "bridge-old-paths.speaker-retraction.v1",
  "message_id": "bd570caa-1b62-4ff7-ab64-a2e03580afde",
  "aggregate_id": "01K6...ASSIGNMENT-DELIVERY",
  "aggregate_revision": 11,
  "occurred_at": "2027-03-04T18:10:00Z",
  "event_year_id": "01K6...BRIDGE",
  "old_paths_event_id": "01K6...OLDPATHS",
  "assignment_id": "01K6...ASSIGNMENT",
  "assignment_revision": 9,
  "status": "withdrawn",
  "reason_code": "bridge_withdrawal",
  "publication_eligible": false
}
```

Old Paths immediately removes a retracted assignment from public output, revokes
new publication, and flags affected hosting or schedule work. It preserves the
private annual record and does not cascade-delete schedules, travel, lodging,
messages, or audit history.

## Profile Snapshot Rules

- The payload includes only fields needed for annual operations.
- Private household relationships are excluded unless explicitly approved and
  operationally required for the assignment.
- Old Paths records the represented `profile_revision` when it saves or publishes
  a snapshot.
- A later profile revision does not rewrite historical published snapshots
  automatically. Staff review the annual refresh before republishing.
- Event-only overrides remain in Old Paths and are not sent back as reusable facts
  unless staff submits a correction proposal under the reverse contract.
- Asset URLs are short-lived delivery URLs. Old Paths stores its approved event
  asset according to retention policy rather than hotlinking a private Bridge path.

## Merge And Tombstone Resolution

An authorized resolution request for a person UUID returns one of:

- `active`: the UUID remains canonical.
- `merged`: a survivor UUID and merge effective time.
- `deleted`: a tombstone and required local handling.
- `unknown`: no authorized identity is available.

Old Paths updates current links after a merge but retains the original person UUID
and display snapshot on historical facts. If two participants in the same annual
event resolve to one survivor, Old Paths creates a review conflict and does not
silently combine them.

## Identity Review Outcomes

Old Paths submits eligible identity candidates under the reverse contract. Bridge
staff reviews each candidate and records `matched`, `created`, `rejected`, or
`more_information_required`. Old Paths reads the outcome by candidate ID. A
successful outcome includes the canonical person UUID and its current identity
revision; it does not include unrelated CRM data. Replaying or polling a pending
candidate never creates a second person.

## Profile Correction Outcomes

Old Paths reads a submitted proposal by its stable proposal ID. Bridge returns
`pending`, `accepted`, `rejected`, or `superseded`, the reviewed field names, the
decision time, and the resulting `profile_revision` when one exists. It does not
return unrelated profile fields. Old Paths stores the outcome with the annual
proposal and refreshes its reusable-profile snapshot only through a normal
revisioned speaker handoff; accepting a proposal does not silently rewrite an
already approved annual publication snapshot.

Outcome polling is read-only and idempotent. Bridge may later add an outcome
notification using the same proposal ID and revision semantics, but Old Paths
must support polling so notification delivery is not required for correctness.

## Delivery, Idempotency, And Ordering

- Bridge records the outbound message durably with the owned change.
- `message_id` is globally stable across retries and credential rotation.
- Old Paths stores the message ID, body digest, aggregate ID, and highest applied
  aggregate revision.
- Identical replay returns success without a duplicate change.
- Reusing a message ID with a different body returns `409 message_conflict`.
- An older delivery or event-mapping aggregate revision returns
  `409 stale_revision` and leaves
  the current projection unchanged.
- A revision gap may be accepted when the message is a complete projection, but it
  is recorded for reconciliation.
- Transient failures are retried. Validation, authorization, and unknown-mapping
  failures become visible to staff.

## Responses

| Result | HTTP | Code |
| --- | --- | --- |
| Applied | `200` or `201` | `applied` |
| Identical replay | `200` | `duplicate` |
| Unknown event mapping | `409` | `event_mapping_required` |
| Older aggregate revision | `409` | `stale_revision` |
| Same message ID, different body | `409` | `message_conflict` |
| Invalid payload or transition | `422` | `validation_failed` |
| Missing scope | `403` | `insufficient_scope` |
| Temporary failure | `503` | `temporarily_unavailable` |

Every response includes a request ID. Error details identify fields and stable IDs
but do not expose unrelated CRM or guest information.

## Reconciliation And Recovery

- Bridge exposes current handed-off assignments by event year with IDs, revisions,
  statuses, and content digests.
- Old Paths exposes receipt status by message ID and assignment ID.
- Reconciliation compares stable IDs and revisions, then replays missing messages.
- Reconciliation never creates an event mapping or person match from names.
- Old Paths continues local operations during Bridge downtime using the last
  approved snapshot. It queues correction proposals and does not invent newer
  Bridge revisions.

## Explicitly Excluded

- Campaign members who have not reached a handoff-eligible speaker state.
- Calling notes, outcomes, and broad relationship history.
- Whole households by default.
- Old Paths publication, schedule, hosting, travel, lodging, or registration
  writes into Bridge.
- Shared database access or synchronous page rendering from Bridge.
