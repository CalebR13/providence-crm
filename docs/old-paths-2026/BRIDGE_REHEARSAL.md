# Bridge Migration And Import Rehearsal Archive

Status: Historical evidence only

Rehearsal date: 2026-07-29

This file records non-sensitive evidence from the retired Coda and Laravel Events
architecture. Its procedures and unfinished action items were removed because they
are not current instructions. Do not run or complete the historical imports. Use
[ARCHITECTURE.md](ARCHITECTURE.md), the active [contracts](contracts/), and
[CUTOVER.md](CUTOVER.md) for the accepted target.

## Recorded Evidence

- Source: isolated restore of a production-sized snapshot into `bridge_rehearsal`;
  production was not accessed or changed.
- Source engine recorded by the dump: MariaDB 11.4.10; rehearsal engine: MariaDB
  10.11.16.
- Baseline: 12,190 people, 2,982 activities, 1,013 event attendance rows, and no
  import review rows.
- Duplicate non-null activity source keys: none.
- Migration result: passed in 2.863 seconds total; longest migration was about one
  second.
- Query volume: 12,190 synthetic campaign members and about 6,095 active caller
  assignments.
- Representative query timing: due follow-up 1.63 ms; never called 0.33 ms;
  unassigned 0.44 ms; assigned caller 5.85 ms; activity replay lookup 0.14 ms.
- Query-plan result: accepted at the rehearsed volume; intended indexes were
  available and no additional index was justified.
- Historical Coda dry run: import run 11 classified all 271 rows as 39 exact
  matches, 21 proposed creates, 208 reviews, and 3 invalid rows. It made no campaign
  domain writes.

These results are historical context only. They do not demonstrate readiness for
the current integrated-occurrence, speaker-feed, registration-projection, or
Volunteers-link capabilities.
