# Old Paths Cross-Application Status

Last updated: 2026-10-01

The accepted target architecture is [ARCHITECTURE.md](ARCHITECTURE.md). This file
tracks implementation against that decision. It does not reactivate the superseded
Laravel Events, ProcessWire, Coda, or Maverick design.

## Status Definitions

| Status | Meaning |
| --- | --- |
| Accepted | Ownership or contract architecture is approved |
| Planned | Scope is defined but implementation has not started |
| In progress | Active implementation in the owning repository |
| Review | Implementation exists and awaits acceptance |
| Complete | Acceptance criteria and verification pass |
| Active | Approved production exchange is enabled |
| Retired | No longer a target; cleanup may remain |

## Program Summary

| Workstream | Owner | Status | Next gate |
| --- | --- | --- | --- |
| Cross-application ownership ADR | Bridge | Accepted | Keep dependent issues aligned |
| Bridge to Old Paths contract | Bridge / Old Paths | Accepted architecture | Implement and approve fixtures |
| Old Paths to Bridge contract | Old Paths / Bridge | Accepted architecture | Implement durable outbox and Bridge receipts |
| Old Paths and Volunteers contract | Old Paths / Volunteers | Accepted architecture | Implement links before optional coverage API |
| Bridge reusable guest profiles/families | Bridge | Planned | Bridge issues 2 and 3 |
| Bridge handoff and identity APIs | Bridge | Planned | Bridge issues 4 through 6 |
| Old Paths identity/annual roles/party model | Old Paths | Planned | Old Paths issues 2 through 5 |
| Old Paths event context/closeout/preservation | Old Paths | Planned | Old Paths issues 7 through 12 and 22 |
| Old Paths public landing and RSVP | Old Paths | Planned | Old Paths issues 26 and 27 |
| Old Paths guest portal | Old Paths | Planned | Old Paths issue 28 |
| Old Paths Bridge delivery | Old Paths | Planned | Old Paths issues 24 and 25 |
| Volunteer staffing links and coverage | Old Paths / Volunteers | Planned | Volunteers issue 1 and Old Paths issue 29 |
| End-to-end annual rehearsal | All | Planned | Old Paths issue 30 after prerequisites |
| Laravel Events Old Paths integration | Historical repositories | Retired | Separately review safe code/config retirement |
| ProcessWire Old Paths intake | Historical repository | Retired target | Plan public transition when Old Paths intake is ready |
| Coda import and synchronization | Bridge / operations | Retired | Separately remove retired code; no import is planned |
| PBC Maverick lodging integration | Deferred | Planned only if approved later | Define a new Old Paths-owned inventory contract first |

## Contract Status

| Contract | Status | Provider implementation | Consumer implementation |
| --- | --- | --- | --- |
| Bridge to Old Paths Proposed v1 | Accepted architecture | Planned | Planned |
| Old Paths to Bridge Proposed v1 | Accepted architecture | Planned | Planned |
| Old Paths and Volunteers Proposed v1 | Accepted architecture | Planned | Planned |
| Events to Bridge v2 | Retired target | Historical implementation exists | Historical implementation exists |
| Events to Maverick Draft v1 | Retired target | Historical implementation exists | Historical implementation exists |

No Proposed v1 contract is active. Architecture acceptance approves the semantics,
not production credentials, deployments, imports, migrations, or data changes.

## Activation Gates

Before any new contract becomes Active:

- [ ] Stable provider IDs exist for every exchanged aggregate.
- [ ] The Old Paths event is explicitly mapped to one Bridge `EventYear`.
- [ ] Both owners approve request, response, error, correction, and retraction
      fixtures.
- [ ] Authorization scopes, credential rotation, and audit behavior are tested.
- [ ] Business idempotency survives retries and credential rotation.
- [ ] Out-of-order and stale revisions cannot reverse newer state.
- [ ] Person merge redirects and deletion tombstones are tested.
- [ ] Archived-event corrections preserve the original facts.
- [ ] Local saves succeed while the remote application is unavailable.
- [ ] Staff can see, reconcile, and retry failed deliveries.
- [ ] Logs and fixtures contain no credentials or unnecessary personal data.
- [ ] Each repository's focused and regression suites pass using its required DDEV
      commands.
- [ ] Named operational owners approve activation and rollback.

## Explicit Decisions Still Deferred

- Engagement scoring from group evidence.
- Public individual check-in.
- Meal attendance and meal headcounts.
- Broad CRM replication.
- PBC Maverick room inventory or placement integration.
- Production cutover dates and named operators.

## Historical Work

Previous local implementations and rehearsals for Laravel Events, Coda, and PBC
Maverick remain useful evidence about idempotency, retry, review, and continuous
stay concerns. They do not establish current ownership and must not be activated
for Old Paths under the superseded contracts.

The historical detail is retained in:

- [Events to Bridge](contracts/events-to-bridge.md)
- [Events to Maverick](contracts/events-to-maverick.md)
- [Bridge rehearsal](BRIDGE_REHEARSAL.md)
- Repository history before this architecture decision

## Update Rules

- Change a status only when the stated evidence exists.
- Link implementation evidence rather than copying sensitive operational output.
- Record blockers and ownership changes promptly.
- Never mark a contract Active based only on generated code or local documentation.
