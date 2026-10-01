# Old Paths And Volunteers Contract

Status: Architecture approved; implementation pending

Contract version: Proposed v1

Providers and consumers: Old Paths and Volunteers, each for its owned fields

Canonical architecture: [Old Paths application ownership](../ARCHITECTURE.md)

## Purpose

This contract links attendee-facing Old Paths program and planning records to
Volunteers staffing work, then returns coarse coverage status. It does not copy
volunteer applications into Old Paths, turn staffing into planning completion, or
make Volunteers canonical for the attendee and guest program.

## Ownership

Old Paths owns:

- Annual Old Paths event identity and its Bridge `EventYear` mapping.
- Attendee-facing and guest-facing program items.
- Planning responsibilities and completion.
- Public and guest schedule publication.
- Links to related staffing work.

Volunteers owns:

- Its event and explicit occurrence mapping.
- Volunteer applications and event participation.
- Staffing categories, slots, assignments, responses, and shortages.
- Workforce-facing operational agenda items.
- Public volunteer application and staff management URLs.

## Event Mapping

Both applications store stable references to the same Bridge `EventYear` and an
explicit Old Paths-to-Volunteers event mapping. Names, slugs, and dates cannot
create the mapping automatically.

```json
{
  "schema": "old-paths-volunteers.event-mapping.v1",
  "message_id": "67a5e4b2-c2aa-40be-96a3-a856f716837b",
  "aggregate_id": "01K6...MAPPING",
  "aggregate_revision": 2,
  "occurred_at": "2026-10-15T15:00:00Z",
  "bridge_event_year_id": "01K6...BRIDGE",
  "old_paths_event_id": "01K6...OLDPATHS",
  "volunteers_event_id": "01K6...VOLUNTEERS"
}
```

## Old Paths Staffing Context

Old Paths may send selected program or responsibility references that need
staffing. This is a narrow projection, not its full schedule or planning record.

```json
{
  "schema": "old-paths-volunteers.staffing-context.v1",
  "message_id": "e7008707-06ee-44d3-8aaa-a823182a89b7",
  "aggregate_id": "01K6...PROGRAM",
  "aggregate_revision": 5,
  "occurred_at": "2027-05-10T13:00:00Z",
  "bridge_event_year_id": "01K6...BRIDGE",
  "old_paths_event_id": "01K6...OLDPATHS",
  "volunteers_event_id": "01K6...VOLUNTEERS",
  "type": "staffing-context.updated",
  "data": {
    "kind": "program_item",
    "label": "Tuesday evening service",
    "starts_at": "2027-09-21T23:00:00Z",
    "ends_at": "2027-09-22T01:00:00Z",
    "location_label": "Auditorium",
    "old_paths_management_url": "https://old-paths.example/events/.../schedule/..."
  }
}
```

Volunteers may create or link multiple workforce agenda items and staffing slots to
one Old Paths reference. It owns their operational details and assignments.

An Old Paths reference may also be a planning responsibility with no attendee
program item. A Volunteers workforce agenda item may have no Old Paths reference,
such as setup, teardown, parking, or security work.

## Volunteers Link Projection

Volunteers returns stable links after staff intentionally connects staffing work:

```json
{
  "schema": "volunteers-old-paths.staffing-link.v1",
  "message_id": "a812244b-5ed0-4562-b983-d1874e7dab41",
  "aggregate_id": "01K6...LINK",
  "aggregate_revision": 3,
  "occurred_at": "2027-05-10T13:20:00Z",
  "old_paths_event_id": "01K6...OLDPATHS",
  "volunteers_event_id": "01K6...VOLUNTEERS",
  "type": "staffing-link.updated",
  "data": {
    "old_paths_reference_id": "01K6...PROGRAM",
    "volunteers_reference_ids": [
      "01K6...AGENDA",
      "01K6...SLOT"
    ],
    "management_url": "https://volunteers.example/admin/events/.../staffing/..."
  }
}
```

Management URLs require normal authenticated staff access. Signed applicant or
volunteer URLs are never exchanged.

## Staffing Coverage

