# Old Paths 2026 Implementation Status

Last updated: 2026-07-30

This is the only cross-repository implementation tracker for the Old Paths 2026 initiative. Update it after a repository reaches an exit criterion, when a contract changes, or when a blocker changes materially. Do not duplicate this status in separate repository plans.

## Status Definitions

| Status | Meaning |
| --- | --- |
| Planned | Scope is documented but implementation has not started |
| In progress | Active implementation in the named repository |
| Blocked | Work cannot continue until the listed blocker is resolved |
| Review | Implementation is complete and awaiting review or verification |
| Complete | Repository tests and stated exit criteria pass |
| Cut over | Production traffic or operations use the new workflow |

## Program Summary

| Workstream | Owner repository | Status | Contract | Blocker or next checkpoint |
| --- | --- | --- | --- | --- |
| Cross-system blueprint | `providence-crm` | Complete | Draft v1 | Provider contract reviews remain pending |
| Campaign domain | `providence-crm` | Review | Events-to-Bridge Draft v1 | Clone migration/query rehearsal passed; operational acceptance remains |
| Coda prospect importer | `providence-crm` | Review | Coda mapping implemented | Resolve run 11 review items and approve the pinned import |
| Events synchronization | `providence-crm` | Review | Events-to-Bridge Draft v1 | Provider confirmation, shared fixture verification, and contract freeze; v2 activation remains disabled |
| Continuous stay policy | `pbc-maverick-portal` | Complete | Events-to-Maverick Draft v1 | Split stays rejected; all intervening nights remain reserved and chargeable |
| Lodging request API | `pbc-maverick-portal` | Review | Events-to-Maverick Draft v1 | Configure a pre-production event/client and verify the shared Events fixture |
| Lodging program status API | `pbc-maverick-portal` | Review | Events-to-Maverick Draft v1 | Configure and accept manual Old Paths program statuses/messages |
| Hotel overflow placement | `pbc-maverick-portal` / Operations | Planned | Events-to-Maverick Draft v1 | Define and implement or formally approve the manual PBC-versus-hotel placement workflow |
| RSVP and party intake | `events.nwbbc.com` | Review | Both Draft v1 contracts | Staff acceptance and pre-production configuration |
| Event services and reports | `events.nwbbc.com` | Review | Events-to-Bridge Draft v1 | Staff acceptance of dashboard and CSV formats |
| Bridge snapshot API | `events.nwbbc.com` | Review | Events-to-Bridge Draft v1 | Shared fixture/live pre-production verification before v2 activation |
| Maverick client and retries | `events.nwbbc.com` | Review | Events-to-Maverick Draft v1 | Resolve Maverick operational-version/update guards and run shared fixture live |
| Existing Events data conversion | `events.nwbbc.com` | Blocked | Both Draft v1 contracts | Decide whether Old Paths 2026 is new or imported; populated events cannot currently switch to free RSVP safely |
| Legacy form correction | `nwbbc.com/nwbbc-processwire` | Planned | N/A | Correct stale labels if form remains open |
| Public cutover | `nwbbc.com/nwbbc-processwire` | Planned | N/A | End-to-end acceptance complete |
| Coda archival/reconciliation | Operations | Planned | N/A | Successful import and production cutover |

## Contract Status

| Contract | Status | Consumer sign-off | Provider sign-off | Fixture tests |
| --- | --- | --- | --- | --- |
| Events-to-Bridge | Draft v1 | Reviewed; freeze pending | Events provider implemented; freeze pending | Bridge consumer and Events provider fixtures pass independently; shared/live verification pending |
| Events-to-Maverick | Draft v1 | Events consumer implemented; freeze pending | Maverick provider implemented; defects remain | Events consumer and Maverick provider suites pass; equivalent checked-in fixture/live verification pending |

No integration implementation should depend on an undocumented payload field. Mark a contract Frozen v1 only after both owning repositories agree on identifiers, enums, validation, update behavior, and error semantics.

## Remaining Implementation Priority

These are the remaining code and design items before pre-production rehearsal:

