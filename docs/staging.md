# Staging

Bridge staging is https://staging-bridge.nwbbc.com. It runs a copy of production
data so integrations (first of all the Maverick `/apply` module on
https://staging.pbcmaverick.com) can be tested against real records without
touching production.

| | |
|---|---|
| Ploi site | `staging-bridge.nwbbc.com`, site 433182 on server nw-production (112025), the same server as production |
| System user | `bridge-staging` (production is `connect-nwbbc`; neither can read the other's files) |
| App root | `/home/bridge-staging/staging-bridge.nwbbc.com` |
| Database | MariaDB `bridge_staging`, user `bridge_staging` (password only in the staging `.env`) |
| Branch | `main`; Ploi deploys every push to `main` |
| Environment | `APP_ENV=staging`, `APP_DEBUG=false`, own `APP_KEY` and session cookie |
| Mail | Mailpit, https://staging-bridge.nwbbc.com/mailpit/ |
| Queue | Ploi queue worker, `database` connection, as `bridge-staging` |
| Search engines | Blocked in nginx: `robots.txt` disallows everything and every response sends `X-Robots-Tag: noindex` |
| HTTPS | Let's Encrypt through Ploi. Do not enable Ploi basic auth on the site: it blocks certificate renewal and Maverick's API calls |

Outbound integrations are disabled on staging: the Postmark, Pipedrive, Events,
Coda and AWS keys are empty. `MAVERICK_CHURCH_CREATED_CALLBACK_URL` points at
Maverick staging.

## Deploying to staging

Staging follows `main`. Every push to `origin/main` deploys to staging through
Ploi's automatic deploy, so merging to `main` is how work reaches staging.

```bash
ddev deploy-staging   # push local main and wait until staging runs it
```

`ddev deploy-staging` pushes `main` and waits until staging reports that commit
(`storage/framework/deployed-commit`). It never touches the `production` branch.
Staging may run migrations that production does not have yet; the next refresh
reapplies them. Try unmerged branches locally, not on staging.

The Ploi deploy script is kept in `ops/staging/ploi-deploy-script.sh`. Ploi
holds the live copy, so update both together. It refuses to run unless the
site's `.env` says `APP_ENV=staging`.

## Refreshing staging from production

```bash
ddev staging-refresh
```

This is destructive to staging only. It asks you to type `staging-bridge`
(`--yes` skips the prompt), then:

1. Exports production over SSH with `ops/database/remote-export.sh`, the same
   read-only helper as `ddev db-pull production`. The dump passes through your
   machine, so production needs no new database user or permissions.
2. Streams the dump to `ops/database/staging-import.sh` on the staging server.
   That script refuses to run unless Laravel reports `APP_ENV=staging` and the
   database name contains `staging`. It then:
   - receives and checks the complete dump before changing anything;
   - backs up the current staging database to `~/backups/` (keeps the last 3);
   - saves staging's integration credentials;
   - puts the site in maintenance mode, drops every table and imports the dump;
   - deletes every copied production integration credential, plus copied jobs,
     sessions and cache;
   - runs `migrate --force` for the deployed branch, restores staging's
     credentials and brings the site back up.

Production tokens therefore never work on staging, and staging tokens survive
every refresh. User accounts and passwords are copied from production, so staff
log in to staging with their production passwords. Uploaded files in
`storage/app/private` are not copied.

Refresh Maverick staging at the same time (`ddev db-pull staging` and related
commands in `pbc-maverick-portal`) so that Bridge public UUIDs stored in
Maverick match the Bridge staging records.

## Mailpit

All staging mail goes to Mailpit, a mail catcher that never delivers. Its web
UI opens with the staging app's own session: no separate Mailpit login.

nginx gates `/mailpit/` with `auth_request` (snippet:
`ops/staging/nginx-mailpit.conf`). Before proxying each request it asks the app
`GET /staging/mailpit/check`:

- **204**: allowed. On Bridge that's an active user with `users.manage`. On
  Maverick it's the staging testing team, including while they "Test as"
  someone else.
- **401**: not signed in. nginx redirects to `/staging/mailpit`, which signs the
  user in and returns them to Mailpit.
- **403**: signed in but not allowed.

Both routes answer 404 outside staging. Mailpit itself listens only on
localhost and keeps its own login (`~/…/ui-auth`), so other programs on the
server can't read it either. nginx sends that login to Mailpit only after the
session check passes (`proxy_set_header Authorization`), so users never see it.
After changing a Mailpit password, update that header and restart the Mailpit
process (`pkill -u <site user> -x mailpit`; the Ploi daemon starts it again).

| | Bridge staging | Maverick staging |
|---|---|---|
| UI | https://staging-bridge.nwbbc.com/mailpit/ | https://staging.pbcmaverick.com/mailpit/ |
| Who may open it | `users.manage` | the staging testing team (`STAGING_TEST_AS_*`) |
| Server and user | nw-production, `bridge-staging` | nw-general-apps, `guest-cn1e2` |
| Install directory | `~/mailpit` | `~/staging-mailpit` |
| SMTP / UI (localhost only) | `127.0.0.1:1125` / `127.0.0.1:8125` | `127.0.0.1:1126` / `127.0.0.1:8126` |
| Ploi daemon | 235498 (with login); 235501 is a leftover duplicate | 235500 |

Each Mailpit keeps the newest 5,000 messages. `ops/staging/install-mailpit.sh`
installs or upgrades the pinned, checksum-verified binary (run it as the site
user; set `MAILPIT_HOME` for a non-default directory) and creates the login
file on first run.

Bridge daemon 235501 runs the same Mailpit without `--ui-auth-file`. It can't
start while 235498 holds the ports, and if it ever wins the ports after a reboot
the gate still works. Delete it in Ploi when convenient: the Ploi API token in
use cannot delete or restart daemons (`daemons-delete`).

## Maverick staging connection

Maverick staging (`staging.pbcmaverick.com`, `.env` keys from
`pbc-maverick-portal/config/bridge.php`):

```dotenv
BRIDGE_ACADEMIC_PEOPLE_URL=https://staging-bridge.nwbbc.com/api/integrations/maverick/v1
BRIDGE_APP_URL=https://staging-bridge.nwbbc.com
BRIDGE_CHURCH_CREATE_URL=https://staging-bridge.nwbbc.com/churches/create
BRIDGE_ACADEMIC_PEOPLE_TOKEN=<"Maverick staging" credential issued on Bridge staging>
```

To replace that token, issue a new credential on staging and update Maverick
staging, then run `php artisan config:cache` and `php artisan queue:restart`
there:

```bash
php artisan integration:issue-credential "Maverick staging" \
  --scope=academic_people.read --scope=academic_people.write --scope=academic_people.transition
```
