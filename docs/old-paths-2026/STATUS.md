# Old Paths Cross-Application Status

Last updated: 2026-10-06

The accepted target architecture is [ARCHITECTURE.md](ARCHITECTURE.md). This file
tracks capabilities rather than GitHub issues. It does not reactivate the retired
Laravel Events, ProcessWire, Coda, or Maverick design.

## Status Definitions

| Status | Meaning |
| --- | --- |
| Accepted | Ownership or contract architecture is approved |
| Planned | Scope is defined but implementation has not started |
| In progress | Active implementation in the owning repository |
| Review | Implementation exists and awaits acceptance |
| Complete | Focused acceptance and verification pass |
| Active | Approved production capability is enabled |
| Retired | No longer a target; separately reviewed cleanup may remain |

## Capability Summary

| Capability | Owners | Status | Next gate |
| --- | --- | --- | --- |
| Cross-application ownership ADR | Bridge | Accepted | Keep repository guidance and contracts aligned |
| Integrated occurrence lookup/link | Bridge / Old Paths | Complete | Deploy inactive, verify the synthetic occurrence, and obtain production activation approval |
| Pull-based confirmed-speaker feed/import v1 | Bridge / Old Paths | Complete | Deploy inactive, rehearse the reviewed fixture import, and obtain production activation approval |
| Complete registration projections | Old Paths / Bridge | Complete | Deploy inactive, rehearse the synthetic outbox/receipt lifecycle, and obtain production activation approval |
| Reusable-profile correction proposals | Old Paths / Bridge | Complete | Deploy inactive, rehearse the synthetic proposal/review lifecycle, and obtain production activation approval |
| Bridge attendance/group-observation delivery | Old Paths / Bridge | Deferred | Keep basic party/service attendance local to Old Paths |
| Manual Old Paths/Volunteers links | Old Paths / Volunteers | Accepted architecture | Add stable reference fields and staff-managed links |
| Read-only staffing coverage | Volunteers / Old Paths | Deferred optional | Define only after manual links have a concrete coverage need |
| Old Paths annual identity, roles, and party model | Old Paths | Complete locally | Deployment and production acceptance remain separate |
| Old Paths public landing, RSVP, and guest access | Old Paths | Complete locally | Deploy inactive, rehearse the public proxy/mail/rollback path, and obtain production activation approval |
| End-to-end annual rehearsal | All | Planned | Rehearse only capabilities included in the release |
| Laravel Events Old Paths integration | Historical repositories | Retired | Separately review safe code/config retirement |
| ProcessWire Old Paths intake | Historical repository | Retired target | Transition only when Old Paths public intake is accepted |
| Coda import and synchronization | Bridge / operations | Retired | No new import; cleanup needs separate review |
| PBC Maverick lodging integration | Deferred | Not approved | Define a new Old Paths-owned contract if needed |

## Contract Status

| Contract | Status |
| --- | --- |
| Bridge to Old Paths Proposed v1 | Capabilities 1 and 2 implemented and verified; inactive |
| Old Paths to Bridge v1 | Registration projections and profile-correction proposals implemented and verified; inactive |
| Old Paths and Volunteers boundary v1 | Accepted architecture; manual links inactive |
| Events to Bridge v2 | Retired target; historical only |
| Events to Maverick Draft v1 | Retired target; historical only |

## Capability 1 Evidence

Verified 2026-10-02 without deployment or production activation:

- Bridge exposes scoped, audited read-only occurrence list/show endpoints in
  `routes/integrations.php`, backed by stable immutable IDs, explicit exposure,
  and occurrence revisions.
- Old Paths provides an admin-only reviewed link, refresh, and reasoned remap
  workflow in `app/Http/Controllers/EventOccurrenceController.php`. Reviewed
  snapshots and prior revisions remain local and durable when Bridge is unavailable.
- The approved synthetic fixture is mirrored at
  `tests/Fixtures/bridge-old-paths-occurrence-v1/occurrence.json` in both repositories.
