# Deployment

Bridge has two long-lived branches, the same model as Maverick:

| Branch | Deploys to | How |
|---|---|---|
| `main` | Staging, https://staging-bridge.nwbbc.com | Ploi deploys every push to `main` |
| `production` | Production, https://bridge.nwbbc.com | Ploi deploys every push to `production`; only `ddev deploy` moves it |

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
   Ploi then deploys `production` to production.

`ddev deploy --skip-build` skips only the local build check; it still releases,
so it is not a dry run. To prepare a tag without pushing, use `ddev bump patch`
(or `minor`/`major`); a later `ddev deploy` with the same level reuses it. Use
`ddev bump --dry-run` to print the next version.

After a release, confirm the deployment in Ploi.

## Ploi settings this relies on

- Production site `bridge.nwbbc.com`: repository branch `production`, automatic
  deploy on push enabled.
- Staging site `staging-bridge.nwbbc.com`: repository branch `main`, automatic
  deploy on push enabled, deploy script as in
  `ops/staging/ploi-deploy-script.sh`.
