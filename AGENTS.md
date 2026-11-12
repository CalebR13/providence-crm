# Agent Notes

## Commands

Use `ddev` for PHP and npm commands, e.g. `ddev php`, `ddev composer`, `ddev artisan`, and `ddev npm`.

`ddev db-pull production` downloads production data and destructively replaces the
local DDEV database. Never run it without the user's explicit permission for that
specific pull. Confirm the target project and protect any needed local data first.

## Deployment

`main` deploys to staging through Ploi on every push. `production` deploys to production only through `ddev deploy`. Run production releases with `ddev deploy` from a clean `main` branch: it runs the production build check, creates the next release tag, moves `production` to `main`, and pushes `main`, `production`, and the tag together, then starts the Ploi production deploy. It is not a dry run and must not be run unless deployment is explicitly requested. Never commit to `production` directly. See [docs/deployment.md](docs/deployment.md).

Staging is https://staging-bridge.nwbbc.com (see [docs/staging.md](docs/staging.md)). Pushing `main` deploys staging; `ddev deploy-staging` pushes `main` and waits for staging to run it. `ddev staging-refresh` destructively replaces the staging database with production data (production is only read) and keeps staging's own integration credentials; run it only when the user asks for a staging refresh. All staging mail goes to Mailpit at `/mailpit/` on the staging site.

## Email Broadcasts

Bulk email is sent from Bridge through Postmark's `broadcast` stream; see
[docs/broadcasts.md](docs/broadcasts.md). Never send bulk mail through the
transactional stream, and never compile uploaded email templates as Blade.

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
- `docs/old-paths-2026/contracts/bridge-to-old-paths.md` - integrated occurrence and pull-based speaker feed contract.
- `docs/old-paths-2026/contracts/old-paths-to-bridge.md` - registration projections, group evidence, and correction contract.
- `docs/old-paths-2026/contracts/old-paths-volunteers.md` - manually curated staffing links and optional read-only coverage boundary.
- `docs/old-paths-2026/CUTOVER.md` - rehearsal, acceptance, and cutover runbook.

The older Events, ProcessWire, Coda, and Maverick Old Paths documents and
contracts are historical and must not be used as the target architecture. For
current implementation details owned by the other applications, read their code
and repository instructions:

- `../old-paths` - annual operations, public experience, registration, hosting, and attendee program.
- `../volunteers.nwbbc.com` - volunteer applications, staffing, assignments, and workforce agenda.

Do not put credentials or personal data in integration documents or fixtures.

## Proportionate verification

- Verify the behavior changed and its directly affected callers. Add regression tests for meaningful behavior rather than wording, markup, or implementation details.
- Documentation-only changes need review, not runtime suites. Small visual changes need inspection of the affected rendering; shared HTMX, drawer, authorization, or keyboard behavior needs targeted browser checks.
- Check access boundaries, data preservation, rollback, and duplicate or stale asynchronous deliveries in the change set or workstream that changes them. Pull-only and read-only capabilities do not need outbox tests.
- Use focused DDEV test commands and format changed files only. Do not automatically run full suites, install dependencies, build assets, or audit the entire repository for every change.
- Broaden testing immediately for global authorization, widely used model/schema/request changes, shared contracts, or failures suggesting wider impact. Otherwise run broader suites at agreed workstream checkpoints and before release.
- A change set can complete after its focused verification. Keep deferred release checks explicit as workstream gates rather than implying they passed.
- Report changed behavior, verification performed, and remaining or deferred checks.
