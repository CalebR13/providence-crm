# Old Paths Cross-Application Architecture

Status: Accepted architecture; capabilities activate independently

Last updated: 2026-10-02

Coordinating repository: Bridge

## Purpose

This directory is the cross-repository source of truth for the boundaries among
Bridge, Old Paths, and Volunteers. It defines the smallest approved exchanges;
repository code remains authoritative for current implementation.

## Canonical Documents

- [Architecture decision](ARCHITECTURE.md): ownership, identity, lifecycle, and
  integration rules.
- [Implementation status](STATUS.md): capability status and remaining gates.
- [Bridge to Old Paths](contracts/bridge-to-old-paths.md): integrated occurrence
  lookup and pull-based confirmed-speaker feed/import v1.
- [Old Paths to Bridge](contracts/old-paths-to-bridge.md): asynchronous complete
  registration projections and reusable profile-correction proposals v1.
- [Old Paths and Volunteers](contracts/old-paths-volunteers.md): manually curated
  stable links and a possible later read-only coverage endpoint.
- [Cutover](CUTOVER.md): capability-specific rehearsal, activation, and rollback.

## System Summary

Bridge remembers the relationship. Old Paths runs the annual visit. Volunteers
staffs the work.

| System | Owns | Does not own |
| --- | --- | --- |
| Bridge | Durable people/churches, families, reusable guest profiles, campaigns, confirmed speaker pipeline, event series and occurrence identity/dates/location | RSVP operations, guest hosting, annual schedules, lodging, volunteer assignments |
| Old Paths | Annual participants/roles, public landing and RSVP, registration parties and rosters, basic local party/service attendance, attendee/guest program, hosting, travel, lodging, publication, planning accountability | Durable CRM relationships, calling campaigns, volunteer applications and assignments |
| Volunteers | Applications, event volunteers, staffing slots, assignments/responses, workforce agenda | Attendee registration, guest profiles, attendee program, planning completion |

PBC Maverick lodging inventory integration is deferred. Old Paths remains the
canonical owner of lodging intent and guest-facing lodging workflows.

## Approved Capabilities

1. A local Old Paths event can be explicitly linked to one Bridge integrated
   occurrence (`EventYear`). Dates and location are then refreshed from Bridge.
2. Old Paths pulls a complete v1 feed of confirmed speaker assignments and imports
   reviewed projections. Bridge does not push speaker messages to Old Paths.
3. Old Paths can asynchronously deliver complete current registration projections
   and one-field reusable-profile proposals to Bridge for explicit review and
   pull-based outcome polling.
4. Staff manually maintain stable Old Paths/Volunteers links. A privacy-safe,
   read-only coverage lookup may be added later without creating bidirectional
   messaging.

Each capability can be implemented, tested, activated, disabled, and rolled back
without waiting for the others.

## Superseded Architecture

The July 2026 blueprint assigned Old Paths work to Laravel Events, ProcessWire,
Coda, and PBC Maverick. That target is retired. Old Paths now owns public RSVP and
annual operations; Coda is not an import or synchronization source; Maverick is
deferred. Historical contracts and rehearsal evidence remain in Git history and
must not be used as implementation instructions.

The retained historical contracts below are clearly marked and are not active:

- [Events to Bridge](contracts/events-to-bridge.md)
- [Events to Maverick](contracts/events-to-maverick.md)

## Core Invariants

- One local Old Paths event links explicitly to one Bridge integrated occurrence.
- Bridge UUIDs identify linked durable people and churches; names do not.
- Old Paths annual roles are additive and independent.
- Registration contact fields are scalar snapshots, not person identity. The
  `registration_members` records are the canonical attendance roster; household
  membership does not imply party membership or attendance.
- Ordinary attendees remain local unless staff explicitly reviews and promotes
  them.
- Basic party/service recorded attendance remains local to Old Paths. Attendance or
  group-observation delivery to Bridge is deferred.
- Old Paths approves and serves annual public speaker snapshots.
- Volunteers coverage never completes Old Paths planning work.
- A remote outage does not block valid local operational saves.
- Durable message IDs, outboxes, retries, stale-revision handling, and receipt
  reconciliation apply to asynchronous mutations, not pull-only or manually linked
  capabilities.

## Change Rules

- Update the relevant active contract before implementing an incompatible exchange.
- Keep user requirements distinct from later recommendations.
- Activate only the capability whose contract, scopes, fixtures, and rollback have
  been approved by both owners.
- Keep credentials and personal data out of documentation and fixtures.
- Do not infer permission for imports, deployment, cleanup, or data deletion from
  an architecture decision.
- Record ownership changes in [ARCHITECTURE.md](ARCHITECTURE.md) and implementation
  movement in [STATUS.md](STATUS.md).
