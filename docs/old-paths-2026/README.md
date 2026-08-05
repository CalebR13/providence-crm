# Old Paths 2026 Integration Blueprint

Status: Bridge, Maverick, and Events implementations are under review; local DDEV exchanges and shared fixtures pass, while concurrency rehearsal, legacy-export migration rehearsal, contract freeze, and rollout remain pending
Last updated: 2026-07-31
Coordinating repository: Providence CRM (Bridge)

## Purpose

This directory is the cross-repository source of truth for moving Old Paths outreach, RSVP operations, and lodging fulfillment out of the current manual email-to-Coda workflow.

Bridge coordinates the initiative, but it does not become the source of truth for every domain. Application code, database migrations, and tests remain authoritative for implementation details inside each repository.

Related documents:

- [Implementation status](STATUS.md)
- [Events-to-Bridge contract](contracts/events-to-bridge.md)
- [Events-to-Maverick contract](contracts/events-to-maverick.md)
- [Cutover runbook](CUTOVER.md)
- [Bridge migration and import rehearsal](BRIDGE_REHEARSAL.md)

## Finding Repository Documentation

From the shared `/home/graphicsman/repos` workspace, use this map when tracing an integration across repositories:

- Bridge canonical docs: `providence-crm/docs/old-paths-2026/`.
- Maverick implementation and continuous-stay policy: `pbc-maverick-portal/docs/architecture/guest-continuous-stays.md`.
- Events model, clean-event strategy, and hotel fulfillment: `events.nwbbc.com/plans/old-paths-2026-existing-model.md`.
- Events provider implementation: `events.nwbbc.com/app/Services/Bridge/` and `events.nwbbc.com/app/Services/Maverick/`.
- Maverick provider implementation: `pbc-maverick-portal/app/Modules/Guest/Services/` and `pbc-maverick-portal/routes/integrations.php`.
- Bridge consumer implementation: `providence-crm/app/Services/EventsNwbbcClient.php` and `providence-crm/app/Services/EventsBridgeSnapshotImporter.php`.
- Shared synthetic fixtures: `events.nwbbc.com/tests/Fixtures/` and mirrored provider/consumer fixture paths in the other repositories.

The legacy production/reference application is `eventful-pw` under `/home/graphicsman/repos`. There is no Laravel Events production database; Events rehearsal uses an isolated Laravel database populated from a safe legacy ProcessWire export.

## Goals

- Give staff separate, reusable outreach campaigns for Old Paths 2026, Old Paths 2027, Youth Conference, Teen Week, and other ministry efforts.
- Assign campaign contacts to staff and preserve calls, outcomes, notes, and follow-up history.
- Capture structured party and attendee data directly from a public RSVP.
- Answer operational questions about total attendance, age groups, gender, services attended, cancellations, and lodging.
- Create qualifying lodging requests in PBC Maverick without manual re-entry.
- Preserve one canonical owner for each kind of data.
- Deliver the work systematically, one primary repository at a time. Draft implementations may prove fixtures, but no integration is enabled in production until its contract is frozen.

## Non-Goals

- Do not recreate the entire Old Paths Coda document in Bridge or Events.
- Do not turn Bridge into a registration, room-assignment, or conference-planning application.
- Do not turn Events into a relationship-management or calling application.
- Do not turn Maverick into an RSVP or outreach system.
- Do not build an Old Paths-only standalone application.
- Do not add a permanent two-way Coda synchronization.
- Do not replace flexible session planning, video planning, planning-book content, or after-action work currently suited to Coda.

## Current Workflow And Data

The current Old Paths form on `nwbbc.com` sends email and stores a ProcessWire FormBuilder entry. Staff manually transcribe it into Coda.

The inspected Old Paths Coda document currently combines several domains:

- 271 prospective attendees with staff assignments, call dates, verbal outcomes, notes, alumni information, and do-not-call state.
- 134 party-level RSVPs.
- 407 attendee rows connected to those RSVPs.
- Six service records used to calculate attendance and demographic counts.
- Providence lodging requests, room assignments, and confirmation tracking.
- Conference sessions, video planning, planning-book content, and after-action work.

The current public form also has a known date-label risk: its FormBuilder attendance labels reference September 22-25, 2025 while the page itself is configured for September 21-24, 2026. This must be corrected if the legacy form remains open before cutover.

## System Boundaries

