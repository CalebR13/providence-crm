# Bridge To Old Paths Contract

Status: Architecture approved; implementation pending

Contract version: Proposed v1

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

### Projection Rules

- V1 exports only confirmed assignments and explicit withdrawals of assignments
  previously available to Old Paths.
- Prospect, invitation-approved, invitation-sent, accepted-but-unconfirmed, and
  response-pending workflow states remain internal to Bridge.
- `status` is `confirmed` or `withdrawn`. A withdrawn item includes the stable
  assignment/person IDs, assignment revision, effective time, and optional coarse
  reason code; it may omit reusable profile fields.
- Each item is the complete represented projection for one assignment revision.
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
| Expired/invalid cursor | `409` | `feed_revision_expired` |
| Missing scope | `403` | `insufficient_scope` |
| Invalid request | `422` | `validation_failed` |
| Temporary failure | `503` | `temporarily_unavailable` |

Every response includes a request ID. Staff retries a failed read/import from a new
complete feed revision or from a still-valid cursor. Recovery never creates an
occurrence or identity link from mutable labels.

## Explicitly Excluded

- Campaign members and unconfirmed speaker workflow states.
- Calling notes, outcomes, and broad relationship history.
- Whole households by default.
- Webhooks, Bridge speaker outbox delivery, receipt callbacks, or message replay.
- Old Paths publication, schedule, hosting, travel, lodging, or registration writes.
- Shared database access or synchronous public rendering from Bridge.
