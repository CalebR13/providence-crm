# Old Paths 2026 Implementation Status

Last updated: 2026-07-31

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
| Cross-system blueprint | `bridge.nwbbc.com` | Complete | Draft v1 | Provider contract reviews remain pending |
| Campaign domain | `bridge.nwbbc.com` | Review | Events-to-Bridge Draft v1 | Clone migration/query rehearsal passed; operational acceptance remains |
| Coda prospect importer | `bridge.nwbbc.com` | Review | Coda mapping implemented | Resolve run 11 review items and approve the pinned import |
| Events synchronization | `bridge.nwbbc.com` | Review | Events-to-Bridge Draft v1 | Local v2 exchange and shared fixture verification pass; production v2 activation and contract freeze remain pending |
| Continuous stay policy | `pbc-maverick-portal` | Complete | Events-to-Maverick Draft v1 | Split stays rejected; all intervening nights remain reserved and chargeable |
| Lodging request API | `pbc-maverick-portal` | Review | Events-to-Maverick Draft v1 | Local DDEV exchange and shared fixture pass; pre-production configuration and staff acceptance remain |
| Lodging program status API | `pbc-maverick-portal` | Review | Events-to-Maverick Draft v1 | Settings UI is available; staff must approve Old Paths statuses/messages |
| Hotel overflow placement | `events.nwbbc.com` / Operations | Review | Events-to-Maverick Draft v1 | Events-owned hotel workflow and local demo are available; staff acceptance remains |
| RSVP and party intake | `events.nwbbc.com` | Review | Both Draft v1 contracts | Staff acceptance and pre-production configuration |
| Event services and reports | `events.nwbbc.com` | Review | Events-to-Bridge Draft v1 | Staff acceptance of dashboard and CSV formats |
| Bridge snapshot API | `events.nwbbc.com` | Review | Events-to-Bridge Draft v1 | Local v2 list/snapshot/import exchange passes; production/pre-production activation remains pending |
| Maverick client and retries | `events.nwbbc.com` | Review | Events-to-Maverick Draft v1 | Strict validation, manager retry, and local exchange pass; pre-production verification remains |
| Events record strategy | `events.nwbbc.com` | Complete | Both Draft v1 contracts | Old Paths 2026 will use a new clean event; populated-event conversion is intentionally refused |
| Legacy form correction | `nwbbc.com/nwbbc-processwire` | Planned | N/A | Correct stale labels if form remains open |
| Public cutover | `nwbbc.com/nwbbc-processwire` | Planned | N/A | End-to-end acceptance complete |
| Coda archival/reconciliation | Operations | Planned | N/A | Successful import and production cutover |

## Contract Status

| Contract | Status | Consumer sign-off | Provider sign-off | Fixture tests |
| --- | --- | --- | --- | --- |
| Events-to-Bridge | Draft v1 | Reviewed; freeze pending | Events provider implemented; freeze pending | Checked-in fixture and local list/snapshot/repeated-import exchange pass; pre-production verification pending |
| Events-to-Maverick | Draft v1 | Events consumer implemented; freeze pending | Maverick provider hardening implemented; freeze pending | Byte-identical fixture, local create/replay/update/cancel exchange, and both suites pass; pre-production verification pending |

No integration implementation should depend on an undocumented payload field. Mark a contract Frozen v1 only after both owning repositories agree on identifiers, enums, validation, update behavior, and error semantics.

## Remaining Implementation Priority

The remaining priority is verification and operations, not unresolved application design:

1. Complete staff acceptance of the local cross-application exchanges. Events-to-Maverick college requests and Events-to-Bridge v2 list/snapshot/import now pass locally with non-production credentials; repeated Bridge import creates no duplicate attendance.
2. Run concurrent first-delivery and room-conflict tests against a dedicated disposable MariaDB database; the SQLite suite cannot prove row-lock behavior and the developer database was not repurposed as a test target.
3. Rehearse the Laravel Events build/import against an isolated database populated from a safe recent legacy ProcessWire export. There is no Laravel Events production database to clone. Verify legacy import totals, recovery, semantic exceptions, the new clean Old Paths event, one complete Bridge snapshot, and production-like query plans.
4. Complete Coda run 11 decisions and final reviewed import, Old Paths event/service/lodging configuration, credentials, queue monitoring, staff dashboard/CSV acceptance, website/legacy-form switch, and named cutover/rollback owners.

Implemented and verified locally: Maverick represented-state versioning, protected-field guards, cancellation audit, notification replay safety, continuous-stay lifecycle coverage, strict Events response validation, exact terminal retry, clean-event enforcement, coordinated Bridge v2 behavior, shared fixtures, cancellation history, and Events-owned hotel fulfillment. Contracts remain Draft until live-safe exchanges and both-side approval pass.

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
- Campaign member church snapshots were removed; current campaign church UI, filters, exports, and new calls use canonical `Person.homeChurch`, while historical activity targets remain immutable.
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

- Branch: `main`; current Bridge hardening and documentation changes remain in the local working tree; no deployment has occurred
- Tests: Full Bridge suite passed with 407 tests and 2,335 assertions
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
- Remaining follow-up: Resolve and approve Coda run 11 review items, run the reviewed pinned-source import, obtain staff acceptance, freeze the contract, and complete operational acceptance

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