| System | Canonical responsibility | Explicitly not responsible for |
| --- | --- | --- |
| Bridge CRM | People, churches, outreach campaigns, staff assignment, calls, follow-ups, campaign conversion, imported event participation summaries | Public RSVP editing, party operations, room assignment, conference planning |
| Laravel Events | Events, configurable services, public RSVP, parties, attendees, service selections, demographic reports, cancellations, exports, check-in, and private alumni hotel reservations | Calling lists, relationship history, college room inventory |
| PBC Maverick Portal | College lodging eligibility review, lodging program state, continuous stays, PBC room placement, approval, confirmations, occupancy, and housekeeping | Event RSVP, hotel reservations, campaign assignment, marketing contacts |
| NWBBC ProcessWire site | Public event marketing page and transition link to the registration owner | Canonical RSVP persistence after cutover |
| Coda | Flexible conference planning that does not warrant productized workflow | Canonical 2026 prospect, RSVP, attendee, or lodging records after cutover |

## Core Principles

- A recurring event, a yearly event occurrence, an outreach campaign, an RSVP, and actual attendance are separate facts.
- Campaign state must be scoped to one campaign. It must not overwrite global recruiting state.
- Registration and attendance remain canonical in Events and are projected into Bridge.
- Calls remain canonical activities in Bridge. They are not copied into Events.
- College lodging requests remain canonical in Maverick. Events owns RSVP lodging submissions and private hotel fulfillment, while exposing only the approved coarse college-lodging synchronization state to Bridge.
- Integrations use stable external identifiers and idempotent writes.
- Public RSVP success must not depend on Maverick being available synchronously.
- Sensitive lodging notes are not copied into Bridge.
- Event and lodging selections are defined by data, not hard-coded year-specific labels.
- Cross-system behavior changes require a contract update before implementation changes.

## Canonical Terms

| Term | Meaning |
| --- | --- |
| Event | A reusable series in Bridge, such as Old Paths Conference |
| Event year | A dated annual occurrence in Bridge, such as Old Paths 2026 |
| Event record | The dated occurrence owned by Laravel Events |
| Service | An event-defined, RSVP-selectable time block, such as Monday PM or Tuesday AM |
| Campaign | One outreach effort, optionally linked to a Bridge event year |
| Campaign member | A person being contacted in one campaign; current church context comes from the person's canonical home church |
| Registration | One RSVP party and its primary contact in Events |
| Party member | One expected attendee within a registration |
| Lodging program | The eligibility and promise represented by a lodging selection |
| Continuous stay | One check-in/check-out interval for which every intervening night remains reserved and chargeable |

## Target Data Flow

```text
Bridge campaign and assigned caller
             |
             | sends prospect to public RSVP
             v
NWBBC Old Paths marketing page
             |
             v
Laravel Events RSVP
       |             |
       |             | qualifying lodging selection
       |             v
       |       queued idempotent request
       |             |
       |             v
       |       PBC Maverick Portal
       |
       | versioned registration snapshot
       v
Bridge event participation and campaign conversion
```

## Outreach Campaigns In Bridge

Recruiting remains a separate admissions pipeline. Do not add event years, additional owner columns, or event-specific stages to `recruiting_profiles`.

The initial campaign domain should support:

- `campaigns`: name, purpose/type, optional `event_year_id`, active dates, and status.
- `campaign_stages`: campaign-specific stage definition, ordering, terminal state, and reporting category.
- `campaign_members`: campaign, person, current stage, source, and active/suppression state. It does not snapshot a church; `Person.homeChurch` is canonical for current campaign display, filtering, export, and new call targeting.
- `campaign_assignments`: assigned staff member, role, assignment period, and assigning actor.
- Append-only campaign stage and assignment events.
- Activity targets or equivalent links that associate calls with both the canonical person and campaign member.

Initial Old Paths stages:

- Not contacted
- Attempted
- Maybe
- Verbal yes
- Verbal no
- Registered
- Do not call

Calls and notes must remain distinct:

- A call is a dated activity with outcome and optional follow-up date.
- A note is internal context and does not count as contact.
- `Registered` is normally derived from an Events registration matched to the campaign contact.
- Do-not-call suppression must survive assignment changes and must not be represented only by a filtered view.

## Public RSVP Requirements

### Asked Of Every Party

- Primary contact first and last name.
- Primary contact email and phone.
- Whether the primary contact is attending; if attending, the contact must also appear exactly once as a party member.
- Current ministry role.
- Church or ministry name and location sufficient for matching.
- Party members and demographics.
- Services the whole party plans to attend.
- Lodging selection.
- General event needs or comments.

Current ministry role and church/ministry are registration/contact-level fields. They are not requested separately for every spouse or child.

