# Old Paths To Bridge Contract

Status: Registration projections v1 frozen; implementation pending verification

Contract version: v1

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

Registration v1 uses the existing Bridge machine bearer credential in the
`Authorization: Bearer <token>` header. Registration delivery requires only
`old-paths:registrations:write`; receipt and current-projection reads require
`old-paths:receipts:read`.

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

For registration v1, `message_id`, `aggregate_id`, `old_paths_event_id`,
`integrated_occurrence_id`, `member_id`, and `bridge_person_id` are lowercase UUIDs.
Revisions are positive integers. `occurred_at` is an RFC 3339 UTC timestamp. The
concrete message schema, not the illustrative generic schema, is normative. Unknown
fields are rejected so accidental operational data cannot cross this boundary.

## Registration Transport

Old Paths sends JSON with `Content-Type: application/json` to:

```text
POST /api/integrations/old-paths/v1/registration-projections
```

Authorized reconciliation reads are:

```text
GET /api/integrations/old-paths/v1/receipts/{message_id}
GET /api/integrations/old-paths/v1/registration-projections/{aggregate_id}
```

The submission response contains `result`, `receipt_id`, `message_id`,
`aggregate_id`, `aggregate_revision`, `highest_applied_revision`, and
`revision_gap`. Receipt and current-projection reads expose only contracted stable
IDs, revisions, status, counts, linked stable IDs, processing result, retryability,
sanitized failure evidence, and request IDs. They never expose unrelated CRM data.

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
      "adult_total": 2,
      "men": 1,
      "ladies": 1,
      "unspecified_adults": 0,
      "teens": 1,
      "children": 0,
      "nursery": 0,
      "unknown_age": 0,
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
- Every count key shown above is required and is a non-negative integer.
  `adult_total` equals `men + ladies + unspecified_adults`, and `attending_total`
  equals `adult_total + teens + children + nursery + unknown_age`. `member_total`
  is the number of current named roster rows and may be less than
  `attending_total`; it is evidence about roster completeness, not a demographic
  total.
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
- Each linked member has one unique `member_id` and one unique
  `bridge_person_id` within the projection. `roles` is a sorted, duplicate-free,
  non-empty subset of `delegate` and `featured_guest`; it describes the local
  registration role only and never implies attendance. List order has no identity
  meaning.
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
- The body digest is SHA-256 over canonical JSON: object keys sorted recursively,
  array order preserved, no insignificant whitespace, UTF-8 without escaping
  slashes, and the integer/string/boolean/null types as received after validation.
- Message identity is global to the Old Paths producer and is independent of the
  credential, so credential rotation cannot bypass deduplication.
- Exact replay returns `duplicate` together with the original successful receipt,
  HTTP status, applied revision, gap evidence, and stable resource IDs. It does not
  apply business effects or create another receipt.
- Reusing a message ID with another body returns `409 message_conflict`.
- An older revision returns `409 stale_revision` and changes nothing.
- The same aggregate revision under another message ID is `duplicate` only when its
  canonical body represents the same complete projection; otherwise it returns
  `409 revision_conflict` and changes nothing.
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
| Same aggregate revision, different projection | `409` | `revision_conflict` |
| Invalid field or semantic claim | `422` | `validation_failed` |
| Missing scope | `403` | `insufficient_scope` |
| Temporary failure | `503` | `temporarily_unavailable` |

Every response includes a request ID without exposing unrelated CRM information.
Validation failures, unknown occurrences or people, stale revisions, revision
conflicts, and message conflicts are terminal for that body until source data or
mapping is corrected. Transport errors, timeouts, `429`, and `5xx` responses are
retryable. A non-contract response is recorded as retryable `invalid_response`.

Bridge persists one durable receipt per message ID with the canonical minimized body
and digest, aggregate and occurrence IDs, aggregate revision, current processing
result, first request ID, credential ID, retryability, sanitized failure
code/evidence, gap bounds, and affected stable resource IDs. Append-only processing
attempts retain prior terminal outcomes when the exact message is retried after a
stable occurrence or person mapping is corrected. Applied projection history is immutable.
The current projection stores the highest applied revision and replaces its current
linked-member rows atomically; `linked_members: []` therefore clears those rows.
Neither receipt processing nor linked-member storage creates people or attendance.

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
