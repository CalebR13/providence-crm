# Old Paths To Bridge Contract

Status: Architecture approved; implementation pending

Contract version: Proposed v1

Provider: Old Paths

Consumer: Bridge

Canonical architecture: [Old Paths application ownership](../ARCHITECTURE.md)

## Purpose

This contract delivers field-owned registration facts, honest group-presence
evidence, and proposed reusable-profile corrections from Old Paths to Bridge. It
does not replicate every attendee, turn a party observation into named attendance,
or permit Old Paths to overwrite the CRM.

## Authorization

Old Paths uses a revocable application credential with narrow scopes:

| Scope | Allows |
| --- | --- |
| `old-paths:registrations:write` | Deliver party and linked-participant facts |
| `old-paths:observations:write` | Deliver group evidence and retractions |
| `old-paths:profile-corrections:write` | Propose reusable field corrections |
| `old-paths:identity-candidates:write` | Submit eligible organizer, delegate, or staff candidates for review |
| `old-paths:archive-corrections:write` | Append reasoned corrections after event closeout |
| `old-paths:receipts:read` | Inspect delivery and reconciliation receipts |

Bridge validates that the supplied Old Paths event is explicitly mapped to the
target `EventYear`. A credential cannot create event mappings, approve contact
promotion, or modify unrelated people.

## Common Message Envelope

Every mutating message includes:

```json
{
  "schema": "old-paths-bridge.example.v1",
  "message_id": "c139125a-f137-44c0-a8af-a338b8765b0e",
  "aggregate_id": "01K6...OWNED-BY-OLD-PATHS",
  "aggregate_revision": 3,
  "occurred_at": "2027-09-20T17:15:00Z",
  "old_paths_event_id": "01K6...OLDPATHS",
  "bridge_event_year_id": "01K6...BRIDGE",
  "type": "registration.updated",
  "data": {}
}
```

The provider owns `message_id`, `aggregate_id`, and `aggregate_revision`. Revision
numbers increase for every externally represented state change, including a
correction or retraction.

## Registration Facts

A registration message represents a party, its organizer, aggregate attendance,
and only the member identity links that staff has approved.

```json
{
  "schema": "old-paths-bridge.registration.v1",
  "message_id": "37c7783c-33ea-41ad-aafa-093169bf5dce",
  "aggregate_id": "01K6...PARTY",
  "aggregate_revision": 6,
  "occurred_at": "2027-08-14T20:01:44Z",
  "old_paths_event_id": "01K6...OLDPATHS",
  "bridge_event_year_id": "01K6...BRIDGE",
  "type": "registration.updated",
  "data": {
    "status": "active",
    "organizer": {
      "attending": false,
      "bridge_person_id": "96c28e72-e537-4d6d-bae6-b35f91fdb27e",
      "link_state": "linked"
    },
    "counts": {
      "attending_total": 3,
      "named_members": 2,
      "roster_complete": false
    },
    "member_link_changes": [
      {
        "member_id": "01K6...MEMBER",
        "bridge_person_id": "2bfcbf66-4d6e-4a8f-8bfd-d91a31995de7",
        "roles": ["delegate"],
        "state": "linked"
      }
    ],
    "program_selection_changes": [
      {
        "program_item_id": "01K6...PROGRAM",
        "state": "planned"
      }
    ]
  }
}
```

The example is synthetic and intentionally omits unlinked attendee names and
contact details.

### Rules

- The organizer is distinct from attending members.
- `bridge_person_id` is sent only after stable-ID linkage or approved identity
  review. Bridge does not infer links from the payload.
- The organizer object is an explicit change. Removing a prior organizer identity
  link sends the prior UUID with `link_state: "unlinked"`; omitting the organizer
  from an update leaves its prior identity link unchanged.
- Unlinked names, children, and unnamed counts do not create Bridge people.
- A linked member produces annual registration evidence, not attended status.
- Planned program selections are intent, not observed presence.
- `member_link_changes` and `program_selection_changes` are explicit changes, not
  replacement lists. Omission leaves the prior relation unchanged.
- Removing a previously delivered member link sends that member and person ID with
  `state: "unlinked"`. Withdrawing a planned program sends the program item with
  `state: "withdrawn"`. A higher revision retains both prior and correcting facts.
