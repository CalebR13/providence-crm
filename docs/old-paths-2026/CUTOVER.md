# Old Paths 2026 Cutover Runbook

Status: Draft
Last updated: 2026-07-30

This runbook governs the transition from the ProcessWire email/FormBuilder and Coda workflow to Bridge campaigns, Laravel Events RSVP, and PBC Maverick lodging fulfillment.

Do not execute production cutover until the contracts are frozen and every precondition is signed off. Repository-specific deployment instructions remain authoritative. In particular, do not run `ddev deploy` in Bridge unless a production deployment is explicitly authorized and the repository deployment requirements are satisfied.

## Owners

Assign named owners before rehearsal:

| Responsibility | Owner | Backup |
| --- | --- | --- |
| Cutover coordinator | Pending | Pending |
| Bridge deployment and import | Pending | Pending |
| Events deployment and RSVP | Pending | Pending |
| Maverick deployment and lodging | Pending | Pending |
| NWBBC website switch | Pending | Pending |
| Coda reconciliation | Pending | Pending |
| Staff acceptance | Pending | Pending |
| Incident/rollback decision | Pending | Pending |

## Preconditions

### Contracts And Security

- [ ] Events-to-Bridge contract is Frozen v1.
- [ ] Events-to-Maverick contract is Frozen v1.
- [ ] Synthetic contract fixtures pass in every provider and consumer.
- [x] The exposed Coda token has been rotated.
- [ ] Production service credentials are stored outside repositories.
- [ ] Events-to-Bridge credential has read-only export scope.
- [ ] Events-to-Maverick credential has only approved lodging scopes.
- [ ] Logs and error reporting redact tokens and sensitive lodging fields.

### Bridge

- [ ] Campaign schema and UI are deployed.
- [ ] Old Paths 2026 campaign is linked to the correct Bridge `EventYear`.
- [ ] Campaign stages and assignment permissions are configured.
- [ ] Coda importer dry-run completes with approved totals.
- [ ] Ambiguous identity review workflow is staffed.
- [ ] Events import succeeds against pre-production/live-safe fixtures.
- [ ] Registration conversion creates one auditable Registered stage transition.
- [ ] Existing recruiting and ministry regression tests pass.

### Maverick

- [x] Continuous-stay policy is approved and documented.
- [ ] Continuous-stay regression suite passes.
- [ ] Operational version advances for every staff change represented to Events.
- [ ] Approved and placed requests reject or safely route material Events updates.
- [ ] Integration cancellation records source/external audit context.
- [ ] Idempotent create/update/read/cancel API is deployed.
- [ ] Program status API is deployed.
- [ ] Alumni guarantee and ministry waitlist policy are configured for Old Paths 2026.
- [ ] PBC-room versus hotel-overflow placement is implemented or has an approved manual workflow.
- [ ] Integration notifications and failure alerts reach the correct staff.

### Events

- [ ] Decide whether Old Paths 2026 is a new event or an imported/populated event.
- [ ] If imported, complete an audited free-RSVP conversion and semantic backfill without inventing unknown facts.
- [ ] Existing Bridge v1 compatibility or coordinated v2 transition is approved.
- [ ] Old Paths 2026 event dates and timezone are correct.
- [ ] All RSVP-selectable services have correct names, start/end times, locations, order, and active state.
- [ ] RSVP mode bypasses checkout without affecting paid events.
- [ ] Public form collects all-party contact, ministry, church/ministry, party members, demographics, and service selections.
- [ ] Conditional lodging fields and continuous check-in/check-out fields are correct.
- [ ] The event lodging window covers the approved continuous-stay dates.
- [ ] Demographic and service reports match fixture calculations.
- [ ] CSV exports are approved by operations.
- [ ] Maverick delivery queues, retries, alerts, updates, and cancellations pass.
- [ ] Maverick success and program-status responses are strictly validated before success is persisted.
- [ ] Staff can retry a terminal Maverick delivery after correcting configuration or data.
- [ ] Bridge v2 snapshot passes consumer contract tests.
- [ ] Additive Events migration passes against a recent safe production clone.
- [ ] Existing payment, registration, ticket, and check-in regression tests pass.

### NWBBC Website And Legacy Intake

- [ ] Legacy form service labels are corrected for 2026 if it remains public before cutover.
- [ ] New Events RSVP has final branding and public URL.
- [ ] Marketing-page CTA change is ready but not deployed early.
- [ ] Legacy FormBuilder entries can be viewed read-only for reconciliation.
- [ ] Staff understands which form is canonical at each cutover stage.

## Coda Prospect Migration Rehearsal

Never use a destructive database reset or seed operation for this migration.

### Source Freeze Plan

Before the final import, define:

- Exact Coda document and Prospective Attendees table IDs.
- Source row-count timestamp.
- Which Coda views are informational only.
- Which fields map to canonical Bridge records.
- How edits during the cutover window are prevented or reconciled.

Do not place API credentials in this runbook or command history intended for sharing.

### Dry-Run Procedure

