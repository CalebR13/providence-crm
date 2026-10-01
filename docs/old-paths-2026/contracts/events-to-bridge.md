# Events-To-Bridge Contract

Contract status: Retired historical draft; do not implement or activate
Provider: Laravel Events  
Consumer: NW Bridge  
Last updated: 2026-07-31

> Superseded on 2026-10-01 by the
> [Old Paths architecture](../ARCHITECTURE.md) and the
> [Old Paths to Bridge contract](old-paths-to-bridge.md). This file is retained as
> evidence of the earlier design and does not define current ownership.

Bridge consumer review: Reviewed 2026-07-29. Events provider implementation and response fixtures passed 2026-07-30; exact shared-fixture and live pre-production verification remain pending.

## Purpose

This contract lets Bridge import canonical event registration and attendance facts from Laravel Events while keeping operational RSVP editing in Events.

Bridge uses the data to:

- Resolve a dated Events record to a Bridge `Event` and `EventYear`.
- Match or review people and churches.
- Upsert registered or attended event participation.
- Show event facts on person and church timelines.
- Move a matched outreach campaign member to Registered.

Bridge does not use this contract to edit an RSVP, manage party members, operate lodging, or reconstruct the Events dashboard.

## Compatibility Direction

The current production Events integration exposes:

```text
GET /api/nw-bridge/events
GET /api/nw-bridge/events/{event_id}/snapshot
```

The approved deployment strategy is a coordinated v2 cutover. The Laravel replacement does not serve the legacy response shape; Bridge retains legacy mode until its reviewed configuration is switched to these versioned routes:

```text
GET /api/nw-bridge/v2/events
GET /api/nw-bridge/v2/events/{event_id}/snapshot
```

Bridge must not switch to v2 until its fixture tests and a live pre-production snapshot pass. Reviewed v2 imports are pinned to the v2 contract and snapshot digest so a configuration rollback cannot execute them through legacy routes.

## Authentication

- Events issues a dedicated service credential scoped to read Bridge export data.
- Bridge sends the credential in `X-API-KEY` unless both repositories approve a different frozen mechanism.
- Credentials are environment-specific and never appear in fixtures, logs, URLs, or repository files.
- Unauthorized requests return `401`; authenticated credentials without the required scope return `403`.

## General Conventions

- Content type is `application/json`.
- Dates use `YYYY-MM-DD`.
- Timestamps use ISO 8601 with an explicit offset or `Z`.
- Stable external identifiers are opaque strings and are never inferred from names.
- Deleted or cancelled records are represented explicitly; their disappearance from a later snapshot is not sufficient cancellation evidence.
- Arrays use `[]`, not `null`, when empty.
- Optional unknown scalar values may be `null`.
- Enum values use the stable keys in this document, not display labels.

## List Events

```http
GET /api/nw-bridge/v2/events?year=2026&updated_after=2026-07-01T00:00:00Z
```

Query parameters:

| Parameter | Required | Meaning |
| --- | --- | --- |
| `year` | No | Return events whose start date occurs in the year |
| `updated_after` | No | Return events changed after the timestamp |
| `cursor` | No | Opaque pagination cursor |
| `limit` | No | Page size within a documented maximum |

Example response:

```json
{
  "contract_version": "events-bridge-v2",
  "data": [
    {
      "id": "evt_01JOLDPATHS2026",
      "series_key": "old-paths",
      "name": "Old Paths Conference 2026",
      "starts_on": "2026-09-21",
      "ends_on": "2026-09-24",
      "status": "active",
      "updated_at": "2026-07-29T14:30:00Z"
    }
  ],
  "next_cursor": null
}
```

`series_key` is a stable provider-owned grouping hint. Bridge still owns its base `Event` mapping through external references and must not strip years from names when an explicit series mapping exists.

## Event Snapshot

```http
GET /api/nw-bridge/v2/events/evt_01JOLDPATHS2026/snapshot
```

Example response:

```json
{
  "contract_version": "events-bridge-v2",
  "generated_at": "2026-08-20T16:45:00Z",
  "event": {
    "id": "evt_01JOLDPATHS2026",
    "series_key": "old-paths",
    "name": "Old Paths Conference 2026",
    "starts_on": "2026-09-21",
    "ends_on": "2026-09-24",
    "status": "active",
    "updated_at": "2026-08-20T16:44:40Z"
  },
  "services": [
    {
      "id": "svc_01MONPM",
      "name": "Monday PM",
      "starts_at": "2026-09-21T19:00:00-05:00",
      "ends_at": "2026-09-21T21:00:00-05:00",
      "location": "Northwest Bible Baptist Church",
      "active": true,
      "updated_at": "2026-07-29T14:30:00Z"
    }
  ],
  "registrations": [
    {
      "id": "reg_01PARTY",
      "status": "active",
      "submitted_at": "2026-08-14T20:13:18Z",
      "cancelled_at": null,
      "updated_at": "2026-08-14T20:13:18Z",
      "contact": {
        "person_id": "per_01CONTACT",
        "first_name": "John",
        "last_name": "Smith",
        "email": "john@example.test",
        "phone": "+18475550100",
        "is_attending": true,
        "ministry_role": "pastor"
      },
      "church_or_ministry": {
        "id": "chr_01EXAMPLE",
        "name": "Example Baptist Church",
        "city": "Example",
        "state": "IL"
      },
      "service_ids": [
        "svc_01MONPM"
      ],
      "party_members": [
        {
          "id": "mem_01CONTACT",
          "person_id": "per_01CONTACT",
          "first_name": "John",
          "last_name": "Smith",
          "email": "john@example.test",
          "phone": "+18475550100",
          "gender": "male",
          "age_at_event": null,
          "age_category": "adult",
          "registration_status": "registered",
          "checked_in_at": null,
          "updated_at": "2026-08-14T20:13:18Z"
        },
        {
          "id": "mem_01CHILD",
          "person_id": "per_01CHILD",
          "first_name": "Jane",
          "last_name": "Smith",
          "email": null,
          "phone": null,
          "gender": "female",
          "age_at_event": 12,
          "age_category": "child",
          "registration_status": "registered",
          "checked_in_at": null,
          "updated_at": "2026-08-14T20:13:18Z"
        }
      ],
      "lodging": {
        "requested": true,
        "program": "alumni_ministry_guaranteed",
        "integration_status": "submitted"
      },
      "management_url": "https://events.example.test/manage/registrations/reg_01PARTY"
    }
  ],
  "next_cursor": null
}
```

Production fixtures must use synthetic identities and reserved domains such as `example.test`.

Registration contact and party-member `phone` values are singular, untyped source contact numbers. Bridge may use them for identity matching against any personal phone slot, but it preserves newly imported values as unclassified rather than assuming they are mobile. Church numbers remain owned by Bridge church records and are not inferred from this field.

## Required Event Fields

| Field | Required | Notes |
| --- | --- | --- |
| `event.id` | Yes | Stable Events identifier |
| `event.series_key` | Yes | Stable annual-series grouping key |
| `event.name` | Yes | Display name |
| `event.starts_on` | Yes | Event start date |
| `event.ends_on` | Yes | Event end date |
| `event.status` | Yes | `draft`, `active`, `closed`, `archived`, or `cancelled` |
| `event.updated_at` | Yes | Provider update timestamp |

## Registration Semantics

Supported registration status values:

| Events value | Bridge behavior |
| --- | --- |
| `active` | Import active party members as registered unless they are checked in |
| `cancelled` | Record cancellation status/history for previously imported participation; do not delete facts |
| `archived` | Preserve existing participation; archival alone is not cancellation |
| `draft` | Do not import as registered |
| `pending` | Do not import unless the frozen contract later defines it as a valid RSVP |

Every registration requires:

- Stable `id`.
- Explicit `status`.
- Submitted, cancelled, and updated timestamps as applicable.
- Primary contact.
- Church/ministry object or `null`.
- Service IDs.
- Party members.

The primary contact may be a non-attending organizer. If `contact.is_attending` is true, exactly one party member must have the same stable person ID. Bridge must not create a duplicate attendee for the contact object.

`party_members[].id` is the stable registration-member identifier and `party_members[].person_id` is the stable Events person identifier. They are separate identities: Bridge uses the member ID for participation idempotency and the person ID for identity resolution. A party member whose Events identity has not yet been consolidated may have a `null` `person_id`; Bridge routes that identity through review and still retains the member ID in the review source data.

`management_url` is optional and, when present, must be an authorized staff URL for the registration. Bridge may retain it as external-reference metadata but must not infer it from the registration ID.

## Party Member Semantics

Supported `registration_status` values:

- `registered`
- `cancelled`
- `attended`
- `no_show`

Rules:

- `checked_in_at` makes the canonical participation state `attended` even if the exported registration status still says `registered`.
- `status_changed_at` is required whenever `registration_status` is `cancelled`, `attended`, or `no_show`; it is the semantic occurrence time for that status fact. `updated_at` remains synchronization metadata and is not a substitute for a missing status occurrence time.
- Cancellation is preserved as a status fact and never hard-deletes Bridge attendance history.
- `age_at_event` is required for participants age 18 and younger when known from the RSVP.
- `age_category` uses `baby`, `child`, `teen`, or `adult`.
- Bridge may import identity demographics under its normal source-precedence rules, but must not overwrite higher-confidence identity data silently.

## Service Semantics

Service selection is registration-level and applies to every active party member in the initial implementation. Bridge may retain service IDs in source metadata, but service-level operational reporting remains owned by Events.

Bridge must not create one event attendance row per service. One party member has one participation row for the dated event occurrence.

Bridge does not create a separate church-only attendance row for a registration. Church participation views are projections from person participation with church context; the legacy v1 consumer's aggregate church rows are compatibility data and are not part of v2.

## Lodging Data Boundary

Bridge receives only:

- Whether lodging was requested.
- Lodging program key.
- Coarse integration status.

Bridge does not receive:

- Special lodging needs.
- Requested room count.
- Requested nights.
- Room numbers.
- Hotel placement.
- Eligibility review notes.
- Waitlist position.