- Party cancellation is an explicit `registration.cancelled` message. It retains
  the previous facts and does not delete a campaign member or person.
- A later correction uses a higher aggregate revision and identifies the fact it
  corrects when applicable.

Bridge may use an approved linked registration to move a relevant campaign member
to a registration outcome. A non-attending organizer does not receive event
participation merely because that person submitted the party.

## Identity Review Candidates

Old Paths may submit an organizer, delegate, staff member, or musician for Bridge
identity review when cross-ministry continuity is useful. Speakers normally enter
Old Paths through Bridge handoff and do not use this path.

```json
{
  "schema": "old-paths-bridge.identity-candidate.v1",
  "message_id": "342fdacf-03e7-4bac-a376-b05b562659f4",
  "aggregate_id": "01K6...CANDIDATE",
  "aggregate_revision": 1,
  "occurred_at": "2027-08-14T20:10:00Z",
  "old_paths_event_id": "01K6...OLDPATHS",
  "bridge_event_year_id": "01K6...BRIDGE",
  "type": "identity-candidate.submitted",
  "data": {
    "annual_participant_id": "01K6...PARTICIPANT",
    "eligibility": "delegate",
    "name": {
      "first": "Jordan",
      "last": "Example"
    },
    "email": "jordan@example.test",
    "phone": "+13125550122",
    "organization_label": "Example Baptist Church",
    "review_reason": "Delegate requested cross-year ministry contact continuity"
  }
}
```

Bridge returns `202 review_required` and a stable candidate ID. Staff may match an
existing person, approve creation, reject promotion, or request more information.
Old Paths reads the outcome through the Bridge-to-Old-Paths contract and adds a
person link only after receiving an approved UUID. Candidate data never silently
matches or creates a person, and a rejected candidate remains a valid local annual
participant.

## Group Observation Evidence

```json
{
  "schema": "old-paths-bridge.group-observation.v1",
  "message_id": "dd2e239e-0105-4a18-8105-5b4cef110751",
  "aggregate_id": "01K6...OBSERVATION",
  "aggregate_revision": 1,
  "occurred_at": "2027-09-21T00:42:00Z",
  "old_paths_event_id": "01K6...OLDPATHS",
  "bridge_event_year_id": "01K6...BRIDGE",
  "type": "group-observation.recorded",
  "data": {
    "registration_party_id": "01K6...PARTY",
    "program_item_id": "01K6...PROGRAM",
    "observed_at": "2027-09-21T00:40:00Z",
    "evidence": "at_least_one_party_member_seen",
    "linked_person_ids": [
      "2bfcbf66-4d6e-4a8f-8bfd-d91a31995de7"
    ]
  }
}
```

`linked_person_ids` provides party context only. Bridge must not create or update a
named-person `attended` projection from this message. The only supported v1
evidence value is `at_least_one_party_member_seen`.

### Retraction

A mistaken or stale observation is retracted, not deleted:

```json
{
  "schema": "old-paths-bridge.group-observation.v1",
  "message_id": "2bfb0a02-dba6-4472-8d86-6b7b2076b1a2",
  "aggregate_id": "01K6...OBSERVATION",
  "aggregate_revision": 2,
  "occurred_at": "2027-09-21T01:05:00Z",
  "old_paths_event_id": "01K6...OLDPATHS",
  "bridge_event_year_id": "01K6...BRIDGE",
  "type": "group-observation.retracted",
  "data": {
    "reason_code": "entered_in_error",
    "retracts_message_id": "dd2e239e-0105-4a18-8105-5b4cef110751"
  }
}
```

Bridge retains both the original observation and retraction and removes the fact
from its current evidence projection.

## Profile Correction Proposals

Old Paths submits field-level proposals when annual operations reveal a reusable
Bridge profile correction.