1. Record total source prospect rows.
2. Run the Bridge importer in dry-run mode.
3. Record exact-match, external-reference-match, proposed-create, review, skip, and invalid totals.
4. Confirm all totals add up to the source scope.
5. Review a sample from every outcome category.
6. Confirm do-not-call records remain suppressed.
7. Confirm assigned staff resolve to active Bridge users or enter a documented fallback queue.
8. Confirm call dates become activities/history where appropriate rather than overwriting one summary field.
9. Confirm Coda year-specific formulas do not become durable Bridge attributes accidentally.
10. Save the non-sensitive summary in the completion record in `STATUS.md`.

### Final Import Procedure

1. Announce the Coda editing freeze.
2. Record source row count and timestamp.
3. Run the same importer and options used during the approved rehearsal.
4. Record import-run ID and result totals.
5. Resolve or assign review items.
6. Verify campaign stage, assignment, do-not-call, and activity samples.
7. Compare Coda staff-assignment totals to Bridge totals.
8. Keep Coda available read-only until post-cutover reconciliation is accepted.

## End-To-End Acceptance Scenarios

Use synthetic test identities in non-production. For production smoke tests, use explicitly identified staff test records that can be safely cancelled and excluded from reports.

### RSVP Without Lodging

- [ ] Submit a primary contact who is attending.
- [ ] Add adult, teen, child, and baby party members.
- [ ] Select multiple non-consecutive services.
- [ ] Choose self-provided lodging.
- [ ] Verify one Events registration and no duplicate primary-contact member.
- [ ] Verify demographic totals and whole-party service totals.
- [ ] Verify no Maverick request exists.
- [ ] Import into Bridge and verify registration/attendance plus campaign conversion.

### Non-Attending Organizer

- [ ] Submit a primary contact who is not attending.
- [ ] Add separate attendees.
- [ ] Verify the organizer is not counted as an attendee.
- [ ] Verify Bridge does not create duplicate event participation for the organizer.

### Guaranteed Alumni Lodging

- [ ] Choose `alumni_ministry_guaranteed`.
- [ ] Provide graduation year, attestation, room count, needs, and lodging nights.
- [ ] Verify RSVP succeeds before external delivery completes.
- [ ] Verify exactly one Maverick request after queued delivery.
- [ ] Verify eligibility state is pending and accommodation promise is represented correctly.
- [ ] Verify replay does not duplicate request or notifications.

### Ministry Waitlist Lodging

- [ ] Choose `full_time_ministry_waitlist` while program is open.
- [ ] Verify graduation year is not required.
- [ ] Verify request clearly remains non-guaranteed.
- [ ] Close the waitlist in Maverick.
- [ ] Verify Events disables or rejects a new waitlist selection with the configured message.
- [ ] Verify the alumni guarantee remains offered.

### Continuous Lodging Stay

- [ ] Select one check-in and one check-out date.
- [ ] Verify every intervening night is reserved and included in the stay.
- [ ] Verify the public form explains that temporary absence does not release or stop charges for the room.
- [ ] Verify assignment, approval, check-in/out, and housekeeping retain existing continuous-stay behavior.

### Temporary Maverick Failure

- [ ] Simulate timeout or `503` during lodging delivery.
- [ ] Verify the RSVP remains successful and canonical in Events.
- [ ] Verify integration status is retrying and staff can see it.
- [ ] Restore Maverick and verify eventual delivery creates one request.
- [ ] Verify no duplicate guest notification.

### RSVP Edit

- [ ] Change party members and service selections.
- [ ] Change the continuous lodging check-in/check-out dates.
- [ ] Verify report totals update without duplicate people.
- [ ] Verify Maverick uses its lifecycle-aware date-change service and preserves audit history.
- [ ] Verify Bridge re-import remains idempotent.

### Cancellation

- [ ] Cancel an RSVP before lodging approval.
- [ ] Verify Events preserves cancellation history.
- [ ] Verify Maverick request and applicable assignments cancel through domain services.
- [ ] Verify Bridge records cancellation without deleting the earlier registration fact.
- [ ] Verify campaign behavior follows the approved cancellation policy.

### Attendance

- [ ] Check in one or more party members in Events.
- [ ] Import into Bridge.
- [ ] Verify registered participation upgrades to attended exactly once.
- [ ] Verify service RSVP counts remain distinct from actual event check-in.

## Rehearsal

Run at least one complete rehearsal before production cutover:

1. Deploy all three applications to representative non-production environments.
2. Configure one Old Paths event and linked Bridge event year/campaign.
3. Run every acceptance scenario.
4. Rehearse Coda import against a safe copy or dry-run source.
5. Record timing, manual steps, failures, and unclear ownership.
6. Fix product or contract defects in the owning repository.
7. Repeat failed scenarios; do not waive failures without a documented operational decision.
8. Update `STATUS.md` with evidence and remaining risks.

## Production Cutover Sequence

The exact deployment mechanism for each repository must follow that repository's instructions.