The person or campaign UI may link to the Events registration, which in turn links authorized staff to Maverick.

## Identity Resolution

Bridge resolution order:

1. Existing Events external reference for the provider ID.
2. Approved import-review decision.
3. Conservative exact matching using normalized identity fields and church context.
4. Review queue for ambiguity or possible new-person creation.

Bridge must not merge or create people solely from fuzzy name similarity.

Church resolution order:

1. Existing Events external reference.
2. Normalized name, city, and state signature when unambiguous.
3. Review when ambiguous.

## Idempotency And History

- Bridge upserts event years, registrations/attendance, people, churches, and external references using provider IDs.
- Re-importing the same snapshot must not duplicate attendance or status history.
- Registered participation may upgrade to attended.
- A later cancellation records a cancellation fact; it does not erase the earlier registration fact.
- Repeated delivery of the same status and occurrence timestamp must not create repeated timeline events.
- Source timestamps are used for event facts; import time is retained separately as synchronization metadata.

Bridge maps date-only `event.starts_on` and `event.ends_on` values to the dated occurrence without inventing service times. Its timestamp columns use the start of the corresponding date in the configured campus timezone as a compatibility projection; service timestamps remain authoritative for service operations in Events.

## Campaign Conversion

Bridge may move a campaign member to Registered only when:

- The campaign is linked to the imported Bridge event year.
- The registration is active.
- The registration contact or an attending party member resolves unambiguously to that campaign member's person.

The stage change records:

- Source `events_nwbbc`.
- Events registration ID.
- Events person ID used for matching.
- Registration timestamp.
- Import run ID.

An Events cancellation does not automatically infer Verbal no. It records cancellation and follows the campaign policy approved during implementation.

## Pagination And Incremental Sync

- Large snapshots may paginate registrations with an opaque `next_cursor`.
- The `generated_at` value remains stable across pages of one logical snapshot when practical.
- Bridge follows cursors until exhausted before marking an import run complete.
- `updated_after` is an optimization, not a deletion detector. Periodic full reconciliation remains required.

## Errors

| HTTP status | Meaning |
| --- | --- |
| `200` | Successful response |
| `400` | Invalid query or cursor |
| `401` | Missing or invalid credential |
| `403` | Credential lacks scope |
| `404` | Event not found |
| `409` | Snapshot cannot currently be generated consistently |
| `429` | Rate limited; include `Retry-After` |
| `500`/`503` | Temporary provider failure; Bridge retries safely |

Error body:

```json
{
  "error": {
    "code": "snapshot_unavailable",
    "message": "The event snapshot is temporarily unavailable.",
    "request_id": "req_01EXAMPLE"
  }
}
```

## Required Contract Tests

Both repositories keep equivalent synthetic fixtures covering:

- Active registration with attending contact.
- Non-attending organizer without duplicate party member.
- Adults, teens, children, and babies.
- Whole-party multiple-service selection.
- Registration cancellation after prior import.
- Party-member cancellation.
- Registered-to-attended transition.
- Repeated identical import.
- Existing person resolved by external reference.
- Ambiguous person routed to review.
- Church matching and review.
- Campaign member conversion to Registered.
- Lodging field allow-list that excludes sensitive details.
- Pagination and retry behavior.
- Invalid enum rejected rather than silently misinterpreted.

## Events Provider Implementation Evidence

The Events Draft v1 provider implements the documented v2 routes with hashed, scoped `X-API-KEY` authentication; opaque identifiers; stable cached snapshot pagination; explicit cancellation and attendance facts; and an exact lodging allow-list. Events and Bridge now use the same checked-in fixture byte-for-byte, including service `location`/`updated_at`, separate registration-member/person IDs, demographics, management URL, and lodging allow-list. Bridge preserves attended history when a later cancellation becomes the current projection and never infers Verbal no. Existing imported registrations still require complete semantic identifiers, contact-attendance state, status timestamps, demographics, and service mappings before the provider can guarantee a non-`409` snapshot; Old Paths avoids that issue by using a new clean event.

## Freeze Checklist

- [x] Provider and consumer agree on v2 route naming.
- [x] Coordinated v2 cutover strategy is approved; Bridge retains legacy mode until the switch.
- [x] Event, registration, person, church, and service identifier semantics are implemented consistently.
- [x] Provider confirms separate registration-member and person identifiers, nullable unresolved person IDs, and semantic status timestamps.
- [x] Provider confirms date-only event mapping and optional authorized `management_url` behavior.
- [ ] Registration and participation status mappings are approved.
- [ ] Contact-attendee duplication rule is approved.
- [ ] Campaign cancellation behavior is approved.
- [x] Synthetic consumer fixtures pass in Bridge.
- [x] Provider response tests pass in Events.
- [x] Provider and consumer checked-in fixture is byte-identical and passes both suites.
- [x] Local DDEV list, paginated snapshot, and repeated-import exchange passes.
- [ ] Pre-production live-safe HTTP exchange passes.
- [ ] Contract status is changed to Frozen v1 here and in `STATUS.md`.