- Branch: `dev`; initial integration committed as `3e031b9 Add Events lodging integration`; follow-up hardening and settings UI remain in the local working tree
- Implementation: Scoped opaque bearer credentials, event/program configuration, continuous-stay create/read/update/cancel API, manual program-status API, external revision/version checks, persisted idempotency responses, safe public response projection, create/update integration audits, and one-time configuration/token commands
- Continuous-stay safety: Generic request updates cannot write dates; lodging intake/date changes require checkout after check-in; visit transitions, room assignment, adjunct assignment, and date changes use deterministic database locks and in-transaction conflict checks
- Migration: Additive integration migration applied locally in 403.26 ms; it added integration/configuration/link/idempotency tables and nullable party identity/demographic fields without rewriting existing requests
- Focused tests: Events lodging integration plus complete guest-system suite passed with 110 tests and 679 assertions; communication runtime safety passed separately with 5 tests and 113 assertions
- Full-suite verification: 543 tests and 2,776 assertions passed; three unrelated failures reproduce independently in ACL superadmin bypass, applicant registration, and class-attendance summary wording
- Formatting: Changed PHP files pass targeted Pint; repository-wide Pint retains the pre-existing `StudentPinService` style issue
- Hardening verification: 15 integration tests with 140 assertions plus 90 guest-system tests with 502 assertions pass; exact shared fixture matches Events, communication runtime tests pass, and targeted Pint/diff checks pass
- Local provider exchange: DDEV HTTP create `201`, exact replay identical, update `200`, stale `If-Match` `409 stale_version`, cancel `200`, protected cancellation `409`, and open/limited/closed program responses `200`; local synthetic credentials remain in ignored DDEV environment files for the persistent UI demo and are not production credentials
- MariaDB concurrency setup: A dedicated isolated database was created, but a pre-existing migration fails before the Old Paths migration because `workflow_notification_action_recipients_workflow_notification_action_id_foreign` exceeds MariaDB's identifier limit; no concurrency claim is made
- Remaining follow-up: Run disposable-MariaDB concurrency verification, complete pre-production verification, obtain staff acceptance, resolve or formally baseline unrelated full-suite failures, and freeze the contract with Events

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

- Branch: `main`; initial integration committed as `2bbfe66 Implement Old Paths 2026 RSVP integrations`; follow-up hardening, local setup, and documentation remain in the working tree
- Implementation: Additive RSVP/services/demographics/lodging/delivery schema; checkout-free create/edit/cancel flow; continuous-stay UI; manual program-status consumption with outage-tolerant intent capture; durable queued Maverick delivery; Bridge v2 snapshot API; manager configuration, dashboards, and CSV exports
- Tests: Full Events suite passed with 144 tests and 1,149 assertions, including paid registration, Stripe payment, ticket operations, check-in, anti-abuse, strict integration validation, retry, and hotel workflow regressions
- Contract verification: Events provider fixture tests pass for Bridge v2; Events consumer fixture/retry/replay/stale/cancel/status-boundary tests pass for Maverick Draft v1
- Formatting/build: All changed PHP files pass Pint; production Vite asset build passed; `git diff --check` passed
- Database safety: The additive Events migrations were applied to the approved local DDEV `db`; no fresh migration, wipe, destructive seed, or production database command ran
- Isolated MariaDB check: All Events migrations, including the Old Paths foundation and hotel migration, also ran successfully in a new isolated DDEV database; the hotel migration took 132 ms. This is not the required legacy-export rehearsal and proves neither existing-row preservation nor production lock impact
- Local UI/exchange setup: The normal Events DDEV database is migrated; `Old Paths 2026 UI Demo` contains seven representative RSVPs and six services. Two college lodging requests delivered successfully to Maverick, one terminal failure remains for manual retry testing, hotel details remain Events-only, and Bridge imported 11 participants twice with the second run producing 11 idempotent duplicates and no creates
- Local configuration UI: Events exposes dates, timezone, series, lodging window, and services; Maverick exposes event/program dates, limits, open/limited/closed statuses, and public messages at `/guests/settings/event-lodging`
- Decision and hardening record: Old Paths uses a new clean event; populated conversion is refused. Maverick success/status responses are strict, exact terminal retry is manager-authorized and audited, hotel fulfillment is Events-owned and private, and Bridge uses a coordinated v2 cutover without Laravel v1 routes
- Remaining follow-up: Review final event settings, rehearse the legacy ProcessWire export/import in an isolated database, obtain staff acceptance, then freeze contracts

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
| Maverick staff changes are invisible to `If-Match` | Advance integration `version` for every represented operational change | Implemented and covered; live-safe exchange pending |
| Existing populated Events record cannot safely become free RSVP | Use a new clean Old Paths event and refuse populated conversion | Decision implemented |
| Alumni guarantee requires hotel overflow | Events owns private hotel reservation workflow; Maverick handles college stays only | Implemented; staff acceptance pending |

## Update Rules

- Update the date and affected rows whenever status changes.
- Add branch/commit and test evidence only after the work exists.
- Keep exactly one status for each workstream.
- Record blockers factually; do not mark blocked work Complete based on intent.
- Update contract status before implementing an incompatible change.
- Update the cutover record immediately after production reconciliation.
