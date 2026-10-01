# Old Paths Cross-Application Architecture

Status: Architecture accepted; implementation pending

Last updated: 2026-10-01

Coordinating repository: Bridge

Roadmap: [Old Paths issue 1](https://github.com/nbbc/oldpaths.nwbbc.com/issues/1)

## Purpose

This directory is the cross-repository source of truth for the relationship among
Bridge, Old Paths, and Volunteers. It defines ownership and narrow exchange
contracts before those applications independently change identity, registration,
speaker, attendance, schedule, or staffing models.

## Canonical Documents

- [Architecture decision](ARCHITECTURE.md): ownership, identity, lifecycle,
  authorization, corrections, and worked examples.
- [Implementation status](STATUS.md): current workstreams and activation gates.
- [Bridge to Old Paths](contracts/bridge-to-old-paths.md): occurrence mapping,
  speaker handoff, profile snapshots, withdrawals, and identity resolution.
- [Old Paths to Bridge](contracts/old-paths-to-bridge.md): registration facts,
  profile correction proposals, group evidence, and retractions.
- [Old Paths and Volunteers](contracts/old-paths-volunteers.md): staffing context,
  stable links, and coarse coverage.
- [Cutover and rehearsal](CUTOVER.md): future activation sequence and recovery
  requirements.

## System Summary

Bridge remembers the relationship. Old Paths runs the annual visit. Volunteers
staffs the work.

| System | Owns | Does not own |
| --- | --- | --- |
| Bridge | Durable people/churches, families, reusable guest profiles, campaigns, speaker pipeline, event series and annual occurrence identity/dates/location | RSVP operations, guest hosting, annual schedules, lodging, volunteer assignments |
| Old Paths | Annual participation/roles, public landing and RSVP, parties, attendee/guest program, hosting, travel, lodging, publication, group observations, planning accountability | Durable CRM relationships, calling campaigns, volunteer applications and assignments |
| Volunteers | Applications, event volunteers, staffing slots, assignments/responses, workforce agenda | Attendee registration, guest profiles, attendee program, planning completion |

PBC Maverick lodging inventory integration is deferred. Old Paths remains the
canonical owner of lodging intent and guest-facing lodging workflows if a future
inventory integration is approved.

## Superseded Architecture

The July 2026 blueprint assigned Old Paths work to Laravel Events, ProcessWire,
Coda, and PBC Maverick. That target is superseded:

- Old Paths replaces Laravel Events for public RSVP and annual operations.
- Old Paths replaces ProcessWire for the event landing page and public intake.
- Coda is retired and will not be imported or synchronized.
- Old Paths owns lodging; PBC Maverick integration is deferred.
- Existing integration code is retired but requires separately reviewed cleanup.

The following files are retained as historical records only:

- [Events to Bridge](contracts/events-to-bridge.md)
- [Events to Maverick](contracts/events-to-maverick.md)
- [Bridge rehearsal](BRIDGE_REHEARSAL.md)

They must not be used as requirements for new implementation.

## Core Invariants

- One Old Paths occurrence maps explicitly to one Bridge `EventYear`.
- Bridge remains canonical for occurrence dates and location.
- Bridge UUIDs identify linked durable people and churches; names do not.
- Old Paths annual roles are additive and independent.
- A registration organizer need not attend.
- Household membership does not imply party membership or attendance.
- Ordinary attendees remain local unless staff reviews and promotes them.
- Group-seen evidence never becomes named-person attendance.
- Old Paths approves and serves annual public speaker snapshots.
- Volunteers coverage does not complete Old Paths planning work.
- Corrections, cancellations, withdrawals, and retractions are explicit retained
  facts, not hard deletion or disappearance from a snapshot.
- Integrations use stable IDs, monotonic revisions, durable message IDs, narrow
  scopes, retries, reconciliation, and merge/tombstone handling.
- A remote outage must not block a valid local RSVP or operational save.

## Repository Map

From the shared workspace:

- Bridge: `bridge.nwbbc.com`
- Old Paths: `old-paths`
- Volunteers: `volunteers.nwbbc.com`

Repository code and migrations remain authoritative for current implementation.
The ADR is authoritative for the approved target boundary. If implementation and
the ADR differ, record the gap in `STATUS.md` rather than silently changing either
system's ownership.

## Change Rules

- Update the relevant contract before implementing an incompatible exchange.
- Keep user requirements distinct from later recommendations.
- Do not activate a Proposed contract until both owners approve identifiers,
  scopes, revisions, enums, retries, merge behavior, and fixtures.
- Keep production credentials and personal data out of documentation and fixtures.
- Do not infer permission for production imports, cleanup, deployment, or data
  deletion from an architectural decision.
- Record any changed ownership decision in `ARCHITECTURE.md`, dependent issues,
  and this index.