Old Paths may request or receive a coarse summary:

```json
{
  "schema": "volunteers-old-paths.coverage.v1",
  "message_id": "fa310cf6-2864-4960-ac24-17a4e8d7424d",
  "aggregate_id": "01K6...COVERAGE",
  "aggregate_revision": 8,
  "occurred_at": "2027-09-19T15:10:00Z",
  "old_paths_event_id": "01K6...OLDPATHS",
  "volunteers_event_id": "01K6...VOLUNTEERS",
  "type": "coverage.updated",
  "data": {
    "old_paths_reference_id": "01K6...PROGRAM",
    "scope": "single_slot",
    "slot_id": "01K6...SLOT",
    "title": "Auditorium ushers",
    "staffing_minimum": 8,
    "accepted": 6,
    "pending": 1,
    "declined": 1,
    "standby": 1,
    "open_positions": 2,
    "observed_at": "2027-09-19T15:09:58Z",
    "management_url": "https://volunteers.example/admin/events/.../staffing/..."
  }
}
```

Coverage contains no volunteer names, phone numbers, emails, application answers,
private notes, or signed response links.

### Interpretation

- `staffing_minimum`: accepted non-standby positions Volunteers intends to fill.
- `accepted`: accepted, non-standby assignments.
- `pending`: active non-standby assignments awaiting a response.
- `declined`: declined responses retained for operational context.
- `standby`: active standby assignments, reported separately from the minimum.
- `open_positions`: Volunteers' current minimum shortfall. It is not necessarily a
  count of distinct people.
- `observed_at`: when Volunteers calculated the summary.

`scope` is `single_slot` or `parent_rollup`. A parent rollup includes a `children`
array containing each child slot's stable ID, title, counts, and observation time.
Its `open_positions` is the sum of child shift shortages and must be labeled open
positions, not unique volunteers needed. Unscheduled parent slots use the same
rule documented by Volunteers rather than inventing a title-based rollup.

Old Paths displays this as staffing information only. It does not automatically
complete, reopen, or cancel a planning responsibility from these counts.

## Lifecycle And Cancellation

- Cancelling an Old Paths program item sends an explicit context withdrawal.
- Volunteers identifies affected staffing work for staff review; it does not
  silently cancel assignments or messages.
- Cancelling staffing work updates coverage and sends an explicit link withdrawal.
- It does not cancel the Old Paths program item or planning responsibility.
- Archived corrections use higher revisions and retained history in both systems.

## Authorization

Separate revocable credentials use narrow scopes:

| Scope | Direction | Allows |
| --- | --- | --- |
| `volunteers:staffing-context:write` | Old Paths to Volunteers | Send selected event/program/responsibility context |
| `old-paths:staffing-links:write` | Volunteers to Old Paths | Send stable links and withdrawals |
| `old-paths:coverage:write` | Volunteers to Old Paths | Send coarse coverage summaries |
| `staffing:receipts:read` | Either | Inspect own delivery receipts |

Interactive URLs still enforce the destination application's normal staff
authorization. Integration credentials cannot be exchanged for a user session.

## Idempotency, Ordering, And Failure Recovery

- Each owner assigns stable aggregate IDs, monotonic revisions, and durable message
  IDs for its direction.
- Identical replay succeeds without duplicate links or coverage rows.
- Same message ID with a different body is a conflict.
- Older revisions cannot overwrite current state.
- Local saves and volunteer responses never depend synchronously on the other app.
- Terminal mapping or validation failures are staff-visible; transient failures
  retry with the same message ID.
- Reconciliation compares event mapping, stable references, highest revisions, and
  message receipts.
- During a Volunteers outage, Old Paths shows the last successful summary with its
  update time and an unavailable/stale state rather than reporting zero coverage.

## Explicitly Excluded

- Volunteer names, contact details, applications, notes, or private responses.
- Shared personal or signed links.
- Old Paths attendee registrations, guest profiles, lodging, or attendance.
- Automatic responsibility completion based on staffing.
- Automatic staffing assignment based on planning completion.
- Whole schedule or agenda mirroring.
