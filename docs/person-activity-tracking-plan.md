# Person Activity Tracking Plan

## Goal

Build a coherent activity system that tracks real-world interactions and events without relying on legacy Pipedrive `last_activity_date` metadata. Pipedrive last-activity data is not meaningful and should be discarded entirely.

## Principles

- `Activity` means a logged real-world touch: call, text, email, meeting, visit, tour stop, web touch, purchase, or similar.
- Events and event participation stay in the Events domain. They should not be duplicated as fake `Activity` rows.
- Notes are internal context, not activity.
- Profile, stage, church, tag, merge, and import changes are metadata/history, not real-world activity.
- Person and church timelines should aggregate canonical records from multiple tables.
- Dashboards and stale-recruiting logic should use derived projections from canonical records, not imported source metadata.

## New Projections

- `people.last_contacted_at`: latest communication-style activity targeted to the person.
- `people.last_engagement_at`: latest real-world engagement targeted to the person, including activities, event registration/attendance, and speaker usage.
- `people.last_timeline_at`: latest timeline-visible item, including notes and metadata changes.

The old `people.last_activity_date` is removed and not migrated.

## Canonical Timeline Sources

- `activities` plus `activity_targets` for manually logged or imported real-world touches.
- `notes` for authored internal context.
- `event_attendances` for current event participation state.
- `event_attendance_status_events` for participation lifecycle events such as registered and attended.
- `event_speakers` for guest speaker usage/status.
- `church_affiliations` for church and role history.
- `person_change_events` for meaningful CRM metadata changes.
- `person_merges` for duplicate merge history.

## Event Registration And Attendance

Registration and attendance are separate real-world facts with separate dates. The current attendance row should represent the current participation state, while status-history rows represent timeline facts.

Example:

- `event_attendances`: one row for John Smith at Youth Conference 2026, current status `attended`.
- `event_attendance_status_events`: one row for `registered` at the registration date.
- `event_attendance_status_events`: one row for `attended` at the check-in or event date.

The person timeline should render both facts without creating duplicate `activities` rows.

## Metadata History

Record meaningful CRM changes in `person_change_events`:

- Person created.
- Recruiting profile created, deactivated, reactivated, or converted.
- Recruiting stage changed.
- Recruiter changed.
- Academic status changed.
- Ministry role changed.
- Church affiliation corrected, started, ended, or changed.
- Tags added or removed.
- Guest speaker profile created.
- Person merged.
- External source linked.
- Important fields filled by imports.

Do not show noisy technical changes in the default timeline. Metadata entries should be filterable separately from real-world activity.

## Timeline UI

Person timelines should support filters:

- All
- Activity
- Communications
- Events
- Notes
- Profile Changes
- System

Person drawer cards should load limited recent activity instead of building the whole timeline. Church pages should receive the same treatment: church notes, church-targeted activities, church-level event participation, and affiliation changes.

## Dashboard Semantics

- Recruiting quiet/attention logic uses `last_contacted_at`.
- Person headers use `last_engagement_at`.
- Metadata changes do not reset quietness.
- Notes do not count as contact or engagement.

## Implementation Phases

1. Add schema for projections, event participation status history, and person change events.
2. Remove all application references to `last_activity_date`.
3. Backfill status-history rows and projection timestamps from canonical records only.
4. Add services to record person history and recalculate projections.
5. Update activity, event attendance, speaker, profile, church, tag, merge, and import write paths.
6. Replace timeline assembly with a unified service that aggregates canonical records.
7. Update person/church/event views, dashboards, exports, seeders, and tests.
8. Add focused tests for projections, event lifecycle history, timelines, and Pipedrive cleanup.

## Tradeoff

Creating `Activity` rows for event registrations or attendance would make timeline rendering simpler, but it would duplicate source-of-truth facts and make imports, counts, edits, and status changes confusing. The safer design keeps domain records canonical and builds timeline views from them.