1. Fix Maverick operational versioning so every staff change that affects the integration representation advances `version`, then enforce explicit update guards for approved or placed requests.
2. Add an integration-source cancellation audit in Maverick and complete provider tests for notification deduplication, protected-state conflict, concurrent first delivery, and the continuous-stay lifecycle matrix.
3. Validate Maverick success and program-status response identities and required fields in Events before recording successful delivery.
4. Add a staff retry action for terminal Maverick delivery failures after configuration or source data is corrected.
5. Decide whether Old Paths 2026 is a new Events record or imported data. If imported/populated, implement an audited conversion and semantic backfill for free RSVP, public IDs, contact attendance, status timestamps, demographics, services, and lodging eligibility without guessing unknown facts.
6. Approve and implement the Events-to-Bridge v1 compatibility or coordinated v2 transition strategy.
7. Reconcile checked-in fixtures and identifier semantics across all providers and consumers, then run live-safe Bridge import and Maverick create/replay/update/cancel exchanges.
8. Define and implement, or explicitly approve as manual, the PBC-room versus hotel-overflow placement workflow required by the alumni guarantee.

After those items, remaining work is operational: Events migration rehearsal, Coda review/import approval, credentials and Old Paths configuration, staff acceptance, website switch, deployments, and cutover reconciliation.

## Phase 0: Documentation And Contract Freeze

Status: In progress

- [x] Record system boundaries.
- [x] Record RSVP and lodging requirements.
- [x] Record repository sequence.
- [x] Draft Events-to-Bridge contract.
- [x] Draft Events-to-Maverick contract.
- [x] Draft cutover and rollback runbook.
- [x] Rotate the exposed Coda token.
- [ ] Review Events-to-Bridge contract from both repositories.
- [ ] Review Events-to-Maverick contract from both repositories.
- [ ] Mark both contracts Frozen v1.

Exit criteria:

- No unresolved ownership ambiguity.
- Stable external identifiers and enum values are agreed upon.
- Representative request, response, cancellation, and error fixtures are approved.
- No production credentials are present in documentation or fixtures.

## Phase 1: Bridge CRM

Status: Review

Scope:

- Campaigns, campaign stages, members, assignments, and append-only state history.
- Campaign-aware activity logging, call outcomes, and follow-up dates.
- My Call List, filters, metrics, saved views, bulk assignment, and export.
- Conservative Coda prospect import with dry-run and review.
- Events synchronization against frozen mock fixtures.
- Registered-stage conversion based on a matched Events registration.

Exit criteria:

- Staff can operate the Old Paths 2026 call campaign without Coda.
- The same person can belong to multiple campaigns without overwriting recruiting state.
- Calls, notes, assignment changes, and stage changes have correct history.
- Do-not-call suppression is durable.
- Coda dry-run totals are reproducible and ambiguous matches enter review.
- A mocked Events snapshot creates event participation and moves the matched campaign contact to Registered.
- Existing recruiting and ministry tests remain green.
- Relevant full Bridge test suite passes with `ddev php artisan test`.

Completion record:

- Branch/commit: `main`, one commit ahead of `origin/main`; the Old Paths implementation remains present in the working tree and is not committed
- Tests: Full Bridge suite passed with 397 tests and 2,284 assertions
- Production asset build: Passed with `ddev npm run build`
- Focused contract verification: Reviewed-only source pinning, person/church decisions, nullable person IDs, cancellation checkpoints/history, non-attending organizer handling, enum rejection, ambiguity review, pagination, sensitive-field rejection, idempotency, suppression invariants, and conversion pass
- Migration rehearsal: Passed against the isolated production clone `connect-nwbbc-92655-1785358991-ZV90Gm.sql` on local MariaDB 10.11; 12,190 people, 2,982 activities, and 1,013 attendance rows were preserved
- Migration timing: 2.863 seconds total; longest migration approximately 1 second, below the approved rehearsal target of 5 seconds per blocking DDL statement and 30 seconds total
- Query rehearsal: 12,190 synthetic campaign members; representative call-list queries completed in 0.14-5.85 ms and used the intended campaign/activity/assignment indexes
- Source-key audit: No duplicate non-null `(source, source_reference)` activity pairs
- Coda rehearsal: Completed dry-run import run 11 from an immutable API archive; all 271 rows reconciled as 39 exact matches, 21 proposed creates, 208 reviews, and 3 invalid rows, with no campaign-domain writes
- Coda assignment fallback: 243 unmatched source caller labels remain unassigned and are preserved in campaign context instead of creating review-only noise
- Coda review blockers: 128 rows have no conservative church match, 2 church matches are ambiguous, 2 rows use the unknown `Other (see notes)` status, and 3 rows lack usable names; identity conflicts overlap these categories
- Migration rehearsal procedure: `BRIDGE_REHEARSAL.md`
- Remaining follow-up: Resolve and approve Coda run 11 review items, run the reviewed pinned-source import, obtain Events provider confirmation, freeze the contract, verify a provider fixture, and complete operational acceptance