### Party Members And Demographics

Party members are collected for every registration, regardless of lodging selection.

Each member requires:

- First and last name.
- Gender.
- Age on the event start date for anyone age 18 or younger.
- An adult marker for anyone age 19 or older instead of requiring an exact adult age or birthdate.

The RSVP must support operational totals for:

- Total people.
- Adults age 19 and older.
- Ages 13-18.
- Ages 4-12.
- Ages 0-3.
- Men and boys.
- Women and girls.

Age is an event-time snapshot unless Events deliberately links the attendee to a person with a birthdate. Reports must not silently recalculate a submitted age against the current date.

### Services

Services are first-class event configuration, not fixed form fields or generic free-text answers.

Each service has at least:

- Stable identifier.
- Event identifier.
- Name.
- Start date/time.
- End date/time.
- Location when applicable.
- Display order.
- RSVP-selectable and active flags.

Old Paths typically includes:

- Monday PM.
- Tuesday AM.
- Tuesday PM.
- Wednesday AM.
- Wednesday PM.
- Thursday AM/afternoon.

The exact names and times come from the event configuration. Service selections apply to the entire party for the initial implementation. Reports count every active party member in each service selected by that registration.

Service attendance and lodging nights are independent. A party may leave during the event and return later.

## Lodging Programs And Rules

Lodging is not one generic boolean. The selected value must be one of these stable program keys:

| Program key | Public meaning | Create Maverick request | Promise |
| --- | --- | --- | --- |
| `alumni_ministry_guaranteed` | Providence graduate currently in ministry who needs lodging | Yes | Free lodging is guaranteed at PBC or an area hotel; a PBC room itself is not guaranteed |
| `full_time_ministry_waitlist` | Full-time Christian ministry worker requesting the PBC waitlist | Yes | Request is reviewed; lodging is free while available and is not guaranteed |
| `self_provided` | Party handles its own lodging | No | No lodging request or placement |

Eligibility is self-attested on the public form and reviewed by staff in Maverick.

### Asked Only For A Lodging Request

- Check-in and check-out dates within the event-defined lodging window.
- Number of rooms requested.
- Special lodging needs.
- Eligibility attestation.
- Providence graduation year, only for `alumni_ministry_guaranteed`.

The public form uses one check-in and one check-out date. Every intervening night remains reserved and chargeable, including nights when a guest temporarily leaves and returns.

Example:

```json
{
  "check_in": "2026-09-21",
  "check_out": "2026-09-24"
}
```

This reserves the nights of September 21, 22, and 23. Temporary absence does not release an intervening night or reduce the chargeable stay.

### Submission Reliability

Events commits the RSVP before attempting external lodging delivery.

Lodging integration states in Events should include:

- `not_requested`
- `queued`
- `submitted`
- `retrying`
- `failed`
- `cancelled`

A queued job sends the idempotent request. Temporary Maverick failure must not lose or roll back the RSVP. Exhausted retries must create an actionable staff alert.

Program-status downtime also does not block RSVP intent. Events may use a recent successful status when available; otherwise it accepts qualifying lodging intent, records visible queued delivery state, and lets Maverick perform authoritative policy validation when delivery resumes. A known closed program remains unavailable with Maverick's configured message.

## Continuous Stay Policy

Maverick remains intentionally based on one continuous arrival/departure interval. The room stays reserved and chargeable for the complete interval even when a guest temporarily leaves. This preserves the existing date-change, room availability, approval, check-in/out, housekeeping, cost, and notification lifecycle.

The Events integration must use Maverick's lifecycle-aware date service and may not update request dates through a generic record update.

## Future Lodging Program Availability

Maverick owns college room inventory and the decision to offer or close a college lodging program. Events must not independently infer waitlist policy from a room count. Events owns hotel reservation operations for an eligible alumni guarantee; hotel details are never sent to Maverick or Bridge.

The first implementation may expose a manual Maverick setting for each program:

- `open`
- `limited`
- `closed`

Events displays the status and message returned by Maverick. The alumni guarantee remains available because hotel overflow is part of the promise. The full-time ministry waitlist may be disabled with an explanation when it is highly unlikely to clear.

A later Maverick implementation may calculate or recommend status using:

- Rooms continuously available for the requested stay.
- Nightly availability.
- Confirmed and relevant tentative holds.
- Rooms unavailable for guests or under maintenance.
- Existing waitlist length.
- Expected cancellations or hotel overflow.
- A configurable safety buffer and manual override.

