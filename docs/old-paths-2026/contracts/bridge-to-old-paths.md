# Bridge To Old Paths Contract

Status: Approved v1 wire contract; Bridge occurrence and speaker providers implemented

Contract version: v1

Provider: Bridge

Consumer: Old Paths

Canonical architecture: [Old Paths application ownership](../ARCHITECTURE.md)

## Purpose

Old Paths reads Bridge integrated occurrences and pulls a complete feed of confirmed
annual speaker projections for a selected occurrence. It imports reviewed snapshots
without replicating the Bridge CRM or giving Bridge control of Old Paths publication,
hosting, schedule, registration, travel, or lodging.

V1 is pull-based. Bridge does not push speaker messages or require Old Paths receipt
callbacks.

## Ownership

Bridge owns occurrence identity/dates/location, durable person and church IDs,
reusable speaker profiles, confirmation state, profile/assignment revisions, merges,
and withdrawals.

Old Paths owns its annual participant, annual roles, event-only overrides, import
approval, publication decision, schedule, hosting, travel, and lodging.

## Authorization

A revocable application credential has only the needed read scopes:

| Scope | Allows |
| --- | --- |
| `old-paths:occurrences:read` | List/read integrated occurrences and revisions |
| `old-paths:speakers:read` | Read the complete speaker feed and profile snapshots |
| `old-paths:identity-resolution:read` | Resolve authorized person merge redirects or tombstones |

Credentials do not grant interactive Bridge access. Audit records identify the
credential, scope, request ID, occurrence, and resource IDs without logging secrets
or profile payloads.

## Integrated Occurrences

Bridge exposes stable occurrences for staff selection:

```json
{
  "schema": "bridge-old-paths.occurrence.v1",
  "id": "01K6...BRIDGE",
  "revision": 4,
  "series": {
    "id": "01K6...SERIES",
    "name": "National Old Paths Conference"
  },
  "name": "National Old Paths Conference 2027",
  "starts_on": "2027-09-20",
  "ends_on": "2027-09-23",
  "timezone": "America/Chicago",
  "location": "Northwest Bible Baptist Church"
}
```

Old Paths stores the selected occurrence ID on its local event after explicit staff
review. Names, dates, years, and slugs cannot create or change the link. Remapping is
an authorized local action with a reason and audit record. A Bridge revision change
allows Old Paths to refresh its operational date/location snapshot after review.

There is no separate event-mapping message or aggregate.

## Speaker Feed

Old Paths requests the feed by integrated occurrence ID. Pagination, if needed, is
bound to one immutable `feed_revision`; following all cursors yields a complete
projection for that revision.

`GET /api/integrations/old-paths/v1/occurrences/{stableId}/speakers` requires
`old-paths:speakers:read`. The only permitted query parameters are `cursor` and
`per_page`. `per_page` is a positive integer with a default of `50` and maximum of
`100`. Every response uses the standard `bridge-old-paths-v1` envelope and returns
the effective request ID in both `X-Request-ID` and `request_id`:

```json
{
  "schema": "bridge-old-paths.speaker-feed.v1",
  "occurrence_id": "01K6...BRIDGE",
  "occurrence_revision": 4,
  "feed_revision": 12,
  "generated_at": "2026-10-15T15:02:11Z",
  "items": [
    {
      "assignment_id": "01K6...ASSIGNMENT",
      "assignment_revision": 7,
      "status": "confirmed",
      "person_id": "96c28e72-e537-4d6d-bae6-b35f91fdb27e",
      "roles": ["speaker"],
      "profile": {
        "revision": 12,
        "first_name": "Alex",
        "last_name": "Example",
        "title": "Pastor",
        "organization": "Example Baptist Church",
        "biography": "Approved reusable biography.",
        "headshot_asset_id": "01K6...ASSET",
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
  ],
  "next_cursor": null
}
```

The example is synthetic. Production URLs, credentials, and personal data are not
fixtures.

### Speaker Feed Fields

| Field | Type and nullability | Meaning |
| --- | --- | --- |
| `schema` | required string | Always `bridge-old-paths.speaker-feed.v1` |
| `occurrence_id` | required UUID | Stable integrated occurrence ID from the route |
| `occurrence_revision` | required integer, minimum 1 | Occurrence projection revision captured by this feed |
| `feed_revision` | required integer, minimum 1 | Durable revision of the complete represented feed |
| `generated_at` | required UTC date-time | Time this immutable feed revision was stored |
| `items` | required array | This page of complete assignment projections |
| `next_cursor` | nullable string | Opaque cursor for the next page; `null` completes the feed |
| `assignment_id` | required UUID | Stable Bridge assignment identity |
| `assignment_revision` | required integer, minimum 1 | Monotonic revision of the complete assignment projection |
| `status` | required enum | `confirmed` or `withdrawn` |
| `person_id` | required UUID | Stable Bridge person identity |
| `roles` | required array of strings | V1 is exactly `["speaker"]` |
| `profile` | required object for confirmed; omitted for withdrawn | Complete reusable profile snapshot |
| `profile.revision` | required integer for confirmed | Revision of this complete profile projection; in v1 it equals `assignment_revision` |
| `profile.first_name` | required string | First name |
| `profile.last_name` | required string | Last name |
| `profile.title` | required nullable string | `null` in v1 because Bridge has no stable title mapping |
| `profile.organization` | required nullable string | Current home church name when available |
| `profile.biography` | required nullable string | Approved guest-speaker biography when available |
| `profile.headshot_asset_id` | required nullable string | `null` in v1 because the current path is not a stable asset identity |
| `profile.email` | required nullable email string | Operational email when available |
| `profile.phone` | required nullable string | Preferred operational phone when available |
| `profile.preferences` | required object | Contains nullable `shirt_size` and nullable `snack_notes` |
| `contact_restrictions` | required object for confirmed | Required booleans `email_operational` and `sms_operational` |
| `withdrawn_at` | required UTC date-time for withdrawn | Time the explicit withdrawal projection was recorded |
| `withdrawal_reason` | optional string for withdrawn | Coarse workflow reason such as `cancelled`, `declined`, or `removed` |

