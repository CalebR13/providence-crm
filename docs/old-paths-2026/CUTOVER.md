# Old Paths Rehearsal And Cutover Guide

Status: Architecture accepted; execution not authorized

Last updated: 2026-10-01

This guide governs the future activation of Bridge, Old Paths, and Volunteers
integration. It does not authorize deployment, production imports, database
cleanup, public traffic changes, or deletion of legacy data.

## Owners

Assign names and backups before rehearsal:

| Responsibility | Owner | Backup |
| --- | --- | --- |
| Cutover coordinator | Pending | Pending |
| Bridge deployment and integration | Pending | Pending |
| Old Paths deployment and public experience | Pending | Pending |
| Volunteers deployment and staffing links | Pending | Pending |
| Identity/contact review | Pending | Pending |
| Registration and hosting acceptance | Pending | Pending |
| Incident and rollback decision | Pending | Pending |

## Preconditions

Apply these checks to the capabilities included in the release, using the
[roadmap checkpoints](https://github.com/nbbc/oldpaths.nwbbc.com/issues/1).
Old Paths issue 29 delivers staffing links; optional coverage (Old Paths issue 34
and Volunteers issue 1) can be excluded, with coverage-specific checks recorded as
deferred rather than passed. Optional delegate identity linking is issue 31.
Guest visit editing, personal schedules, and reusable-profile corrections are
issues 28, 33, and 32 respectively; track their readiness separately.

Existing focused test results can satisfy the corresponding contract scenarios
below when they still cover the release revision. Run an integrated outage/recovery
smoke test and the release regression checks, rather than repeating every failure
scenario on every device. Resolve affected failures before enabling that capability.
An independently released basic RSVP does not require live Bridge delivery.

### Architecture And Contracts

- [ ] The accepted ADR still describes all three implementations.
- [ ] Each required contract has approved provider and consumer fixtures.
- [ ] The target Old Paths event maps explicitly to the correct Bridge
      `EventYear` and Volunteers event.
- [ ] Event dates, location, and mapping revisions agree.
- [ ] Credential scopes, rotation, revocation, and audit are verified.
- [ ] Logs and monitoring redact credentials and unnecessary guest details.

### Bridge

- [ ] Reusable guest profiles and family visibility rules are implemented.
- [ ] Speaker lifecycle distinguishes intent, delivery, response, confirmation,
      decline, withdrawal, and cancellation.
- [ ] Annual speaker assignment history survives projection changes.
- [ ] Person merge redirects and deletion tombstones are available to Old Paths.
- [ ] Reviewed contact creation is available for eligible delegates and staff.
- [ ] Speaker handoff and profile-correction review pass focused tests.
- [ ] Registration and group-evidence receipts preserve their honest semantics.

### Old Paths

- [ ] Annual participants support additive roles and optional Bridge links.
- [ ] Registration parties have one canonical membership path.
- [ ] The organizer is distinct from attending members.
- [ ] Lodging and travel can identify member subsets.
- [ ] Event closeout and append-only archive correction are enforced.
- [ ] Speaker snapshots, publication, and withdrawal behavior pass acceptance.
- [ ] The outbound outbox, retries, terminal failures, and reconciliation are
      visible to staff.
- [ ] Public landing, RSVP, secure updates, and guest portal pass desktop and
      mobile acceptance.
- [ ] Group observations retain retractions and never assert named attendance.

### Volunteers

- [ ] The Volunteers event maps explicitly to the same occurrence.
- [ ] Staffing work can reference selected Old Paths program or responsibility
      records through stable IDs.
- [ ] Management URLs require normal authenticated staff access.
- [ ] Coverage responses exclude names, contact details, applications, notes, and
      signed response URLs.
- [ ] Staffing changes do not complete or cancel Old Paths planning records.
- [ ] Volunteers can continue operating while Old Paths is unavailable.

### Legacy Retirement

- [ ] Staff confirms no active workflow depends on Coda import or synchronization.
- [ ] Staff confirms Laravel Events is not receiving canonical Old Paths RSVPs.
- [ ] The public ProcessWire path has an approved transition to Old Paths.
- [ ] Retired credentials, jobs, commands, and configuration have a separately
      reviewed removal plan.
- [ ] Historical records have an approved retention and access policy.

Legacy code or data must not be deleted merely because these checks pass. Removal
requires its own reviewed change and, where applicable, production authorization.

## Contract Rehearsal

Use synthetic identities in non-production and exercise at least:

1. Explicit event mapping and rejection of a same-year unmapped event.
2. Confirmed returning-speaker handoff with reusable profile revision.
3. Early speaker handoff followed by withdrawal.
4. Old Paths publication approval and immediate unpublication after withdrawal.
5. Accepted reusable-profile correction and stale conflicting proposal.
6. Reviewed delegate link without creating contacts for ordinary attendees.
7. Non-attending organizer with separately linked attending member.
8. Partial mixed linked/unlinked party and mixed-party lodging subset.
9. Registration cancellation with retained prior facts.
10. One group observation for a multi-person party with no named attendance.
11. Observation retraction after event closeout.
12. Exact message replay and same-key/different-body conflict.
13. Out-of-order aggregate revision.
14. Credential rotation without duplicate business facts.
15. Person merge chain and annual identity collision review.
16. Bridge outage during RSVP and later outbox recovery.
17. Volunteers staffing link and coarse coverage update.
18. Volunteers outage showing stale/unavailable coverage rather than zero.

Record request IDs, stable synthetic IDs, revisions, receipts, timings, failures,
and responsible owners. Do not put guest personal information or credentials in
this document.

## Annual Operations Rehearsal

After contract rehearsal passes:

1. Create or select the Bridge event series and annual `EventYear`.
2. Review and map the Old Paths and Volunteers events.
3. Hand off representative speakers and approve one annual publication snapshot.
4. Publish a non-production landing page and submit representative RSVP parties.
5. Exercise hosting, travel, member-subset lodging, attendee schedules, secure
   guest access, and cancellation.
6. Link representative Old Paths responsibilities/program items to Volunteers
   staffing work and verify coverage semantics.
7. Record and retract group-seen evidence.
8. Close the event and verify ordinary editing is read-only.
9. Submit an authorized archived correction and reconcile all receipts.
10. Simulate each remote application being unavailable, then recover by replay.

Fix defects in the owning repository and repeat failed scenarios. Do not waive an
ownership, identity, history, or recovery failure as an operational workaround.

## Production Cutover Sequence

The exact commands must follow each repository's deployment instructions.

1. Confirm named owners, backups, rollback authority, monitoring, and support
   channels are available.
2. Confirm normal backups and application rollback mechanisms are healthy.
3. Freeze contract versions and record approved fixture revisions.
4. Deploy inactive Bridge provider/consumer capabilities and verify scoped
   credentials with synthetic or approved staff test records.
5. Deploy inactive Old Paths integration capabilities and verify outbox and receipt
   dashboards.
6. Deploy Volunteers links and verify that missing coverage does not block Old
   Paths operations.
7. Map the production occurrences through the reviewed workflow.
8. Reconcile any approved existing annual speakers and registrations without
   automatic name matching or Coda import.
9. Run production-safe smoke scenarios with explicitly identified staff records.
10. Enable integration delivery while the public RSVP remains unlinked.
11. Reconcile Bridge, Old Paths, and Volunteers IDs and revisions.
12. Enable the Old Paths landing page and RSVP.
13. Change the public website path from the legacy page/form to Old Paths.
14. Confirm legacy public writes are unavailable or clearly noncanonical.
15. Monitor failures, registration counts, publication, guest access, and staffing
    links through the first operating window.

## Immediate Verification

- Public landing and RSVP load on desktop and mobile.
- Confirmation and secure-update links are scoped and revocable.
- One submission creates one party with the correct organizer/member distinction.
- Ordinary attendees do not create Bridge contacts.
- Speaker snapshots show the approved revision and withdraw correctly.
- Hosting, travel, lodging subsets, and schedules remain available during a Bridge
  outage.
- Registration and observation delivery retries are visible and idempotent.
- Group evidence appears only as party-level evidence in Bridge.
- Volunteers coverage is current, privacy-safe, and separate from planning status.
- No canonical Old Paths write is made only to Coda, Laravel Events, or ProcessWire.

Record the cutover timestamp, first successful IDs and revisions, receipt totals,
failed-delivery totals, and incidents without recording guest details.

## Reconciliation

During the initial operating period compare:

| Fact | Canonical source | Consumer check |
| --- | --- | --- |
| Event dates and location | Bridge `EventYear` | Old Paths and Volunteers mapping revisions |
| Speaker assignment/profile revision | Bridge | Old Paths handoff receipt and snapshot revision |
| Public speaker publication | Old Paths | Public response and retained approval record |
| Registration parties/members | Old Paths | Bridge linked facts only |
| Group observations/retractions | Old Paths | Bridge party-level evidence receipts |
| Planning responsibilities | Old Paths | No automatic staffing-derived completion |
| Staffing assignments/responses | Volunteers | Old Paths coarse coverage revision |

Differences are resolved through replay, explicit correction, or reviewed identity
mapping. Do not repair discrepancies by editing another system's owned fields.

## Rollback

### Integration Delivery

- Disable the affected credential or delivery worker without deleting queued
  messages or receipts.
- Continue valid local operations in the owning application.
- Preserve message IDs and revisions for later replay.
- Correct mappings or implementation defects, then reconcile before re-enabling.

### Public Intake

- If Old Paths cannot safely accept RSVPs, disable new intake with an explicit
  public status and support path.
- Do not reopen Coda, Laravel Events, or a legacy ProcessWire form as a second
  writable canonical source without a separately approved incident decision and
  reconciliation plan.
- Existing Old Paths records remain canonical and are not re-entered elsewhere.

### Publication Or Guest Access

- Unpublish affected content or revoke compromised guest tokens without deleting
  annual snapshots or audit history.
- Restore from the last approved snapshot only after checking assignment status and
  profile revision.

## Acceptance Record

Complete after an authorized production cutover:

- Cutover date/time: Pending
- Contract versions: Pending
- Named owners: Pending
- First successful handoff message: Pending
- First successful registration receipt: Pending
- First successful group-evidence receipt: Pending
- First successful staffing link: Pending
- Reconciliation summary: Pending
- Incidents and resolution: Pending
