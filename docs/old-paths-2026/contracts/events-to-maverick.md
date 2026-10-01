# Events-To-Maverick Contract

Contract status: Retired historical draft; do not implement or activate
Provider: PBC Maverick Portal  
Consumer: Laravel Events  
Last updated: 2026-07-31

> Superseded on 2026-10-01 by the
> [Old Paths architecture](../ARCHITECTURE.md). Old Paths owns lodging and a future
> PBC Maverick inventory or placement integration requires a new contract. This
> file is retained as evidence of the earlier design.

## Purpose

This contract lets Laravel Events create and maintain lodging requests in PBC Maverick for qualifying event RSVPs without making Events the owner of eligibility review, placement, room inventory, or stay operations.

Supported lodging programs:

- `alumni_ministry_guaranteed`
- `full_time_ministry_waitlist`

`self_provided` never creates a Maverick request.

## Ownership

Events owns:

- The event and public RSVP.
- Party contact and party members.
- Submitted lodging program selection.
- Submitted check-in/check-out dates, room count, special lodging needs, and attestation.
- Durable outbound delivery state and retries.

Maverick owns:

- Eligibility review.
- Lodging-program open/limited/closed policy.
- Canonical continuous check-in/check-out stay after acceptance.
- College room placement.
- Room assignment and conflict prevention.
- Request lifecycle, confirmations, check-in/out, housekeeping, and operational notes.

## Authentication And Authorization

- Events uses a dedicated machine credential.
- The credential is scoped separately for `lodging:read`, `lodging:write`, and `lodging:cancel` as applicable.
- Bearer token or signed HMAC authentication may be used; the choice must be frozen before implementation.
- Credentials are environment-specific and never appear in fixtures, URLs, logs, or repository files.
- Maverick audits source system, external request ID, request ID, action, and outcome.

## General Conventions

- Content type is `application/json`.
- Dates use `YYYY-MM-DD` in the campus business timezone.
- Timestamps use ISO 8601 with explicit offset or `Z`.
- Lodging uses one half-open `[check_in, check_out)` interval.
- Every intervening night remains reserved and chargeable, including nights when a guest temporarily leaves.
- External IDs are opaque stable strings.
- Enums use stable keys, not display labels.
- Write operations are transactional and notifications queue only after commit.
- Public RSVP success is not coupled to synchronous API success.

## Upsert Lodging Request

```http
PUT /api/v1/integrations/events/lodging-requests/{external_request_id}
Authorization: Bearer <service-token>
Idempotency-Key: <unique-delivery-key>
If-Match: <required-current-version-for-existing-request>
```

`external_request_id` is the stable Events registration ID. Maverick enforces uniqueness on `(source_system, external_request_id)`.

Example request:

```json
{
  "contract_version": "events-maverick-v1",
  "source_system": "events_nwbbc",
  "external_request_id": "reg_01PARTY",
  "external_event_id": "evt_01JOLDPATHS2026",
  "external_revision": 3,
  "event": {
    "name": "Old Paths Conference 2026",
    "starts_on": "2026-09-21",
    "ends_on": "2026-09-24"
  },
  "program": "alumni_ministry_guaranteed",
  "check_in": "2026-09-21",
  "check_out": "2026-09-24",
  "rooms_requested": 2,
  "primary_contact": {
    "external_person_id": "per_01CONTACT",
    "first_name": "John",
    "last_name": "Smith",
    "email": "john@example.test",
    "phone": "+18475550100",
    "ministry_role": "pastor",
    "church_or_ministry": "Example Baptist Church"
  },
  "eligibility": {
    "attested": true,
    "attested_at": "2026-08-14T20:13:18Z",
    "pbc_graduation_year": 2004
  },
  "party": {
    "total": 4,
    "male": 2,
    "female": 2,
    "members": [
      {
        "external_member_id": "per_01CONTACT",
        "first_name": "John",
        "last_name": "Smith",
        "gender": "male",
        "age_at_event": null,
        "age_category": "adult"
      },
      {
        "external_member_id": "per_01CHILD",
        "first_name": "Jane",
        "last_name": "Smith",
        "gender": "female",
        "age_at_event": 12,
        "age_category": "child"
      }
    ]
  },
  "special_lodging_needs": "One ground-floor room if possible.",
  "notification_policy": {
    "send_creation_email": false
  },
  "submitted_at": "2026-08-14T20:13:18Z"
}
```

