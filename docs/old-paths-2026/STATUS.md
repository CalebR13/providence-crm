# Old Paths Cross-Application Status

Last updated: 2026-10-02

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
| Pull-based confirmed-speaker feed/import v1 | Bridge / Old Paths | Accepted architecture | Implement feed and idempotent reviewed import |
| Complete registration projections | Old Paths / Bridge | Accepted architecture | Implement asynchronous outbox, consumer receipts, and complete-projection fixtures |
| Reusable-profile correction proposals | Old Paths / Bridge | Accepted architecture | Approve field ownership and review outcomes |
| Bridge attendance/group-observation delivery | Old Paths / Bridge | Deferred | Keep basic party/service attendance local to Old Paths |
| Manual Old Paths/Volunteers links | Old Paths / Volunteers | Accepted architecture | Add stable reference fields and staff-managed links |
| Read-only staffing coverage | Volunteers / Old Paths | Deferred optional | Define only after manual links have a concrete coverage need |
| Old Paths annual identity, roles, and party model | Old Paths | Complete locally | Deployment and production acceptance remain separate |
| Old Paths public landing, RSVP, and guest access | Old Paths | Planned by owning workstreams | Verify each capability independently |
| End-to-end annual rehearsal | All | Planned | Rehearse only capabilities included in the release |
| Laravel Events Old Paths integration | Historical repositories | Retired | Separately review safe code/config retirement |
| ProcessWire Old Paths intake | Historical repository | Retired target | Transition only when Old Paths public intake is accepted |
| Coda import and synchronization | Bridge / operations | Retired | No new import; cleanup needs separate review |
| PBC Maverick lodging integration | Deferred | Not approved | Define a new Old Paths-owned contract if needed |

## Contract Status

| Contract | Status |
| --- | --- |
| Bridge to Old Paths Proposed v1 | Capability 1 implemented and verified; inactive |
| Old Paths to Bridge Proposed v1 | Accepted architecture; inactive |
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

## Capability Gates

Apply only gates relevant to the capability being activated. Pull-only imports do
not need an outbound outbox. Manual links and read-only coverage do not need message
receipts. A basic RSVP release does not require Bridge delivery.

Common gates:

- [ ] Ownership and field scope still match the ADR.
- [ ] Stable IDs and explicit occurrence linkage are verified where required.
- [ ] Authorization, credential rotation/revocation, and audit behavior are tested.
- [ ] Logs and fixtures contain no credentials or unnecessary personal data.
- [ ] Focused provider and consumer scenarios pass through required DDEV commands.
- [ ] Named owners approve activation and capability-specific rollback.

Pull-based speaker feed/import gates:

- [ ] A complete feed fixture covers confirmed, changed, and withdrawn assignments.
- [ ] Import reruns are idempotent and never match by mutable names.
- [ ] Feed revision/cursor and per-assignment outcomes are visible to staff.
- [ ] Bridge outage leaves the last approved Old Paths snapshot usable.

Asynchronous Old Paths-to-Bridge mutation gates:

- [ ] Complete projection, correction, cancellation, duplicate, stale,
      out-of-order, and remote-outage fixtures are approved.
- [ ] Local saves succeed while Bridge is unavailable.
- [ ] Staff can inspect receipts, reconcile, and retry failed deliveries.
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
