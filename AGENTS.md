# Agent Notes

## Commands

Use `ddev` for PHP and npm commands, e.g. `ddev php`, `ddev composer`, `ddev artisan`, and `ddev npm`.

## Deployment

Run production deploys with `ddev deploy` from a clean `main` branch. The command runs the production build, creates the next release tag, and pushes `main` and the tag to `origin` to trigger Ploi. It is not a dry run and must not be run unless deployment is explicitly requested. See [docs/deployment.md](docs/deployment.md) for release-level options and the full workflow.

## Database Safety

Never run fresh migrations, database wipes, or seed commands that could wipe or overwrite data without asking first.

## Icons

Use Lucide icons for new UI icons. This matches the icon family used by `../volunteers.nwbbc.com/mobile-app`, which uses `@lucide/vue`.

For this Laravel Blade app, use `mallardduck/blade-lucide-icons` server-side Blade components, e.g. `<x-lucide-arrow-up class="h-4 w-4" />`. Do not hand-code custom SVG paths for Lucide icons unless the package does not include the needed icon.

## Cross-Repository Integration Documentation

The canonical Old Paths integration documentation is in this repository:

- `docs/old-paths-2026/ARCHITECTURE.md` - accepted ownership, identity, and lifecycle ADR.
- `docs/old-paths-2026/README.md` - canonical document index and architecture summary.
- `docs/old-paths-2026/STATUS.md` - cross-repository status and remaining gates.
- `docs/old-paths-2026/contracts/bridge-to-old-paths.md` - occurrence and speaker handoff contract.
- `docs/old-paths-2026/contracts/old-paths-to-bridge.md` - registration, evidence, and correction contract.
- `docs/old-paths-2026/contracts/old-paths-volunteers.md` - staffing link and coverage contract.
- `docs/old-paths-2026/CUTOVER.md` - rehearsal, acceptance, and cutover runbook.

The older Events, ProcessWire, Coda, and Maverick Old Paths documents and
contracts are historical and must not be used as the target architecture. For
current implementation details owned by the other applications, read their code
and repository instructions:

- `../old-paths` - annual operations, public experience, registration, hosting, and attendee program.
- `../volunteers.nwbbc.com` - volunteer applications, staffing, assignments, and workforce agenda.

Do not put credentials or personal data in integration documents or fixtures.
