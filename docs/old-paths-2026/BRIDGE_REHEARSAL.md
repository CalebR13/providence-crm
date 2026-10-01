# Bridge Migration And Import Rehearsal

Status: Historical; Coda and Laravel Events activation is retired
Last updated: 2026-07-29

> This document preserves evidence from the July 2026 rehearsal. Do not run its
> Coda import or Laravel Events procedures for the current Old Paths architecture.
> See [ARCHITECTURE.md](ARCHITECTURE.md) and [CUTOVER.md](CUTOVER.md) for the
> accepted target and future rehearsal.

This procedure verifies the Bridge campaign schema and reviewed import workflows before production deployment. Never run it against production directly, and never create the clone with a fresh migration, database wipe, or seed command.

## Required Inputs

- A recent production-sized Bridge database clone in an isolated environment.
- The production database engine and version.
- An approved maintenance or online-DDL lock-time threshold.
- A rotated, read-only Coda credential or approved immutable Coda export.
- A synthetic Events v2 provider fixture after provider contract review.
- Named Bridge migration, import-review, and operational-acceptance owners.

## Schema Preflight

1. Confirm the environment is the isolated clone, not production.
2. Record database engine/version, database size, and row counts for `activities`, `event_attendances`, `import_review_items`, and `people`.
3. Run `ddev php artisan migrate:status` and save the non-sensitive output.
4. Run `ddev php artisan migrate --pretend` and review every statement.
5. Audit duplicate non-null activity source keys before considering a future unique index:

```sql
SELECT source, source_reference, COUNT(*) AS duplicate_count
FROM activities
WHERE source IS NOT NULL AND source_reference IS NOT NULL
GROUP BY source, source_reference
HAVING COUNT(*) > 1;
```

The implementation currently adds a regular `(source, source_reference)` index, not a unique constraint.

## Clone Migration

1. Take and verify a restorable clone snapshot.
2. Record the start time and run the normal repository migration command against the clone.
3. Record duration, peak lock/wait behavior, disk growth, warnings, and errors for each separately recorded migration.
4. Confirm campaign tables, foreign keys, activity fields, Events/import fields, and the Campaigns segment scope exist. Confirm `campaign_members.church_id` is absent; current church context is resolved through `people.home_church_id`.
5. Confirm these indexes exist:
   - `activities_source_reference_index`
   - `campaign_members_campaign_inactive_follow_up_index`
6. Do not use migration rollback as the production recovery plan. Preserve accepted campaign/import history and prepare a forward corrective migration if a defect is found.

## Query Verification

Use representative campaign sizes and record `EXPLAIN` output for:

- Active campaign members ordered by next follow-up.
- My Call List by active caller assignment.
- Unassigned active campaign members.
- Due follow-ups excluding suppressed and inactive members.
- Activity source-reference replay lookup.

Reject the rehearsal if these queries require avoidable full-table scans or exceed the approved operating threshold.

## Workflow Acceptance

1. Create an active Old Paths 2026 campaign linked to the intended `EventYear`.
2. Configure stages and campaign-scoped staff access.
3. Add the same person to two campaigns and verify recruiting state is unchanged.
4. Exercise assignment, call, note, follow-up, stage, suppression, unsuppression, saved-view, checkbox filters, bulk action, and CSV workflows. Change a member's person home church and verify campaign rows, drawer, state filter, export, and subsequent call targeting use the current church without rewriting historical activity targets.
5. Confirm suppressed contacts cannot be called or moved out of Do Not Call until unsuppressed.
6. Merge duplicate people with campaign history and verify current stage, assignment, calls, follow-up, and suppression remain consistent.

## Coda Rehearsal

Follow the source-count and outcome reconciliation procedure in `CUTOVER.md`. Every write import must originate from the immutable source snapshot created by a completed dry run. Direct unreviewed web and CLI imports are intentionally blocked.

Record source rows, external-reference matches, exact matches, proposed creates, reviews, skips, invalid rows, and applied changes. Unknown source statuses remain blocked until their source value is corrected or explicitly mapped in code.

## Events Rehearsal

Keep `EVENTS_NWBBC_CONTRACT_VERSION` on the legacy setting until the provider contract is frozen. For v2, every sync must originate from a completed dry run, and the provider payload digest must still match when approved decisions are applied.

Verify person and church decisions, nullable Events person IDs, cancellation, attendance upgrade, pagination, retry, cancellation checkpoints, lodging-field exclusion, and campaign conversion. Suppressed members and non-active campaigns must not be moved to Registered.

## Completion Evidence

Record only non-sensitive evidence in `STATUS.md`:

- Clone date and database engine/version.
- Migration duration and maximum observed lock/wait.
- Query-plan conclusion.
- Coda dry-run reconciliation totals and import-run ID.
- Events provider fixture identifier and import-run ID.
- Operational acceptance owner/date.
- Defects found, corrective changes, and rerun result.

## 2026-07-29 Rehearsal Record

- Source: isolated restore of `connect-nwbbc-92655-1785358991-ZV90Gm.sql` into `bridge_rehearsal`; production was not accessed or changed.
- Source engine recorded by dump: MariaDB 11.4.10; rehearsal engine: MariaDB 10.11.16.
- Baseline: 12,190 people, 2,982 activities, 1,013 event attendance rows, and no import review rows.
- Duplicate non-null activity source keys: none.
- Migration result: passed in 2.863 seconds total; longest migration approximately 1 second.
- Query volume: 12,190 synthetic campaign members and approximately 6,095 active caller assignments.
- Representative query timing: due follow-up 1.63 ms; never called 0.33 ms; unassigned 0.44 ms; assigned caller 5.85 ms; activity replay lookup 0.14 ms.
- Query-plan result: accepted; intended compound and relationship indexes were available and no additional index was justified at this volume.
- Coda dry-run result: import run 11 reconciled all 271 rows as 39 exact matches, 21 proposed creates, 208 reviews, and 3 invalid rows. The run made no campaign-domain writes; 243 unmatched caller labels used the unassigned fallback and remain preserved in source context.
- Remaining rehearsal work: resolve Coda review items and run the approved pinned import, complete staff workflow acceptance, and verify the Events provider fixture.