- Bridge verification passed through DDEV: 44 tests, 522 assertions across the
  occurrence provider, credential management, existing integration API, and event
  management scenarios.
- Old Paths verification passed through DDEV: 29 tests, 285 assertions across the
  occurrence workflow, event workspace, and rollover scenarios.
- Focused Pint checks and `git diff --check` passed in both repositories. Speaker
  import, outbound projections, attendance delivery, deployment, and activation
  remain outside this capability.

Architecture acceptance does not authorize credentials, deployment, imports,
migrations, external messages, production changes, or data deletion.

## Capability 2 Evidence

Verified 2026-10-02 without deployment, credential activation, or production import:

- Bridge exposes the scoped, audited, read-only speaker feed at
  `GET /api/integrations/old-paths/v1/occurrences/{stableId}/speakers`. Durable
  assignment history and immutable feed snapshots provide occurrence-bound signed
  cursor pagination, stable assignment/person IDs, complete projections, monotonic
  revisions, and explicit retained withdrawals.
- Old Paths provides the admin-only preview and explicit apply workflow in
  `app/Http/Controllers/SpeakerImportController.php`. Complete paginated previews,
  runs, per-item outcomes, revision gaps, and sanitized failures are retained;
  partial reads are not applyable.
- Import apply is atomic and keyed only by stable assignment ID. Identical and older
  revisions are no-ops; newer snapshots update Bridge-owned annual snapshot fields;
  withdrawals disable publication eligibility while retaining local roles,
  overrides, snapshots, publication and operational history.
- Additive migrations in both repositories have intentionally non-destructive
  rollback behavior so imported snapshots and integration audit evidence are not
  deleted by code rollback. Rollover does not copy occurrence links or annual
  speaker import state.
- The approved synthetic two-page fixture covering confirmed, changed, and withdrawn
  assignments is byte-identical at
  `tests/Fixtures/bridge-old-paths-speaker-feed-v1/feed.json` in both repositories.
- Bridge DDEV verification passed: 58 tests, 594 assertions across the occurrence
  and speaker providers, credentials, event management, and person-merge/data-quality
  scenarios.
- Old Paths DDEV verification passed: 68 tests, 521 assertions across speaker import,
  occurrence workflow, activity safety, event transfer, rollover, and protected data
  replacement scenarios.
- Focused Pint checks, fixture comparison, and `git diff --check` passed in both
  repositories. Outbound registration projections, attendance delivery, correction
  proposals, webhooks, deployment, credential activation, and production imports
  remain outside this capability.

## Capability 3 Evidence

Verified 2026-10-02 without deployment, credential activation, production migration,
initial production delivery, or production profile-correction exchange:

- The registration v1 wire contract now freezes the authenticated endpoints,
  required authoritative count buckets, stable UUID formats, canonical body digest,
  complete linked-member replacement, response outcomes, and receipt/current-state
  reconciliation shapes in `contracts/old-paths-to-bridge.md`.
- Old Paths assigns durable event, registration aggregate, and member UUIDs plus
  monotonic aggregate and member revisions. `RegistrationProjectionPublisher` writes each
  minimized complete projection to `bridge_registration_outbox` in the owned-change
  transaction; Bridge availability is not part of local save transactions.
- Old Paths delivery retries the exact stored message ID and JSON body. Staff with
  `manage-integrations` can inspect pending, retryable, terminal, and delivered state,
  safely retry a stored message, and reconcile aggregate IDs/revisions using a
  separately scoped receipt credential.
- Bridge accepts only `old-paths:registrations:write`, validates the explicitly
  exposed occurrence and linked Bridge person UUIDs, and stores credential-independent
  receipts, canonical body digests, append-only processing attempts, immutable applied
  history, revision gaps, and current complete projections. It creates neither people
  nor attendance from registration evidence.