1. Confirm owners, communication channel, and rollback authority are available.
2. Confirm backups and normal deployment rollback mechanisms are healthy.
3. Deploy and verify Maverick first because it provides the lodging dependency.
4. Verify program status and one authorized API smoke request without public traffic.
5. Deploy and verify Bridge campaigns and Events consumer behavior.
6. Run or finalize the approved Coda prospect import.
7. Deploy Laravel Events RSVP and integrations with the public RSVP still disabled or unlinked.
8. Run production-safe end-to-end smoke scenarios.
9. Reconcile Events, Maverick, and Bridge records for those scenarios.
10. Enable the public Events RSVP.
11. Change the NWBBC Old Paths CTA/link to the Events RSVP.
12. Disable public writes through the legacy Old Paths FormBuilder flow.
13. Announce the canonical workflow to staff.
14. Monitor submissions, queue failures, counts, and support contacts closely.

## Immediate Post-Cutover Verification

Within the first operating window, verify:

- Public RSVP loads on desktop and mobile.
- Confirmation email behavior is correct.
- Service labels and times are correct.
- Party members and demographics save correctly.
- Self-provided lodging creates no Maverick request.
- Both lodging programs enforce correct conditional fields.
- Every intervening night remains reserved in Maverick as one continuous stay.
- Queue workers are processing and retries are visible.
- Bridge imports create no duplicate people or participation.
- Campaign Registered conversions are linked to source registrations.
- Staff can find failed integrations and resolve them.
- No new canonical RSVP is being manually entered only in Coda.

Record:

- Cutover timestamp.
- First successful RSVP ID.
- First successful lodging integration ID.
- First successful Bridge import-run ID.
- Counts by RSVP, party member, lodging program, and failed delivery.
- Any incident and resolution.

Do not record guest personal information in this document.

## Reconciliation

Daily during initial operation, compare:

| Metric | Events | Maverick | Bridge |
| --- | --- | --- | --- |
| Active RSVP parties | Canonical | N/A | Optional summary only |
| Active party members | Canonical | Lodging party copy only | Imported event participation after match/review |
| Self-provided lodging | Canonical | Must be zero requests | Coarse summary only |
| Alumni lodging requests | Submitted count | Canonical request count | Coarse summary only |
| Waitlist lodging requests | Submitted count | Canonical request count | Coarse summary only |
| Failed lodging deliveries | Canonical delivery queue | N/A until received | N/A |
| Registered campaign contacts | Registration source | N/A | Canonical campaign stage |
| Actual attendance | Canonical check-in | Stay occupancy only | Imported participation |

Differences require source-ID-level investigation, not manual count adjustment in a downstream system.

## Rollback Principles

Rollback is service-specific. Do not erase accepted RSVPs or lodging requests to make systems appear consistent.

### Website/Public Intake Rollback

- Restore the marketing CTA to a known safe intake path only if that path has correct 2026 labels and staffed manual processing.
- Disable new public Events RSVP submissions if they are producing unsafe records.
- Keep already accepted Events registrations canonical and reconcile them; do not ask submitters to resubmit unless records are unrecoverable.

### Maverick Integration Rollback

- Disable outbound lodging delivery through a feature flag or integration switch.
- Keep RSVP lodging selections queued in Events.
- Do not repeatedly retry a deterministic contract failure.
- Preserve successfully created Maverick requests and external IDs.
- Use an approved manual queue temporarily, then replay pending records idempotently after repair.

### Bridge Synchronization Rollback

- Pause new import runs.
- Preserve completed import runs, external references, and review decisions.
- Correct importer behavior and re-run idempotently.
- Do not delete event or campaign history merely because an import projection was wrong.

### Coda Migration Rollback

- Keep Coda read-only source data intact.
- Use import-run/source references to identify imported records.
- Prefer corrective imports or reviewed merges over broad deletion.
- Never run a database wipe, fresh migration, or destructive seed command.

## Incident Triggers

Pause public intake or affected integration when any of these occurs:

- Duplicate Maverick requests or room assignments.
- A lodging request fails to reserve an intervening night within its continuous stay.
- Existing Maverick requests change dates or status unexpectedly after migration.
- Party members or demographics are lost.
- Self-provided lodging creates requests.
- Guaranteed and waitlist program promises are displayed incorrectly.
- Sensitive lodging data appears in Bridge or a public response.
- Significant duplicate person creation in Bridge.
- Accepted RSVP records cannot be found or reconciled.
- Queue failures are accumulating without alerting or ownership.

The cutover coordinator decides whether to pause only one integration or the public RSVP. Preserve data and audit evidence before remediation.

## Final Acceptance

- [ ] Every precondition is complete.
- [ ] Rehearsal passed.
- [ ] Production smoke tests passed.
- [ ] Source counts reconcile within reviewed exceptions.
- [ ] Staff accepts campaign, RSVP, report, and lodging workflows.
- [ ] Legacy form is no longer a competing canonical intake.
- [ ] Coda prospect/RSVP operational editing is closed or clearly deprecated.
- [ ] `STATUS.md` records production identifiers and non-sensitive totals.
- [ ] Post-event review owner and date are scheduled.
