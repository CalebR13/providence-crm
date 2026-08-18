# Bridge to Maverick Academic People API v1

Status: implementation contract, coordinated consumer rollout still required
Contract identifier: `bridge-maverick-academic-v1`

Bridge owns the person and academic-profile source records. Maverick may create onboarding records, update the explicitly shared fields, and request explicit lifecycle transitions. This API never creates a Bridge `User`.

## Base URL and authentication

The base path is `/api/integrations/maverick/v1`. Send a database-issued machine token as `Authorization: Bearer <token>`. Tokens are displayed once by the command below and only a SHA-256 hash of the random secret is stored.

```bash
ddev php artisan integration:issue-credential "Maverick production" \
  --scope=academic_people.read \
  --scope=academic_people.write \
  --scope=academic_people.transition
```

Available scopes are:

- `academic_people.read`: list and show academic people and churches
- `academic_people.write`: idempotent create and shared-field patch
- `academic_people.transition`: current-student, alumni, and former-student transitions

Credentials can be expired or revoked directly in `integration_credentials`. They are not Bridge users and grant no browser/session access.

## Common protocol

- Every response contains `contract_version` and `request_id`.
- Clients should send a unique `X-Request-ID`. Bridge generates one when omitted and returns it as an `X-Request-ID` response header.
- Malformed supplied request IDs are rejected with `400`.
- Mutating payloads must contain `"contract_version": "bridge-maverick-academic-v1"`.
- Error bodies use `error.code`, `error.message`, and optional `error.details`.
- `source_revision` is an opaque SHA-256 revision of the complete exposed resource. Do not parse it.
- `maverick_origin_ids` contains the stable Maverick identities currently attached to the Bridge person. It is empty for Bridge-originated and merged tombstone resources.
- PATCH and transition requests require `If-Match: "<source_revision>"`. Stale revisions return `409 revision_conflict` with the current revision.
- Unknown input fields are rejected rather than ignored.

## Resource states

`record_state` is one of:

- `active`: active academic profile
- `inactive`: retained, read-only academic profile with `inactive_at` and `inactive_reason`
- `merged`: the requested UUID was merged; `merged_into.id` identifies the surviving person and person/profile data is `null`

Person and church `id` values are stable public UUIDs. Database integer IDs are never exposed. Home church is informational and links only to an existing Bridge church UUID; this API does not create churches.

## List

`GET /academic-people`

The default population is all active academic people. Supported query parameters:

- `population=all|onboarding`; onboarding means `application_submitted`
- `student_status=application_submitted|current_student|alumni|former_student|unknown`
- `state=active|inactive|merged|all`; default `active`
- `updated_after=<ISO-8601 timestamp>`
- `per_page=1..100`; default `50`
- `cursor=<opaque cursor returned by Bridge>`

Use `state=all` for full and incremental replication. It returns active and inactive records followed by academic-person merge tombstones; `state=merged` returns only tombstones. Population and student-status filters apply to live records, while tombstones remain included for `state=all` because historical profile values may not be available. This guarantees that a UUID seen during an initial sync remains discoverable if it is merged later.

`updated_after` is normalized to UTC and is inclusive at the timestamp boundary. A resource's `updated_at` includes changes to its person, academic profile, home church, and attached Maverick origin references. Consumers must persist the greatest observed `updated_at` and send that exact value on the next request, accepting overlap and deduplicating by `id` plus `source_revision`. Inclusive overlap prevents loss from database timestamp precision and timezone normalization.

Pagination is ordered by immutable Bridge database identity, with live records before merge records. Follow `meta.pagination.next_cursor` while `has_more` is true. Cursors are signed and bound to all normalized filters, including `per_page`; malformed, tampered, or filter-mismatched cursors return `422 invalid_cursor`. Do not construct a cursor or reuse one with changed filters.

Legacy academic profiles with a null, whitespace-only, or unsupported status are not allowed to abort a page. They are quarantined in-band as `student_status="unknown"` with `student_status_issue.code` of `missing` or `unsupported`. Missing statuses have `student_status_issue.source_value=null`; unsupported statuses retain the original value. They remain read-only for lifecycle transitions until corrected in Bridge.

## Show

`GET /academic-people/{person_uuid}` returns active, inactive, or merged representation. A person without an academic profile is not exposed and returns `404`.

The mirrored example fixture is `tests/Fixtures/bridge-maverick-academic-v1/academic-person.json`.

The read-only church resource that shares this scope and contract envelope is documented separately in `docs/contracts/bridge-to-maverick-churches-v1.md`.

`person.phone` remains a singular compatibility field in v1. It is the person's preferred contact number when Bridge has typed Mobile/Home numbers, or the preserved unclassified number for a legacy record. The v1 shape does not expose phone type and must not be interpreted as guaranteeing a mobile number.

## Idempotent onboarding create

`POST /academic-people` requires `Idempotency-Key` of 8-200 safe characters and a stable `maverick_origin_id` UUID generated once by Maverick for that person creation. Repeating the exact body with the same credential and key returns the stored response with `Idempotency-Replayed: true`. Reusing the key with another body returns `409 idempotency_conflict`.

Bridge stores `maverick_origin_id` as a unique person external reference. If transport recovery uses a new idempotency key, the same origin ID returns the existing Bridge academic person instead of creating a duplicate. Maverick must never generate a replacement origin ID merely because the first response was lost.

```json
{
  "contract_version": "bridge-maverick-academic-v1",
  "maverick_origin_id": "00000000-0000-4000-8000-000000000301",
  "person": {
    "first_name": "Jane",
    "last_name": "Student",
    "email": "jane@example.test",
    "phone": "+18475550100",
    "gender": "female",
    "birthday": "2007-04-12",
    "address_street": "100 College Drive",
    "address_city": "Elgin",
    "address_state": "IL",
    "address_zip": "60120",
    "home_church_public_uuid": "00000000-0000-4000-8000-000000000201"
  },
  "academic_profile": {
    "pbc_grad_year": 2030,
    "major_studied": "Missions"
  }
}
```

Create always produces `student_status=application_submitted`. Status and completion fields are not accepted on create, preventing implicit promotion.

## Shared-field patch

`PATCH /academic-people/{person_uuid}` accepts any non-empty subset of the create `person` fields and `academic_profile.pbc_grad_year` or `academic_profile.major_studied`. The request must change at least one field; empty `person` and `academic_profile` objects are rejected. Send the current `source_revision` in `If-Match`. Status, completion, inactivity, internal IDs, roles, notes, and all unlisted fields are rejected.

When a typed Bridge record receives a v1 `person.phone` patch, Bridge applies it to the currently preferred phone slot. Typed Mobile/Home fields require a separately versioned contract and are not added to v1 responses.

## Explicit transitions

All transition requests require the transition scope, contract version, and current revision.

- `POST /academic-people/{uuid}/transitions/current-student`: only `application_submitted` to `current_student`
- `POST /academic-people/{uuid}/transitions/alumni`: only `current_student` to `alumni`; requires `pbc_grad_year` and sets completion to `graduated`
- `POST /academic-people/{uuid}/transitions/former-student`: only `current_student` to `former_student`; requires `completion_status` of `walked`, `withdrew`, `transferred`, or `dismissed`

Inactive records are read-only. Invalid transitions return `409 invalid_academic_transition`.

## Audit and retention

Successful creates, patches, and transitions append to `integration_api_audits` with credential, request ID, person UUID, before/after revisions, and changed-field or transition metadata. Idempotency responses are retained in `integration_idempotency_keys`. Credential tokens and bearer secrets are never written to either table.