```json
{
  "schema": "old-paths-bridge.profile-correction.v1",
  "message_id": "cb313c6d-f7e9-4f24-8a98-f98f7224d9be",
  "aggregate_id": "01K6...PROPOSAL",
  "aggregate_revision": 1,
  "occurred_at": "2027-07-03T16:00:00Z",
  "old_paths_event_id": "01K6...OLDPATHS",
  "bridge_event_year_id": "01K6...BRIDGE",
  "type": "profile-correction.proposed",
  "data": {
    "bridge_person_id": "96c28e72-e537-4d6d-bae6-b35f91fdb27e",
    "observed_profile_revision": 12,
    "source": {
      "channel": "guest_portal",
      "source_record_id": "01K6...PROFILE-SUBMISSION"
    },
    "actor": {
      "type": "guest_capability",
      "id": "01K6...ACCESS-AUDIT"
    },
    "changes": [
      {
        "field": "phone",
        "from": "+13125550100",
        "to": "+13125550111"
      }
    ],
    "reason": "Guest supplied a corrected operational phone number"
  }
}
```

Bridge records a pending proposal and returns its proposal ID. It does not apply a
whole-record update. A reviewer may accept, reject, or supersede each proposal.
Old Paths reads the outcome and resulting profile revision through the
Bridge-to-Old-Paths contract. A stale observed revision is review context, not
permission to overwrite newer values.

Event-only arrival instructions, lodging needs, schedule notes, and private
hosting details are not reusable profile corrections and remain in Old Paths.

## Identity Merge And Deletion

- If Bridge reports that a linked person merged, Old Paths updates its current link
  and sends future facts with the survivor UUID.
- Previously accepted facts remain attributable to the UUID originally supplied.
- A merge that creates two linked members or participants for one annual event
  produces a review conflict rather than silent consolidation.
- If Bridge returns an authorized deletion tombstone, Old Paths stops sending the
  deleted UUID, restricts current display as required, and retains only historical
  data permitted by policy.

## Archived Event Corrections

Normal delivery ends after event closeout. An authorized Old Paths administrator
may still append a registration correction or observation retraction with:

- The original aggregate ID.
- A higher aggregate revision.
- The administrator identity in the local audit trail.
- A required reason.
- `archive_correction: true` in integration metadata.

Bridge accepts the fact only when the credential has the
`old-paths:archive-corrections:write` scope and records it as a correction rather
than rewriting the original history. The credential must also hold the normal
scope for the corrected fact type.

## Idempotency And Ordering

- Bridge stores message ID, body digest, source aggregate, highest revision, and
  processing result.
- Exact replay returns the original successful outcome.
- Same message ID with a different body returns `409 message_conflict`.
- An older revision returns `409 stale_revision` and changes nothing.
- A correction or cancellation never reuses the earlier message ID.
- Business deduplication is independent of credential ID.
- Unknown event mappings and unresolved merge conflicts are terminal until staff
  resolves them; transient infrastructure failures are retryable.

## Responses

| Result | HTTP | Code |
| --- | --- | --- |
| Applied | `200` or `201` | `applied` |
| Identical replay | `200` | `duplicate` |
| Accepted for identity/profile review | `202` | `review_required` |
| Unknown event mapping | `409` | `event_mapping_required` |
| Older aggregate revision | `409` | `stale_revision` |
| Same message ID, different body | `409` | `message_conflict` |
| Conflicting person merge | `409` | `identity_conflict` |
| Invalid field or semantic claim | `422` | `validation_failed` |
| Missing scope | `403` | `insufficient_scope` |
| Temporary failure | `503` | `temporarily_unavailable` |

## Reconciliation And Recovery

- Old Paths exposes outbound messages and delivery state by event, aggregate, and
  revision.
- Bridge exposes receipts and current projections for authorized source IDs.
- Staff can retry terminal deliveries after correcting mappings or data without
  generating a new message ID for the same fact.
- Reconciliation reports missing, duplicate, stale, conflicted, and applied facts.
- A Bridge outage does not block RSVP, cancellation, archive correction, or local
  observation recording. Old Paths writes these locally and delivers later.

## Explicitly Excluded

- Automatic creation of all named attendees as Bridge people.
- Named-person attendance derived from group evidence.
- Meal attendance or headcounts.
- Lodging, travel, guest-care, or private schedule notes.
- Whole-record person or household mirroring.
- Campaign calls, notes, or assignment edits from Old Paths.
