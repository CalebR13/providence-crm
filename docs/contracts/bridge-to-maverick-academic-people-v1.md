# Bridge to Maverick Academic People API v1

Status: implementation contract, coordinated consumer rollout still required
Contract identifier: `bridge-maverick-academic-v1`

Bridge owns the person and academic-profile source records. Maverick may look for existing Bridge people that match an applicant, create onboarding records, attach an onboarding profile to an existing person after a coordinator confirms the match, update the explicitly shared fields, and request explicit lifecycle transitions. This API never creates a Bridge `User`.

## Base URL and authentication

The base path is `/api/integrations/maverick/v1`. Send a database-issued machine token as `Authorization: Bearer <token>`. Tokens are displayed once by the command below and only a SHA-256 hash of the random secret is stored.

```bash
ddev php artisan integration:issue-credential "Maverick production" \
  --scope=academic_people.read \
  --scope=academic_people.write \
  --scope=academic_people.transition \
  --scope=academic_people.match
```

Available scopes are:

- `academic_people.read`: list and show academic people and churches
- `academic_people.write`: idempotent create, idempotent attach to an existing person, and shared-field patch
- `academic_people.transition`: current-student, alumni, and former-student transitions
- `academic_people.match`: read-only person matching across all Bridge people, including people without an academic profile. It is a separate scope because it reaches beyond the academic population; credentials issued before it existed must be reissued with it.

Credentials can be expired or revoked directly in `integration_credentials`. They are not Bridge users and grant no browser/session access.

## Common protocol

- Every response contains `contract_version` and `request_id`.
- Clients should send a unique `X-Request-ID`. Bridge generates one when omitted and returns it as an `X-Request-ID` response header.
- Malformed supplied request IDs are rejected with `400`.
- Mutating payloads and every `POST` body, including the read-only person match, must contain `"contract_version": "bridge-maverick-academic-v1"`.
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

## Person matching

`POST /person-matches` (scope `academic_people.match`) ranks existing Bridge people against an applicant so a Maverick coordinator can choose to link one or create a new person. It is read-only: it creates no person, profile, reference, audit row, or idempotency record, and it needs no `Idempotency-Key`.

```json
{
  "contract_version": "bridge-maverick-academic-v1",
  "person": {
    "first_name": "Jane",
    "last_name": "Student",
    "email": "jane@example.test",
    "phone": "+18475550100",
    "birthday": "2007-04-12",
    "home_church_public_uuid": "00000000-0000-4000-8000-000000000201"
  },
  "limit": 5
}
```

- `person.first_name` and `person.last_name` are required. `email`, `phone`, `birthday`, and `home_church_public_uuid` are optional and nullable, validated as on create. No other person fields are accepted.
- `limit` is optional, `1..10`, default `5`.
- Candidates come from every Bridge person, with or without an academic or recruiting profile. Merged duplicates are not candidates.

Scoring reuses Bridge's duplicate-review rules and weights (`PersonDuplicateFinder`): a candidate must share a blocking key with the applicant (normalized full name, email, a phone number, or first or last name plus birthday) and have the same or a similar normalized name. Signals then add same name `25`, similar name `30`, same name and birthday `60`, similar name and birthday `60`, same name and church `25`, same email `55`, and, only alongside a name, birthday, or email match, same mobile phone `45`, same phone `40`, same number with different phone types `20`, or same home phone `10`. Scores are capped at `100`; candidates below `25` are dropped. Results are ordered by score, then number of signals. Because a compatible name is required, a shared email or phone alone (for example a parent's) never produces a candidate.

```json
{
  "contract_version": "bridge-maverick-academic-v1",
  "request_id": "req_123",
  "data": [
    {
      "id": "00000000-0000-4000-8000-000000000101",
      "display_name": "Jane Student",
      "city": "Elgin, IL",
      "birth_year": 2007,
      "church": {
        "id": "00000000-0000-4000-8000-000000000201",
        "name": "Example Baptist Church",
        "city": "Elgin",
        "state": "IL"
      },
      "score": 100,
      "signals": [
        { "type": "name_birthday", "label": "same name and birthday" },
        { "type": "email", "label": "same email" },
        { "type": "phone", "label": "same phone" },
        { "type": "name", "label": "same normalized name" },
        { "type": "name_church", "label": "same name and church" }
      ]
    }
  ]
}
```

