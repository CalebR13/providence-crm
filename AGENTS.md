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

- `docs/old-paths-2026/README.md` - system boundaries and data ownership.
- `docs/old-paths-2026/STATUS.md` - cross-repository status and remaining gates.
- `docs/old-paths-2026/contracts/events-to-bridge.md` - Events to Bridge contract.
- `docs/old-paths-2026/contracts/events-to-maverick.md` - Events to Maverick contract.
- `docs/old-paths-2026/CUTOVER.md` - rehearsal, acceptance, and cutover runbook.

For implementation details owned by the other applications, read:

- `../pbc-maverick-portal/docs/architecture/guest-continuous-stays.md` - college lodging lifecycle, versioning, and hotel boundary.
- `../events.nwbbc.com/plans/old-paths-2026-existing-model.md` - Events data model, clean-event strategy, and legacy ProcessWire rehearsal.

The production/legacy Events source is `../eventful-pw`; there is no Laravel Events production database. Do not put credentials in these documents or fixtures.