The example party array is abbreviated. `party.total` must equal the full member count when named members are required by the event workflow.

## Validation

All lodging requests require:

- Supported contract version and source system.
- Stable external request and event IDs.
- Monotonically increasing external revision for changed payloads.
- Supported lodging program.
- Check-out after check-in.
- The complete stay within the configured event lodging window.
- Positive room count within the integration policy maximum.
- Complete primary contact name, email, and phone.
- Current ministry role and church/ministry.
- Eligibility attestation.
- Party totals and members that satisfy Maverick consistency rules.

Maverick Draft v1 accepts party-member `age_category` values `adult` and `child`. Events retains `baby`, `child`, `teen`, and `adult` for its own reporting and Bridge export, and projects baby/child/teen members to `child` only in the Maverick payload.

Program-specific requirements:

| Program | Additional requirement | Operational meaning |
| --- | --- | --- |
| `alumni_ministry_guaranteed` | Valid Providence graduation year | Staff verifies graduate/current-ministry eligibility; Maverick handles college placement and Events handles hotel fulfillment |
| `full_time_ministry_waitlist` | Current ministry role and attestation | Staff verifies full-time ministry eligibility; lodging is not guaranteed |

Maverick rejects `self_provided` because no external request should exist for that selection.

## Continuous Stay

Maverick validates one half-open `[check_in, check_out)` interval:

```json
{
  "check_in": "2026-09-21",
  "check_out": "2026-09-25"
}
```

The nights of September 21 through September 24 remain reserved and chargeable. Split stays are not supported within one request, and temporary absence does not release an intervening night.

## Success Response

Created response: `201 Created`  
Existing/replayed/updated response: `200 OK`

```json
{
  "contract_version": "events-maverick-v1",
  "id": "vr_01MAVERICK",
  "uuid": "00000000-0000-4000-8000-000000000001",
  "source_system": "events_nwbbc",
  "external_request_id": "reg_01PARTY",
  "external_revision": 3,
  "version": 5,
  "program": "alumni_ministry_guaranteed",
  "status": "new",
  "eligibility_review": "pending",
  "placement_status": "unassigned",
  "stay": {
    "check_in": "2026-09-21",
    "check_out": "2026-09-24"
  },
  "management_url": "https://app.pbcmaverick.com/guests/requests/00000000-0000-4000-8000-000000000001",
  "updated_at": "2026-08-14T20:14:02Z",
  "warnings": []
}
```

Events stores the Maverick UUID, version, coarse status, management URL, and last successful synchronization time. It does not copy room assignments or internal review notes.

## Read Status

```http
GET /api/v1/integrations/events/lodging-requests/{external_request_id}
```

The response uses the same summary shape as the upsert response. It must not expose room numbers, internal notes, other guests, or sensitive review details.

## Cancel Request

```http
POST /api/v1/integrations/events/lodging-requests/{external_request_id}/cancel
Authorization: Bearer <service-token>
Idempotency-Key: <unique-delivery-key>
If-Match: <required-current-version>
```

```json
{
  "contract_version": "events-maverick-v1",
  "external_revision": 4,
  "reason": "event_registration_cancelled",
  "cancelled_at": "2026-08-18T15:00:00Z"
}
```

Cancellation must invoke Maverick lifecycle services, cancel applicable assignments, audit the source, and remain idempotent. It must not directly update status fields through a generic controller.

Checked-in, checked-out, or completed requests return a domain conflict unless an explicitly approved staff workflow handles them.

## Updates

The upsert represents the complete current Events-owned submission state. Maverick may accept updates to:

- Primary contact details.
- Program before protected review/placement states, subject to policy.
- Check-in/check-out dates through Maverick's lifecycle-aware date service.
- Room count.
- Party totals and members.
- Special lodging needs.
- Eligibility submission fields.

Events may not write:

- Internal request lifecycle status.
- Eligibility or hospitality review decisions.
- College room assignments.
- Cost or payment fields.
- Check-in/out state.
- Staff notes or audit fields.

Maverick requires `If-Match` for every existing-resource update or cancellation and rejects stale `external_revision` or `If-Match` values rather than overwriting newer operational changes. Initial creation and exact idempotency replay do not require it.

## Idempotency

- Maverick persists idempotency key, source, route/operation, normalized request hash, response status/body, and timestamps.
- Repeating the same key and same normalized payload returns the original successful response without duplicate writes or notifications.
- Repeating the same key with a different payload returns `409 idempotency_mismatch`.
- Repeating an upsert with a new key but unchanged external revision and payload returns the current representation without duplicate notifications.
- Concurrent first deliveries for the same external request serialize through a database uniqueness constraint and transaction.
- Notifications dispatch only after the owning transaction commits.

## Lodging Program Status

Events uses this endpoint to decide which public lodging options can be submitted:

```http
GET /api/v1/integrations/events/lodging-programs/{external_event_id}?check_in=2026-09-21&check_out=2026-09-24
```

Initial response may be driven by a manual Maverick setting:

```json
{
  "contract_version": "events-maverick-v1",
  "external_event_id": "evt_01JOLDPATHS2026",
  "generated_at": "2026-08-20T14:00:00Z",
  "programs": {
    "alumni_ministry_guaranteed": {
      "status": "open",
      "message": "Free lodging is provided at Providence or an area hotel after eligibility review."
    },
    "full_time_ministry_waitlist": {
      "status": "closed",
      "message": "The Providence lodging waitlist is currently closed."
    }
  },
  "inventory": null
}
```

Later inventory-aware response:

```json
{
  "contract_version": "events-maverick-v1",
  "external_event_id": "evt_01JOLDPATHS2026",
  "generated_at": "2026-08-20T14:00:00Z",
  "programs": {
    "alumni_ministry_guaranteed": {
      "status": "open",
      "message": "Free lodging is provided at Providence or an area hotel after eligibility review."
    },
    "full_time_ministry_waitlist": {
      "status": "limited",
      "message": "Space is limited and lodging is not guaranteed."
    }
  },
  "inventory": {
    "continuously_available_rooms": 2,
    "nightly_available_rooms": {
      "2026-09-21": 5,
      "2026-09-23": 2
    },
    "active_waitlist_requests": 18
  }
}
```

Public responses never include room numbers, guest identities, internal thresholds, or staff notes.

Events caches the latest successful program status briefly. At submission it revalidates a lodging selection. A known closed program returns a clear validation message and does not create a request. If the status endpoint is temporarily unavailable, Events accepts the RSVP and lodging intent, records visible queued delivery state, and retries asynchronously. Delivery-time policy validation remains authoritative in Maverick, and a deterministic rejection becomes an actionable Events failure rather than rolling back the RSVP.

## Error Responses

| HTTP status | Meaning |
| --- | --- |
| `200` | Existing request returned, replayed, or updated |
| `201` | Request created |
| `400` | Malformed request |
| `401` | Missing or invalid credential |
| `403` | Credential lacks scope |
| `404` | External event/request not found for read/cancel |
| `409` | Idempotency mismatch, stale revision/version, protected lifecycle state, or concurrency conflict |
| `422` | Domain validation failure |
| `429` | Rate limited; include `Retry-After` |
| `500`/`503` | Temporary provider failure; Events retries |

```json
{
  "error": {
    "code": "stay_dates_invalid",
    "message": "The requested stay is outside the event lodging window.",
    "fields": {
      "check_in": [
        "Select a stay within the available event lodging window."
      ]
    },
    "request_id": "req_01EXAMPLE"
  }
}
```

