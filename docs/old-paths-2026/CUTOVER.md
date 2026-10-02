# Old Paths Capability Cutover Guide

Status: Architecture accepted; execution not authorized

Last updated: 2026-10-02

This guide governs future activation of Bridge, Old Paths, and Volunteers
capabilities. It does not authorize deployment, production imports, database pulls,
cleanup, public traffic changes, external messages, or deletion of legacy data.

## Principle

Cut over only the capability included in a release. Do not hold basic Old Paths
RSVP, manual staffing links, or the pull-based speaker import behind unrelated
integration work. Record excluded capabilities as not included, not as passed.

Each capability needs named provider/consumer owners, a rollback owner, approved
fixtures, focused verification, and a production activation decision. Reuse current
focused results when they still cover the release revision; do not rerun unrelated
suites merely to fill a universal checklist.

## Common Preconditions

- [ ] The accepted ADR and relevant contract match both implementations.
- [ ] Stable IDs and field ownership are explicit.
- [ ] Credentials, if needed, have narrow scopes, rotation/revocation, and audit.
- [ ] Logs and fixtures exclude credentials and unnecessary personal data.
- [ ] Local owned workflows continue during remote outage.
- [ ] Deployment and rollback follow each repository's operational instructions.
- [ ] Named owners approve capability activation and rollback.

## Capability 1: Integrated Occurrence Link

Applies when Old Paths will select and refresh a Bridge occurrence.

Acceptance:

- [ ] Bridge exposes only authorized integrated occurrences with stable IDs and
      revisions.
- [ ] Staff explicitly selects the intended occurrence; year/name/date do not link
      automatically.
- [ ] Old Paths prevents silent remapping and audits a reasoned remap.
- [ ] Date/location refresh preserves the prior operational snapshot and identifies
      the Bridge revision used.
- [ ] An unavailable Bridge leaves the existing local event usable.

Activation and rollback:

1. Deploy the read endpoint and inactive Old Paths selection workflow.
2. Verify one synthetic occurrence, then link the approved production occurrence.
3. Disable occurrence refresh/select access to roll back; retain the reviewed local
   link and snapshots unless staff explicitly corrects them.

## Capability 2: Pull-Based Speaker Feed/Import V1

Applies when Old Paths will import confirmed speakers from Bridge.

Acceptance:

- [ ] A complete feed revision covers confirmed, changed, and withdrawn assignments.
- [ ] Pagination cannot apply a partial feed as complete.
- [ ] Import preview and apply key by assignment/person IDs, never mutable labels.
- [ ] Identical and older revisions are idempotent; gaps are visible but safe because
      items are complete projections.
- [ ] Old Paths-owned roles, overrides, hosting, schedule, travel, lodging, and
      publication history survive refresh and withdrawal.
- [ ] Withdrawal removes public eligibility but retains private operational history.
- [ ] Import runs expose feed revision, cursor completion, outcomes, and sanitized
      errors without requiring Bridge receipt callbacks.

Rehearsal:

1. Link a synthetic occurrence.
2. Preview and apply one confirmed returning speaker.
3. Change a reusable profile field and apply the newer projection.
4. Withdraw the assignment and verify unpublication plus retained local history.
5. Interrupt a paginated read and verify no partial apply.
6. Repeat the complete import and verify no duplicate business change.

Activation and rollback:

Enable scheduled or manual pulls only after one reviewed production preview. To roll
back, disable pulls/import apply while retaining imported annual snapshots and import
evidence. Bridge delivery workers or outbound queues are not part of this capability.

## Capability 3: Old Paths Asynchronous Projections

Registration projections and profile-correction proposals may activate separately if
their scopes/workers are independently controllable. Bridge attendance and
group-observation delivery are deferred and are not part of this cutover.

Common asynchronous acceptance:

- [ ] The outbox is written transactionally with the owned local change.
- [ ] Exact replay, same-ID/different-body conflict, stale/out-of-order revision,
      credential rotation, terminal failure, and transient retry are verified.
- [ ] Old Paths saves locally during Bridge outage and later resumes delivery.
- [ ] Staff can inspect delivery/receipt state and retry after correcting a problem.
- [ ] Archived corrections retain original facts, actor, reason, and replacement
      reference.

Registration-specific acceptance:

- [ ] Each message contains counts, the complete approved linked
      `registration_members` set, and active/cancelled status.
- [ ] An empty linked-member list clears the current projection safely.
- [ ] Unlinked names/contact data and program selections are absent.
- [ ] Scalar registration contact snapshots neither create an organizer-person link
      nor imply attendance; only `registration_members` form the attendance roster.

Profile-correction acceptance:

- [ ] Only allowed reusable fields can be proposed.
- [ ] Bridge review is required; stale source revision never overwrites newer data.
- [ ] Private event-only details remain in Old Paths.

Activation and rollback:

1. Deploy consumers and producers inactive.
2. Verify scoped credentials and synthetic fixtures for the specific message type.
3. Enable one message type and reconcile its initial operating window before adding
   another.
4. To roll back, disable the affected worker/credential without deleting queued
   messages or receipts. Continue local operations, repair, then replay/reconcile.

## Capability 4: Manual Old Paths/Volunteers Links

Acceptance:

- [ ] Staff explicitly selects both stable records.
- [ ] Add/change/remove actions affect only the local link record.
- [ ] Destination management URLs require normal authenticated access.
- [ ] Broken, archived, or stale links remain visible for repair and do not block
      either application.
- [ ] Staffing state cannot mutate Old Paths planning completion.

No cross-application credential, outbox, delivery worker, or integrated outage test
is required. Rollback disables link editing/display while preserving owned Old Paths
and Volunteers records.

## Capability 5: Optional Read-Only Staffing Coverage

This capability is deferred until separately approved. If included later:

- [ ] Coverage is fetched by an existing stable manual link.
- [ ] Responses contain counts, revision/observation time, and authenticated
      management URL only.
- [ ] Responses exclude names, contact data, applications, notes, declined-person
      history, and signed links.
- [ ] Old Paths distinguishes stale, unavailable, and not-configured from zero.
- [ ] Coverage never mutates planning state.
- [ ] Volunteers remains usable while Old Paths is unavailable.

Rollback disables polling and shows unavailable/not configured; there are no queued
coverage messages or receipts to reconcile.

## Public Intake Cutover

Public Old Paths landing/RSVP activation is an Old Paths capability, not a prerequisite
or consequence of Bridge delivery.

Before changing public traffic:

- [ ] Desktop/mobile landing, RSVP, confirmation, secure updates, cancellation, and
      support paths pass acceptance.
- [ ] One submission creates one party with scalar contact snapshots and the correct
      `registration_members` roster.
- [ ] Ordinary attendees do not create Bridge contacts.
- [ ] No canonical write goes only to Coda, Laravel Events, or ProcessWire.
- [ ] Monitoring, support, backup, and rollback owners are available.

If Old Paths cannot safely accept RSVPs, disable new intake with an explicit public
status and support path. Do not reopen a retired form as a second writable canonical
source without a separately approved incident and reconciliation plan.

## Legacy Retirement

Retired Coda, Laravel Events, ProcessWire, or Maverick code, credentials, jobs, and
data are not removed as part of capability activation. Cleanup requires a separate
review of active dependencies, retention, data preservation, rollback, and production
authorization.

## Acceptance Record

Record per activated capability:

- Capability and contract version
- Activation date/time
- Named owners and rollback owner
- Approved fixture/release revision
- First successful stable IDs or request/message IDs as applicable
- Focused verification and reconciliation result
- Incidents, rollback, and resolution

Do not record credentials or guest/volunteer personal data.
