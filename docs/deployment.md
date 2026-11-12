# Deployment

Bridge has two long-lived branches, the same model as Maverick:

| Branch | Deploys to | How |
|---|---|---|
| `main` | Staging, https://staging-bridge.nwbbc.com | Ploi deploys every push to `main` |
| `production` | Production, https://bridge.nwbbc.com | Only `ddev deploy`: it moves `production` and starts the Ploi deploy |

Work lands on `main`, is checked on staging, and is then released to production.
`production` only ever fast-forwards to a commit already on `main`; never commit
to it directly.

## Staging

```bash
ddev deploy-staging
```

Pushes `main` and waits until staging runs it. See [staging.md](staging.md).

## Production

```bash
ddev deploy          # patch release
ddev deploy minor
ddev deploy major
```

Run it from a clean `main`. The command:

1. Pulls the latest `main` from `origin` (fast-forward only) and fetches tags.
2. Checks that `origin/production` is an ancestor of `main` and lists the commits
   being released. If production already runs `main`, it stops.
3. Runs `ddev npm ci --include=dev --no-audit --no-fund` and `ddev npm run build`
   as a local build check.
4. Creates the next annotated release tag, such as `v1.2.3`.
5. Pushes `main`, `production` (moved to `main`) and the tag in one atomic push.
   Pushing `main` also deploys staging.
6. Starts the production deploy through the Ploi API. The token comes from
   `PLOI_API_TOKEN`, or from `org-infrastructure/secrets/ploi.sops.yaml` via `sops`.

`ddev deploy --skip-build` skips only the local build check; it still releases,
so it is not a dry run. To prepare a tag without pushing, use `ddev bump patch`
(or `minor`/`major`); a later `ddev deploy` with the same level reuses it. Use
`ddev bump --dry-run` to print the next version.

After a release, confirm the deployment in Ploi.

## Ploi settings this relies on

- Production site `bridge.nwbbc.com` (site 385585): automatic deploy **off**; its
  deploy script (`ops/production/ploi-deploy-script.sh`) deploys
  `origin/production`. Ploi's Branch field still says `main`. Leave it: changing a
  site's branch in Ploi can reset the site's `.env`.
- Staging site `staging-bridge.nwbbc.com` (site 433182): branch `main`, automatic
  deploy on, deploy script `ops/staging/ploi-deploy-script.sh`.

Ploi holds the live deploy scripts; update the repository copies with them.
