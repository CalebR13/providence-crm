# Old Paths And Volunteers Boundary

Status: Architecture approved; implementation pending

Boundary version: Proposed v1

Canonical architecture: [Old Paths application ownership](../ARCHITECTURE.md)

## Purpose

Staff may connect selected Old Paths program/planning records to Volunteers staffing
work through manually curated stable links. A later capability may let Old Paths
read privacy-safe coarse coverage for those links. V1 does not define bidirectional
messaging, automatic link synchronization, or schedule mirroring.

## Ownership

Old Paths owns its annual event, attendee/guest program, planning responsibilities,
completion state, publication, and its local record of staffing links.

Volunteers owns its event, volunteer applications, staffing categories/slots,
assignments/responses, workforce agenda, and its local record of Old Paths links.

## Manual Stable Links

Authorized staff explicitly connect records using stable IDs and ordinary
authenticated management URLs. The applications may store:

```json
{
  "old_paths_event_id": "01K6...OLDPATHS",
  "old_paths_reference_type": "program_item",
  "old_paths_reference_id": "01K6...PROGRAM",
  "volunteers_event_id": "01K6...VOLUNTEERS",
  "volunteers_reference_type": "staffing_slot",
  "volunteers_reference_id": "01K6...SLOT",
  "management_url": "https://volunteers.example/admin/events/.../staffing/..."
}
```

- Names, titles, slugs, and dates cannot create links automatically.
- One record may link to multiple records in the other application.
- A Volunteers agenda item may have no Old Paths counterpart, such as setup,
  teardown, parking, or security work.
- An Old Paths program item or responsibility may have no staffing counterpart.
- Each application owns validation and audit of links entered in that application.
- A removed or broken link is shown for staff repair and does not delete or change
  the referenced record.
- Management URLs require normal destination authorization. Signed applicant or
  volunteer URLs are never stored or exchanged.
- V1 needs no integration credential, outbox, message ID, receipt callback, retry
  worker, or cross-application reconciliation ledger.

## Planning Semantics

Staffing state is supporting context only. Creating, filling, declining, or
cancelling staffing work does not complete, reopen, cancel, or edit an Old Paths
program item or planning responsibility. Old Paths planning state likewise does not
assign or cancel volunteers.

## Optional Later Read-Only Coverage

If a concrete operational need is approved, Volunteers may expose a scoped read-only
lookup keyed by stable Volunteers event/reference ID. Old Paths would poll the
endpoint for a linked record; Volunteers would not push updates.

A response may include only:

```json
{
  "reference_id": "01K6...SLOT",
  "revision": 8,
  "staffing_minimum": 8,
  "accepted": 6,
  "pending": 1,
  "standby": 1,
  "open_positions": 2,
  "observed_at": "2027-09-19T15:09:58Z",
  "management_url": "https://volunteers.example/admin/events/.../staffing/..."
}
```

The optional endpoint must exclude volunteer names, contact details, application
answers, private notes, declined-person history, and signed response links. Old
Paths displays the observation time and distinguishes current, stale, unavailable,
and not-configured states from zero coverage.

Read-only coverage would require a revocable read scope, request audit, privacy-safe
fixtures, and focused outage tests. It would not require a Volunteers outbox,
delivery message IDs, Old Paths receipts, or bidirectional reconciliation.

## Lifecycle

- Staff review manual links when either referenced record is archived or cancelled.
- Neither application silently cascades cancellation to the other.
- Historical links may remain read-only for audit when policy allows.
- Both applications continue operating when the other is unavailable.

## Explicitly Excluded

- Automatic staffing-context messages from Old Paths.
- Link or coverage push messages from Volunteers.
- Whole schedule or agenda mirroring.
- Volunteer identities, contact details, applications, notes, or private responses.
- Shared personal or signed links.
- Old Paths attendee registrations, guest profiles, lodging, or attendance.
- Automatic planning completion or staffing assignment.