- Duplicate, changed-body message conflict, stale/out-of-order revision, equal-revision
  conflict, revision-gap apply, cancellation, empty linked-member clearing, credential
  rotation/revocation, terminal remediation/retry, transient failure, invalid response,
  audit sanitation, and staff authorization paths are covered by focused tests.
- The approved synthetic fixture covering active, changed, cancelled,
  empty-linked-member, duplicate, stale, revision-gap, terminal-error, and
  transient-retry cases is byte-identical at
  `tests/Fixtures/old-paths-bridge-registration-v1/registration-projections.json` in
  both repositories.
- Bridge DDEV verification passed: 29 tests, 302 assertions across registration
  projections, staff state, existing occurrence/speaker providers, and credential
  management. Old Paths DDEV verification passed: 111 tests, 873 assertions across
  projection/outbox delivery, guest-data reconciliation, registration/roster,
  canonical membership, guest onboarding, and speaker-attendance workflows.
- Focused Pint checks, fixture comparison, and `git diff --check` passed in both
  repositories. Browser suites, full suites, persistent MariaDB migration rehearsal,
  deployment, credential activation, production import/delivery, archived corrections,
  attendance delivery, group observations, program selections, and webhooks remain
  deferred or outside this capability.

The independently deployable reusable-profile correction unit was also verified on
2026-10-02 without deployment, credential activation, production migration, or
production delivery:

- The frozen v1 contract defines the five allowed reusable fields, one-field review,
  stable UUIDs, normalized canonical digests, exact endpoints and scopes, pending and
  terminal outcome shapes, stale-review behavior, and receipt/outcome polling. The
  approved synthetic fixture is byte-identical in both repositories at
  `tests/Fixtures/old-paths-bridge-profile-correction-v1/profile-corrections.json`
  with SHA-256
  `98a1191ce39ac17dbbe430c583efcf5b937ec7ea8c056ebe7014a7292c9f7ddc`.
- Old Paths writes each immutable minimized proposal body and local correction
  submission in the annual save transaction, never calls Bridge synchronously, and
  keeps event-only and private operational fields local. Admin staff can inspect
  stable delivery IDs and revisions, retry the exact stored message, and reconcile
  pending, accepted, rejected, or superseded outcomes through the existing receipt
  credential.
- Bridge requires `old-paths:profile-corrections:write`, an exposed occurrence, and
  the exact confirmed occurrence/person link. Intake stores pending evidence without
  changing the person. Authorized review rechecks the reusable profile revision and
  prior normalized value; accepted changes use Bridge mutation rules, while rejected,
  superseded, stale, and concurrent decisions preserve immutable proposal and review
  history.
- Exact replay, cross-capability message conflicts, aggregate stale/revision conflicts,
  unknown occurrence/person, forbidden fields, credential rotation/revocation/expiry,
  terminal remediation, Bridge outage, invalid/transient responses, safe audits,
  append-only attempts, staff authorization, profile revision advancement, and
  registration/speaker regressions are covered by focused tests.
- Bridge DDEV verification passed: 42 tests, 454 assertions across profile corrections,
  registration projections, speaker feeds, credential management, registration state,
  and existing phone review. Old Paths DDEV verification passed: 69 tests, 619
  assertions across proposal production/delivery, registration production/delivery,
  speaker import, and people workflows.
- Focused Pint checks, byte-for-byte fixture comparison, migration SQL dry runs, and
  `git diff --check` passed in both repositories. Full suites, browser suites,
  persistent MariaDB migration rehearsal, deployment, credential activation,
  production migration/delivery, and archived registration corrections remain
  deferred.

## Public Intake Evidence

Verified 2026-10-06 without deployment, public proxy cutover, production mail, or
production activation:

- Old Paths provides administrator-controlled event publication, explicit current
  homepage selection, stable published annual URLs, ordered annual speaker snapshots,
  preview, registration-open/closed states, and optimistic publication revisions.
- The public landing and RSVP workflow creates one local registration party with
  scalar contact and organization snapshots, a canonical `registration_members`
  roster, service selections, lodging intent, and an anonymous submission audit. It
  does not infer or create Bridge people or organizations.