## Phase 2: PBC Maverick Portal

Status: Review

Scope:

- Preserve Maverick's canonical continuous check-in/check-out stay model.
- Make the all-intervening-nights reservation and charge policy explicit.
- Update availability, assignment, approval, date-change, check-in/out, housekeeping, cost, notification, and audit behavior.
- Add authenticated, scoped, idempotent lodging create/update/status/cancel endpoints.
- Add lodging-program availability/status endpoint with manual program state first.
- Add concurrency and replay protection.

Exit criteria:

- Existing continuous-stay requests behave unchanged after migration.
- Every intervening night in the requested stay is reserved and chargeable.
- Room conflicts and approval completeness are checked for the whole continuous stay.
- Temporary absence does not release the room or split the request lifecycle.
- Repeating the same integration request does not create duplicates or duplicate notifications.
- Same idempotency key with a different payload is rejected.
- Date changes and cancellations use domain services and preserve audit history.
- Public program status exposes no room numbers or guest information.
- Relevant full Maverick test suite passes with DDEV commands required by that repository.

Completion record:

- Branch/commit: `dev`; Old Paths implementation committed as `3e031b9 Add Events lodging integration` and local branch is one commit ahead of `origin/dev`
- Implementation: Scoped opaque bearer credentials, event/program configuration, continuous-stay create/read/update/cancel API, manual program-status API, external revision/version checks, persisted idempotency responses, safe public response projection, create/update integration audits, and one-time configuration/token commands
- Continuous-stay safety: Generic request updates cannot write dates; lodging intake/date changes require checkout after check-in; visit transitions, room assignment, adjunct assignment, and date changes use deterministic database locks and in-transaction conflict checks
- Migration: Additive integration migration applied locally in 403.26 ms; it added integration/configuration/link/idempotency tables and nullable party identity/demographic fields without rewriting existing requests
- Focused tests: Events lodging integration plus complete guest-system suite passed with 98 tests and 557 assertions
- Full-suite baseline: 531 tests passed; four unrelated existing failures remain in ACL superadmin bypass, applicant registration, and two student-pass approval cases. A date-boundary housekeeping assertion also reproduces independently when campus and UTC dates differ.
- Formatting: Changed PHP files pass targeted Pint; repository-wide Pint retains the pre-existing `StudentPinService` style issue
- Remaining follow-up: Correct operational versioning and approved/placed update guards, add cancellation audit and missing provider tests, define hotel overflow, configure a non-production Events client and Old Paths policy, verify shared fixtures/live delivery, obtain staff acceptance, resolve or formally baseline unrelated full-suite failures, and freeze the contract with Events

## Phase 3: Laravel Events

Status: Review

Scope:

- Checkout-free RSVP mode.
- Event-defined, RSVP-selectable services.
- Party contact, ministry role, church/ministry, and all-party service selection.
- Structured party members with gender and minor-age/adult-marker demographics.
- Conditional lodging program, continuous check-in/check-out, room-count, needs, attestation, and alumni-year fields.
- Operational dashboards and CSV exports.
- Versioned Bridge event snapshot.
- Queued Maverick create/update/cancel delivery with retries and staff-visible failure state.
- Existing paid registration and check-in behavior preserved.

Exit criteria:

- A public RSVP creates one registration and the correct party members without checkout.
- Service reports count the entire active party in each selected service.
- Demographic bands match fixture expectations.
- Self-provided lodging creates no Maverick request.
- Both eligible lodging programs queue exactly one idempotent Maverick request.
- RSVP success is preserved during simulated Maverick downtime and delivery later succeeds.
- Edits and cancellations synchronize safely.
- Bridge can consume a live snapshot without changing its frozen contract fixtures.
- Existing paid registration, ticket, payment, and check-in tests remain green.

Completion record:

- Branch/commit: `main`; Old Paths implementation committed as `2bbfe66 Implement Old Paths 2026 RSVP integrations`; local branch is ten commits ahead of `origin/main`, with only this follow-up plan reconciliation now modified
- Implementation: Additive RSVP/services/demographics/lodging/delivery schema; checkout-free create/edit/cancel flow; continuous-stay UI; manual program-status consumption with outage-tolerant intent capture; durable queued Maverick delivery; Bridge v2 snapshot API; manager configuration, dashboards, and CSV exports
- Tests: Full Events suite passed with 135 tests and 1,067 assertions, including paid registration, Stripe payment, ticket operations, check-in, anti-abuse, and integration concurrency regressions
- Contract verification: Events provider fixture tests pass for Bridge v2; Events consumer fixture/retry/replay/stale/cancel/status-boundary tests pass for Maverick Draft v1
- Formatting/build: All changed PHP files pass Pint; production Vite asset build passed; `git diff --check` passed
- Database safety: The additive migration passed the SQLite test suite but was not applied to the existing local MariaDB database; no database engine migration, fresh migration, wipe, or seed ran
- Remaining follow-up: Decide and implement the existing-event conversion/backfill path; validate Maverick success/status responses; add terminal-failure retry; approve Bridge v1 compatibility; resolve Maverick operational version/update guards; reconcile fixtures; configure non-production credentials/event policy; verify live exchanges; rehearse the migration on a safe clone; obtain staff acceptance; then freeze contracts

## Phase 4: Website And End-To-End Cutover

Status: Planned

Scope:

- Correct legacy 2026 service labels if the old form remains live before cutover.
- Link or redirect the Old Paths marketing page to the branded Laravel Events RSVP.
- Do not use an iframe or keep two writable canonical forms.
- Run the full [cutover runbook](CUTOVER.md).

Exit criteria:

- Public marketing links reach the new RSVP.
- Legacy form submission is disabled or clearly removed from the public path.
- No accepted production submission is written only to FormBuilder/Coda.
- Staff complete acceptance scenarios for no lodging, both lodging programs, continuous stays, edits, cancellation, Bridge conversion, and check-in.
- Coda and legacy FormBuilder remain available read-only for reconciliation.

Completion record:

- Branch/commit: Pending
- Production cutover time: Pending
- Reconciliation totals: Pending
- Remaining follow-up: Pending

## Risks And Controls

| Risk | Control | Status |
| --- | --- | --- |
| Guests expect temporary absence to release an intervening night | Continuous-stay policy is explicit in Events and Maverick confirmations | Policy approved; UI verification pending |
| Events replacement is not production-ready before Old Paths deadline | Preserve explicit acceptance gate and do not disable legacy form early | Open |
| Coda identities create duplicate Bridge people | Conservative matching, dry-run, review queue, external references | Control verified in source rehearsal; review decisions pending |
| Public RSVP succeeds but lodging delivery fails | Durable queue, retries, actionable dashboard/CSV state, and visible registration status | Control implemented; operational alert acceptance pending |
| Waitlist is offered after capacity becomes unrealistic | Maverick-owned program status with manual close first | Manual status consumed; live configuration pending |
| Service counts are wrong after party edits/cancellation | Canonical active party members and registration service selections; fixture reports | Control verified in Events tests |
| Sensitive lodging details leak into Bridge or public API | Field allow-list and contract tests | Events provider and Bridge consumer controls verified independently; shared verification pending |
| Credential disclosed during planning remains active | Rotate token and do not persist it in repository files | Token rotated; repository remains credential-free |
| Maverick staff changes are invisible to `If-Match` | Advance integration `version` for every represented operational change | Open provider defect; blocks contract freeze |
| Existing populated Events record cannot safely become free RSVP | Decide new-versus-imported event strategy and implement an audited conversion/backfill if needed | Open production-data blocker |
| Alumni guarantee requires hotel overflow but no canonical placement workflow exists | Define a Maverick model or approved manual process that distinguishes PBC and hotel placement | Open |

## Update Rules

- Update the date and affected rows whenever status changes.
- Add branch/commit and test evidence only after the work exists.
- Keep exactly one status for each workstream.
- Record blockers factually; do not mark blocked work Complete based on intent.
- Update contract status before implementing an incompatible change.
- Update the cutover record immediately after production reconciliation.
