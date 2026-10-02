# Old Paths To Bridge Contract

Status: Architecture approved; implementation pending

Contract version: Proposed v1

Provider: Old Paths

Consumer: Bridge

Canonical architecture: [Old Paths application ownership](../ARCHITECTURE.md)

## Purpose

Old Paths asynchronously delivers complete current registration projections and
field-level reusable-profile proposals to Bridge. It does not replicate every
attendee, send scalar registration contact snapshots or program selections, deliver
attendance/group observations, or overwrite the CRM.

## Authorization

Old Paths uses a revocable application credential with narrow scopes:

| Scope | Allows |
| --- | --- |
| `old-paths:registrations:write` | Deliver complete party projections |
| `old-paths:profile-corrections:write` | Propose reusable field corrections |
| `old-paths:archive-corrections:write` | Append reasoned corrections after closeout |
| `old-paths:receipts:read` | Inspect asynchronous delivery receipts |

Bridge validates the integrated occurrence ID. A credential cannot create occurrence
links, approve identity promotion, or modify unrelated people.

## Message Envelope

Each asynchronous mutation includes:

```json
{
  "schema": "old-paths-bridge.example.v1",
  "message_id": "c139125a-f137-44c0-a8af-a338b8765b0e",
  "aggregate_id": "01K6...OWNED-BY-OLD-PATHS",
  "aggregate_revision": 3,
  "occurred_at": "2027-09-20T17:15:00Z",
  "old_paths_event_id": "01K6...OLDPATHS",
  "integrated_occurrence_id": "01K6...BRIDGE",
  "type": "registration.projected",
  "data": {}
}
```

Old Paths owns the message, aggregate, and monotonic revision. The outbox record is
written in the same transaction as the owned change. Retries retain the same message
ID and body.

## Complete Registration Projection

Each registration message replaces Bridge's current projection for that party. It
is not a delta and does not depend on Bridge retaining every intermediate update.

```json
{
  "schema": "old-paths-bridge.registration.v1",
  "message_id": "37c7783c-33ea-41ad-aafa-093169bf5dce",
  "aggregate_id": "01K6...PARTY",
  "aggregate_revision": 6,
  "occurred_at": "2027-08-14T20:01:44Z",
  "old_paths_event_id": "01K6...OLDPATHS",
  "integrated_occurrence_id": "01K6...BRIDGE",
  "type": "registration.projected",
  "data": {
    "status": "active",
    "counts": {
      "attending_total": 3,
      "member_total": 3
    },
    "linked_members": [
      {
        "member_id": "01K6...MEMBER",
        "bridge_person_id": "2bfcbf66-4d6e-4a8f-8bfd-d91a31995de7",
        "roles": ["delegate"]
      }
    ]
  }
}
```

The example is synthetic and omits unlinked names and scalar contact snapshots.

### Projection Rules

- Registration contact fields are scalar snapshots in Old Paths. They do not create
  an organizer-person identity, do not imply attendance, and are not sent to Bridge.
- Old Paths demographic count buckets are the authoritative registration totals;
  partial and unnamed rosters are valid.
- When named attendees are recorded, `registration_members` is their canonical
  roster. Member rows do not replace or recalculate the aggregate count buckets.
- Bridge person IDs appear only after approved stable-ID linkage. Bridge never infers
  identity from this payload.
- `linked_members` is the complete current set of approved linked
  `registration_members`. An empty list clears the current linked-member projection
  while retained message history explains the change.
- Unlinked member names, children, and contact details do not create Bridge people
  and are not sent.
- A linked member is registration evidence, not attended status.
- Program selections are excluded from v1.
- `status` is `active` or `cancelled`. Cancellation is a complete higher-revision
  projection, not a hard delete.
- A correction sends the new complete current projection at a higher revision.

Bridge may use an approved linked registration as campaign outcome evidence. It does
not infer participation from scalar contact fields.

## Profile Correction Proposals

Old Paths may send a field-level proposal when annual operations reveal a reusable
Bridge profile correction:

```json
{
  "schema": "old-paths-bridge.profile-correction.v1",
  "message_id": "cb313c6d-f7e9-4f24-8a98-f98f7224d9be",
  "aggregate_id": "01K6...PROPOSAL",
  "aggregate_revision": 1,
  "occurred_at": "2027-07-03T16:00:00Z",
  "old_paths_event_id": "01K6...OLDPATHS",
  "integrated_occurrence_id": "01K6...BRIDGE",
  "type": "profile-correction.proposed",
  "data": {
    "bridge_person_id": "96c28e72-e537-4d6d-bae6-b35f91fdb27e",
    "observed_profile_revision": 12,
    "source_record_id": "01K6...PROFILE-SUBMISSION",
    "actor": {
      "type": "guest_capability",
      "reference_id": "01K6...ACCESS-AUDIT"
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

Bridge records a pending proposal and returns its stable proposal ID. A reviewer may
accept, reject, or supersede each proposal. Old Paths may poll that proposal's
read-only outcome. A stale observed revision is review context, not permission to
overwrite newer data. Event-only arrival, lodging, schedule, and hosting details are
not reusable corrections. `actor.reference_id` is an opaque Old Paths audit reference,
not a login credential or guest token; staff proposals use `type: staff` and guest
proposals use `type: guest_capability`.

## Archived Corrections

After event closeout, an authorized Old Paths administrator may append a registration
projection correction with the original aggregate ID, a higher revision, a required
local reason/audit actor, and `archive_correction: true`. Bridge requires both the
fact scope and `old-paths:archive-corrections:write` and retains the original history.

## Idempotency, Ordering, And Responses

- Bridge stores message ID, body digest, source aggregate, highest applied revision,
  and processing result.
- Exact replay returns the original successful outcome.
- Reusing a message ID with another body returns `409 message_conflict`.
- An older revision returns `409 stale_revision` and changes nothing.
- A complete projection can safely follow a revision gap; Bridge records the gap for
  reconciliation but applies the newer current state.
- Credential rotation does not alter business deduplication.
- Unknown occurrences and identity conflicts are terminal until resolved; transient
  infrastructure failures are retryable.

| Result | HTTP | Code |
| --- | --- | --- |
| Applied | `200` or `201` | `applied` |
| Identical replay | `200` | `duplicate` |
| Accepted for profile review | `202` | `review_required` |
| Unknown occurrence | `409` | `occurrence_required` |
| Older aggregate revision | `409` | `stale_revision` |
| Same message ID, different body | `409` | `message_conflict` |
| Invalid field or semantic claim | `422` | `validation_failed` |
| Missing scope | `403` | `insufficient_scope` |
| Temporary failure | `503` | `temporarily_unavailable` |

Every response includes a request ID without exposing unrelated CRM information.

## Reconciliation And Recovery

- Old Paths exposes outbound state by event, aggregate, and revision.
- Bridge exposes receipts and current projections for authorized source IDs.
- Staff retries the same message after resolving mapping/data errors; retry does not
  create a new message ID for the same body.
- Reconciliation compares stable IDs, revisions, and receipts, not mutable names or
  aggregate totals alone.
- Bridge downtime never blocks local RSVP, cancellation, correction, or attendance
  recording. Old Paths delivers only the contracted durable mutations later.

## Explicitly Excluded

- Automatic creation of named attendees as Bridge people.
- Identity-candidate submission in v1.
- Organizer-person identity projection.
- Basic local party/service attendance and group-observation delivery to Bridge.
- Program selections, meal attendance, or meal headcounts.
- Lodging, travel, guest-care, or private schedule notes.
- Whole-record person or household mirroring.
- Campaign calls, notes, or assignment edits from Old Paths.