Events treats `500`, `503`, `429`, and network failure as retryable. It does not automatically retry deterministic `409` or `422` responses without a changed payload or staff action.

## Continuous Stay Decision

The required Maverick domain audit is complete. Maverick will retain its existing continuous request-level arrival/departure lifecycle rather than introduce stay segments.

The approved policy is:

- One lodging request has one check-in and one check-out.
- Every intervening night remains reserved and chargeable, including nights when a guest temporarily leaves.
- Split or discontinuous stays are not supported within one request.
- Temporary absence does not release an intervening night or shorten the chargeable stay.
- Room assignment, approval, check-in/out, housekeeping, cancellation, completion, and cost review remain request-level operations.
- Date updates must use `VisitDateChangeService`; generic updates cannot bypass lifecycle safeguards.
- Confirmed room assignment must recheck overlap while holding room locks inside the transaction.
- Integration writes remain atomic across request, party, audit, and idempotency records.

No stay-segment schema or existing-request backfill is required.

### Required Continuous-Stay Tests Before Release

- Existing request creation, review, approval, assignment, date change, check-in/out, completion, cancellation, and housekeeping remain unchanged.
- Every night in `[check_in, check_out)` is treated as reserved.
- Temporary absence does not release the room or shorten the billable interval.
- Check-out must be after check-in and the whole stay must fit the event lodging window.
- Lifecycle-aware date changes reset review/cost and preserve or cancel assignments correctly.
- Concurrent confirmed assignment cannot double-book a room.
- Concurrent integration upsert creates one request.
- API replay, stale revision, same key/different payload, and notification deduplication behave as specified.
- Adjunct and unrelated guest workflows remain unchanged.

## Required Contract Tests

Both repositories keep equivalent synthetic fixtures covering:

- Guaranteed alumni request with graduation year.
- Waitlist request without graduation year.
- Rejection when required attestation is false.
- Rejection of `self_provided`.
- One continuous stay.
- Rejection of invalid or reversed stay dates.
- Confirmation that every intervening night remains reserved.
- Create, exact replay, update, stale revision, and idempotency mismatch.
- Temporary failure and eventual retry from Events.
- Cancellation before approval and protected-state cancellation conflict.
- No duplicate guest notification.
- Manual program open/limited/closed states.
- Closed waitlist rejected on submission.
- Public availability response contains no sensitive fields.

## Draft Implementation Findings

Events now stores immutable revisioned payloads and stable idempotency keys, queues create/update/cancel after RSVP commit, retries only transient failures, supersedes stale local deliveries, exposes failures operationally, and passes its synthetic fixture/retry/replay/cancellation/status-boundary suite.

Draft hardening is implemented on both sides. Maverick advances `version` for represented staff lifecycle, review, placement, date, and room-count changes; requires `If-Match` on existing writes; permits only contact and special-needs changes after approval/placement; records integration cancellation identity/outcome evidence; and covers replay notification safety and the continuous-stay lifecycle. Events strictly validates success and program-status identities before persistence and provides an audited exact retry for terminal failures. The repositories use a byte-identical lodging fixture with separate member/person identifiers. Local DDEV create, replay, update, stale update, cancel, protected conflict, and program-status exchanges pass; pre-production live-safe exchanges remain required before freeze.

## Freeze Checklist

- [ ] Authentication mechanism and scopes are approved.
- [ ] Stable source, program, status, and age-category keys are approved.
- [ ] External ID, revision, version, and idempotency semantics are approved.
- [x] Continuous check-in/check-out semantics are approved.
- [x] Maverick completes the lodging-domain audit and rejects split stays within one request.
- [ ] Check-in/out, housekeeping, assignment, and completion behavior is approved.
- [x] Program-status fallback behavior is approved.
- [x] Byte-identical synthetic fixture passes in both repositories.
- [x] Local DDEV create, replay, update, stale update, cancel, protected conflict, and program-status exchanges pass.
- [ ] Pre-production live-safe HTTP exchanges pass.
- [ ] Contract status is changed to Frozen v1 here and in `STATUS.md`.