- Confirmation mail contains a purpose-limited random management credential stored
  only as a SHA-256 hash. Expiry, revocation, replacement, event/party scoping,
  stale-write protection, retry keys, throttling, honeypot validation, no-referrer and
  no-store headers, and staff issue/revoke controls are implemented and tested.
- Public updates preserve assigned lodging operations, reject unsafe self-provided
  transitions, release room inventory on cancellation, and become stale after staff
  lodging, reconciliation, roster-link, or other public aggregate changes.
- Publication/access history prevents destructive event-package replacement. Local
  speaker-role withdrawal and final Bridge assignment withdrawal remove public
  eligibility without deleting private annual or integration evidence.
- Persistent MariaDB migration and status checks passed, including additive repair of
  a partially applied outbox index migration. The full Old Paths DDEV suite passed:
  573 tests and 5,014 assertions. The focused desktop/mobile Playwright public flow
  passed both scenarios. Focused Pint and `git diff --check` passed.
- Production remains inactive. Required gates include reviewed `TRUSTED_PROXIES`,
  canonical `PUBLIC_OLD_PATHS_URL`, full secure-link log redaction at every proxy and
  origin layer, production mail/support ownership, backup and rollback rehearsal,
  deployment approval, and explicit traffic activation.

## Capability Gates

Apply only gates relevant to the capability being activated. Pull-only imports do
not need an outbound outbox. Manual links and read-only coverage do not need message
receipts. A basic RSVP release does not require Bridge delivery.

Common gates:

- [x] Ownership and field scope still match the ADR.
- [x] Stable IDs and explicit occurrence linkage are verified where required.
- [x] Authorization, credential rotation/revocation, and audit behavior are tested.
- [x] Logs and fixtures contain no credentials or unnecessary personal data.
- [x] Focused provider and consumer scenarios pass through required DDEV commands.
- [ ] Named owners approve activation and capability-specific rollback.

Pull-based speaker feed/import gates:

- [x] A complete feed fixture covers confirmed, changed, and withdrawn assignments.
- [x] Import reruns are idempotent and never match by mutable names.
- [x] Feed revision/cursor and per-assignment outcomes are visible to staff.
- [x] Bridge outage leaves the last approved Old Paths snapshot usable.

Asynchronous Old Paths-to-Bridge mutation gates:

- [x] Complete projection, correction, cancellation, duplicate, stale,
      out-of-order, and remote-outage fixtures are approved.
- [x] Local saves succeed while Bridge is unavailable.
- [x] Staff can inspect receipts, reconcile, and retry failed deliveries.
- [ ] Archived corrections retain original facts and reasons.

Manual staffing-link gates:

- [ ] Staff can add, change, and remove links without changing either owned record.
- [ ] Destination URLs require normal authenticated authorization.
- [ ] Broken or stale links are visible and do not block local work.

Optional read-only coverage gates, if later approved:

- [ ] Responses exclude personal, application, note, and signed-link data.
- [ ] Old Paths distinguishes current, stale, and unavailable coverage from zero.
- [ ] Coverage cannot mutate or complete Old Paths planning work.

## Deferred Decisions

- Engagement scoring from group evidence.
- Bridge attendance and group-observation delivery.
- Public individual check-in.
- Meal attendance and meal headcounts.
- Broad CRM replication.
- Program-selection delivery to Bridge.
- Automated Old Paths/Volunteers link exchange.
- PBC Maverick room inventory or placement.
- Production activation dates and named operators.

## Historical Record

The July Bridge/Coda/Laravel Events rehearsal is preserved in Git history. Its
procedures and remaining action items are not current instructions. The retained
historical contracts are evidence only and must not be activated for Old Paths.

## Update Rules

- Change a status only when the stated evidence exists.
- Link implementation evidence rather than copying sensitive operational output.
- Record blockers and ownership changes promptly.
- Never mark a capability Active based only on generated code or local documentation.