Candidates contain only these fields. `city` is a display label of the person's city and state (either may be missing; `null` when both are). `birth_year` is `null` when Bridge has no birthday. `church` is the person's home church or `null`. Signal `type` values are the keys listed above; `label` is display text. Email addresses, phone numbers, street addresses, full birthdays, profile status, and internal IDs are never returned, for candidates or for anyone else. An empty `data` array means no candidate scored. A candidate may already have an academic profile; the attach endpoint reports that case explicitly.

The mirrored example fixture is `tests/Fixtures/bridge-maverick-academic-v1/person-matches.json`.

## Attach an onboarding profile to an existing person

`POST /academic-people/{person_uuid}/attach` (scope `academic_people.write`) is the coordinator-confirmed counterpart to create: it makes an existing Bridge person an onboarding academic person instead of creating a new person. Idempotency follows create exactly: `Idempotency-Key` of 8-200 safe characters is required, an exact replay with the same credential and key returns the stored response with `Idempotency-Replayed: true`, and reusing the key with another body returns `409 idempotency_conflict`. Keys are scoped to the person UUID in the path.

```json
{
  "contract_version": "bridge-maverick-academic-v1",
  "maverick_origin_id": "00000000-0000-4000-8000-000000000301",
  "academic_profile": {
    "pbc_grad_year": 2030,
    "major_studied": "Missions"
  }
}
```

`academic_profile` is optional and accepts only `pbc_grad_year` and `major_studied`. Person fields are not accepted; send a revision-guarded `PATCH` afterward to update shared fields.

On success Bridge, in one transaction:

- creates an academic profile with `student_status=application_submitted` (or keeps an existing active `application_submitted` profile and applies the given academic fields)
- sets an active recruiting profile's stage to Applied and closes it as converted to academic, as Bridge's own Accept application action does; a person without an active recruiting profile gets no recruiting profile
- attaches `maverick_origin_id` as the person's Maverick origin reference
- replaces the Prospect and lifecycle roles with Onboarding, keeping the person's other roles, and records the change in the person's history and `integration_api_audits`

The response is `200` with the full academic person resource and its `ETag`, the same shape as show, so the returned `source_revision` can be used for the next `PATCH`.

Recovery follows create: if the same `maverick_origin_id` is already attached to this person and the person has an academic profile, Bridge returns the current resource without changing it, whatever its status now is.

| Status | `error.code` | Meaning |
| --- | --- | --- |
| `404` | `person_not_found` | No Bridge person has this UUID. |
| `409` | `person_merged` | The UUID was merged; `error.details.merged_into.id` is the surviving person to match against instead. |
| `409` | `origin_identity_conflict` | The `maverick_origin_id` is already attached to a different Bridge person. |
| `409` | `academic_profile_exists` | The person already has an inactive academic profile or one whose status is not `application_submitted`. `error.details` has `record_state` and `student_status`. Bridge changes nothing; link the person through show instead, or ask Bridge staff to act. |

## Names

`person.first_name` is the name the person goes by. `person.legal_first_name` is the legal first name when it differs (Raymond for someone who goes by Max). It is optional in this version:

- Bridge includes `legal_first_name` in a resource only when it is set, so the `source_revision` of everyone without one is unchanged.
- Create and PATCH accept `legal_first_name` (string or `null`). A value equal to `first_name`, or blank, is stored as `null`.
- Maverick treats a resource without the key as "no change" to its own value.
- Deploy order: Maverick first (it accepts the optional key), then Bridge.
- Person matching and the duplicate finder treat either first name as the person's name.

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

Successful creates, attaches, patches, and transitions append to `integration_api_audits` with credential, request ID, person UUID, before/after revisions, and changed-field or transition metadata. Idempotency responses are retained in `integration_idempotency_keys`. Credential tokens and bearer secrets are never written to either table.