Fields not listed above are not part of v1. In particular, assignment notes, CRM
notes, addresses, household data, source paths, and private asset paths are never
included.

The approved synthetic complete-feed fixture is mirrored at
`tests/Fixtures/bridge-old-paths-speaker-feed-v1/feed.json` in both Bridge and Old
Paths. It contains two pages and covers a newly confirmed assignment, a changed
confirmed assignment, and an explicit withdrawal. Its cursor is a non-production
placeholder rather than a reusable credential or signed production value.

### Cursor Rules

The cursor is opaque and authenticated. It binds the occurrence UUID, immutable
feed revision, next item position, page size, and a 15-minute expiry. A cursor read
loads the already stored header and items for that feed revision; a newer source or
feed revision does not alter pages still being read. Malformed, tampered, expired,
cross-occurrence, cross-feed, and page-size-mismatched cursors all return HTTP `409`
with `feed_revision_expired`. Old Paths restarts from page one after that response.

### Projection Rules

- V1 exports only confirmed assignments and explicit withdrawals of assignments
  previously available to Old Paths.
- Prospect, invitation-approved, invitation-sent, accepted-but-unconfirmed, and
  response-pending workflow states remain internal to Bridge.
- `status` is `confirmed` or `withdrawn`. A withdrawn item includes the stable
  assignment/person IDs, assignment revision, effective time, and optional coarse
  reason code; it may omit reusable profile fields.
- Each item is the complete represented projection for one assignment revision.
- `assignment_revision` advances only when that complete represented projection
  changes. An identical read does not advance either assignment or feed revision.
- `feed_revision` advances when the complete ordered projection or represented
  occurrence revision changes. Stored feed headers and items are immutable.
- A complete feed contains every current confirmed projection plus retained
  withdrawals required for an Old Paths import to update an earlier assignment.
- Old Paths must not interpret a missing item as a withdrawal unless the contract
  later defines a reviewed retention/checkpoint rule that makes absence conclusive.
- Profile fields are limited to annual operational need. Private household data,
  calling history, campaign notes, and unrelated CRM fields are excluded.
- Asset download URLs, if used, are short-lived. Old Paths stores an approved annual
  asset rather than hotlinking a private Bridge path.

## Import Behavior

- Staff selects the linked occurrence and previews the feed before first apply.
- Old Paths keys imports by `assignment_id`, never name, email, date, or list order.
- An identical or older assignment revision makes no duplicate business change.
- A newer complete item replaces only Bridge-owned fields in the current annual
  projection. Old Paths-owned roles, event overrides, hosting, schedule, travel,
  lodging, and publication history remain intact.
- A revision gap is allowed because each item is complete, but the import run records
  it for review.
- Import runs record occurrence/feed revision, cursor completion, item outcomes, and
  sanitized errors. They do not need provider message IDs or Bridge receipt calls.
- A partial or failed paginated read cannot be applied as a complete feed.
- Bridge downtime leaves the last approved Old Paths snapshot available.
- Bridge audits each page with credential, scope, request ID, occurrence UUID, feed
  revision, and returned assignment/person UUIDs. Audit rows contain no cursor,
  credential secret, contact value, profile payload, or notes.

## Withdrawal And Publication

A withdrawn assignment becomes ineligible for new or continued public publication.
Old Paths unpublishes it and flags affected operational work for review while
retaining the private annual snapshot, schedule, hosting, travel, lodging, messages,
and audit history.

## Merge And Tombstone Resolution

An authorized resolution request for a person UUID returns `active`, `merged` with
a survivor UUID, `deleted` with minimum required handling, or `unknown`. Old Paths
updates current links after a merge but retains the original UUID and annual display
snapshot on historical facts. If two annual participants resolve to one survivor,
Old Paths opens review rather than merging them automatically.

## Errors And Recovery

| Result | HTTP | Code |
| --- | --- | --- |
| Success | `200` | `ok` |
| Unknown occurrence | `404` | `occurrence_not_found` |
| Malformed/tampered/expired/cross-boundary cursor | `409` | `feed_revision_expired` |
| Missing scope | `403` | `insufficient_scope` |
| Invalid request | `422` | `validation_failed` |
| Temporary failure | `503` | `temporarily_unavailable` |

Every response includes a request ID. Staff retries a failed read/import from a new
complete feed revision or from a still-valid cursor. Recovery never creates an
occurrence or identity link from mutable labels.

Feed-generation exceptions return only the sanitized HTTP `503`
`temporarily_unavailable` error. Internal exception messages and payload values are
not returned or audited.

## Explicitly Excluded

- Campaign members and unconfirmed speaker workflow states.
- Calling notes, outcomes, and broad relationship history.
- Whole households by default.
- Webhooks, Bridge speaker outbox delivery, receipt callbacks, or message replay.
- Old Paths publication, schedule, hosting, travel, lodging, or registration writes.
- Shared database access or synchronous public rendering from Bridge.
