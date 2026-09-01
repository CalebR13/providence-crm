# Bridge to Maverick Churches API v1

Status: implementation contract, coordinated consumer rollout still required
Contract identifier: `bridge-maverick-academic-v1`

Bridge owns church and senior-pastor person records. This API gives Maverick read-only access without changing the existing academic-person v1 resource.

## Authentication and protocol

The base path is `/api/integrations/maverick/v1`. All church endpoints require the existing `academic_people.read` machine-credential scope and use the common `IntegrationApiResponse` envelope. Every response contains `contract_version` and `request_id`; clients should send a unique `X-Request-ID`.

`source_revision` is an opaque SHA-256 revision of the complete exposed church resource. Church and senior-pastor `id` values are stable public UUIDs. Database integer IDs are never exposed.

## Resource

The church resource has exactly these fields in this order:

- `type`: always `church`
- `id`: church `public_uuid`
- `source_revision`
- `name`, `phone`, `email`, `website`
- `address_street`, `address_city`, `address_state`, `address_zip`
- `senior_pastor`: `null` or exactly `id`, `first_name`, `last_name`, `email`, and `phone`
- `updated_at`: greatest timestamp from the church and linked senior-pastor person, in UTC ISO-8601 format

The revision covers all exposed fields. Consequently, changes to either church data or linked senior-pastor person data change `source_revision` and `updated_at`.

Church `phone` is the church's main organizational number. `senior_pastor.phone` is the pastor's preferred personal contact number, or a preserved unclassified legacy number; it is not a copy of the church number and does not guarantee a mobile type.

## List

`GET /churches` supports only:

- `updated_after=<ISO-8601 timestamp>`
- `per_page=1..100`; default `50`
- `cursor=<opaque cursor returned by Bridge>`
- `student_statuses[]=<status>`; optional, non-empty, distinct, and limited to `application_submitted`, `current_student`, `alumni`, `former_student`, or `unknown`

When `student_statuses` is present, a church is returned only when at least one person currently names it as their home church and has an academic profile with one of the selected statuses. Profile active/inactive state does not affect this filter. `unknown` includes null and unsupported source statuses, matching the academic-person endpoint. Multiple statuses use OR semantics.

`updated_after` is inclusive and normalized to UTC. Page one establishes `meta.pagination.snapshot_through`, a UTC upper bound for the effective resource timestamp. Consumers should use that value as `updated_after` for the next incremental request and deduplicate inclusive overlap by `id` plus `source_revision`.

Pagination is ordered by immutable Bridge church identity. Every page is restricted to resources whose church and linked senior-pastor timestamps are at or before the first page's `snapshot_through`. Changes after that bound are deferred to the next incremental request, preventing lower-ID changes between pages from being skipped. Follow `meta.pagination.next_cursor` while `has_more` is true. Cursors are signed and bind the snapshot bound plus normalized `updated_after`, `per_page`, and `student_statuses`; malformed, tampered, or filter-mismatched cursors return `422 invalid_cursor`. Unknown query parameters return `422 validation_failed`.

## Search

`GET /churches/search?q=<query>&limit=<1..20>` searches the complete Bridge church directory and returns compact selection resources. `q` is required, trimmed, must contain 2-100 characters and searchable letters or numbers, and may normalize to at most 5 terms. `limit` is optional and defaults to `20`. Unknown query parameters and invalid values return `422 validation_failed`.

Each compact search resource has exactly:

- `id`: church public UUID
- `name`
- `city`, `state`, and `postal_code`
- `senior_pastor`: `null` or exactly `id`, `first_name`, and `last_name` for the current linked senior pastor

Search terms match only church name, city, state, postal code, or the current linked senior pastor's first or last name. A recognized US state code as the final term is an exact state filter; a state-only query is supported, including churches without a linked senior pastor. Other two-letter terms remain ordinary search terms. Multi-term searches require every non-state term to match. Results are ordered by church name and then immutable Bridge church identity. Search is intentionally independent of academic-person status and includes churches with no academic population.

The search projection excludes church and pastor email, phone, street address, website, legacy pastor text, and revisions. After selection, consumers use `GET /churches/{public_uuid}` to retrieve the full import projection.

This endpoint is bounded and does not paginate. It is separate from `GET /churches` so search parameters do not alter that endpoint's signed cursor contract.

Bridge currently has no credential-keyed rate-limiter convention; its existing fixed throttles are for interactive authentication routes and are not suitable for this machine endpoint. Until an integration-wide credential limiter is established, query length, normalized terms, and result count are strictly capped as described above.

## Staff-assisted church creation

When Maverick search does not find a church, it may send an authenticated staff user to Bridge's existing `GET /churches/create` page with these query parameters:

- `source=maverick`
- `state=<opaque correlation value>`; required, preserved without interpretation, and limited to 2048 characters
- `name=<optional church name>`; used only to prefill the church name field

Bridge preserves `source` and `state` through form validation using only the validated current request flow; integration state is never recovered from session-global old input. Invalid integration entry URLs return `422` and never redirect from `Referer`. After a successful create, Bridge redirects to the fixed `MAVERICK_CHURCH_CREATED_CALLBACK_URL` configured by operators, adding `church_id=<Bridge public_uuid>` and the original `state` as RFC 3986-encoded query parameters. The configured callback must be an absolute HTTPS URL without its own query string or fragment. HTTP is accepted only when Bridge runs in `local` or `testing`. Bridge does not accept a callback or return URL from the request.

Before creating a Maverick-originated church, Bridge blocks an exact normalized name, city, and state match and asks staff to select the existing church instead. The exact-match check and create are serialized by a distributed cache lock keyed to that normalized identity so concurrent Maverick attempts cannot both pass the check. It does not silently merge or return a possible match. Name-only and incomplete-location similarities remain warnings for staff judgment rather than automatic identity decisions. Ordinary Bridge church creation does not use this lock or duplicate policy and retains its existing semantics.

If the callback is absent or invalid, Bridge fails before persistence. Requests without `source=maverick` retain the ordinary create-and-show behavior.

## Show

`GET /churches/{public_uuid}` returns one church and an `ETag` containing its `source_revision`. Unknown UUIDs return `404 church_not_found`.

The mirrored example fixtures are `tests/Fixtures/bridge-maverick-academic-v1/church.json` and `tests/Fixtures/bridge-maverick-academic-v1/church-search.json`.