The API should expose both nightly counts and rooms continuously available for the complete stay. A high count on one night does not make a room available for the whole interval.

## Coda Migration

There will be no permanent bidirectional Coda sync.

The Bridge importer should:

- Support dry-run before writes.
- Import Coda prospects into the Old Paths 2026 campaign.
- Preserve Coda row IDs through `external_references` or an equivalent source mapping.
- Match people and churches conservatively.
- Route ambiguous person matches through review.
- Map staff assignment, verbal status, notes, last-call facts, spouse context, alumni year, prior attendance context, and do-not-call state where meaningful.
- Avoid copying year-specific Coda formulas directly into durable CRM fields.
- Produce source, created, matched, skipped, and review totals for reconciliation.

Historical Coda RSVP data is not automatically migrated. It mixes years and should only be imported if a defined historical reporting need is approved.

Coda may remain active for flexible session and planning-book work after prospect and RSVP cutover.

## Repository Sequence

Implementation proceeds one primary repository at a time:

1. Freeze this blueprint and both integration contracts in Bridge.
2. Complete Bridge campaigns, activity behavior, Coda import, and mocked Events synchronization.
3. Complete the Maverick continuous-stay lodging API, lodging-program status API, and lifecycle/concurrency hardening.
4. Complete Laravel Events RSVP, services, reports, exports, Bridge snapshot, and Maverick client.
5. Make the small NWBBC website cutover.
6. Run one planned end-to-end integration and migration rehearsal.

A documentation-only status update in Bridge follows each repository milestone. This does not reopen feature development in Bridge.

## Contract Governance

- The files in `contracts/` begin as Draft v1.
- Both sides of a contract must review it before it is marked Frozen v1.
- Stable keys, enum values, identifier semantics, and cancellation behavior do not change silently.
- A backward-incompatible change requires a new contract version or coordinated pre-production change before either side deploys.
- Each repository keeps contract fixture tests using representative payloads.
- The integration pass verifies live behavior against the frozen fixtures.

## Security And Privacy

- Rotate the Coda API token exposed during planning before implementation begins.
- Never commit Coda, Events, Bridge, or Maverick credentials.
- Use scoped service credentials for each integration.
- Keep public RSVP anti-abuse and rate limiting in place.
- Do not expose internal room numbers, guest notes, waitlist identities, or staff review details through public availability responses.
- Do not copy special lodging needs into Bridge.
- Audit integration creates, updates, cancellations, retries, and actor/source identity.

## Decision Log

| Date | Decision |
| --- | --- |
| 2026-07-29 | Bridge owns outreach campaigns; recruiting remains separate. |
| 2026-07-29 | Laravel Events is the long-term RSVP and event-operations owner. |
| 2026-07-29 | Maverick owns lodging review, availability policy, placement, and stay lifecycle. |
| 2026-07-29 | Coda remains available for flexible planning but not canonical 2026 prospect/RSVP/lodging data after cutover. |
| 2026-07-29 | Party members and demographics are required regardless of lodging. |
| 2026-07-29 | Current ministry role and church/ministry are required for every registration. |
| 2026-07-29 | Service selections apply to the whole party in the initial implementation. |
| 2026-07-29 | Minor age and gender are collected; adults use an adult marker rather than required exact age. |
| 2026-07-29 | Lodging uses one continuous check-in/check-out interval; every intervening night remains reserved and chargeable. |
| 2026-07-29 | Alumni-in-ministry lodging is guaranteed at PBC or a hotel, subject to staff eligibility review. |
| 2026-07-29 | Full-time ministry lodging is a non-guaranteed waitlist, subject to staff eligibility review. |
| 2026-07-29 | Split stays within one Maverick request are intentionally unsupported; temporary absence does not release an intervening night or reduce the chargeable stay. |
| 2026-07-30 | Maverick status downtime does not block RSVP intent; Events accepts and visibly queues qualifying lodging delivery for retry. |
| 2026-07-30 | Old Paths 2026 uses a new clean Laravel Events record; populated/imported events are not converted. |
| 2026-07-30 | Events owns alumni hotel reservation status and private details; Maverick represents college lodging only. |
| 2026-07-30 | After Maverick approval or placement, Events may update contact details and special lodging needs only. |
| 2026-07-30 | Bridge and Laravel Events use a coordinated v2 cutover; Laravel does not add legacy v1 routes. |
| 2026-07-31 | Campaign enrollment no longer snapshots church state; `campaign_members.church_id` is removed and the person's current `homeChurch` is canonical. Historical activity church targets remain unchanged. |
