# Deployment

Production deploys are performed from the `main` branch with the project-specific DDEV command:

```bash
ddev deploy
```

Before running it:

- Commit all intended changes.
- Confirm the working tree is clean with `git status`.
- Confirm the current branch is `main`.
- Make sure `origin/main` contains the code you intend to deploy.

The command performs these steps:

1. Pulls the latest `main` from `origin` with fast-forward-only behavior.
2. Fetches release tags and calculates the next patch version.
3. Runs `ddev npm ci --include=dev --no-audit --no-fund` and `ddev npm run build`.
4. Creates and pushes an annotated release tag such as `v1.2.3`.
5. Pushes `main` and the release tag to `origin`, which triggers the Ploi deployment.

Use a different release level when needed:

```bash
ddev deploy patch
ddev deploy minor
ddev deploy major
```

To prepare a local release tag without pushing or deploying, run:

```bash
ddev bump patch
ddev bump minor
ddev bump major
```

The command requires a clean `main` branch and calculates from release tags on `origin`. A later `ddev deploy` with the same release level reuses the prepared local tag. Use `--dry-run` to print the next version without creating a tag.

Use `ddev deploy --skip-build` only when the local production build check is intentionally being skipped. The command still creates and pushes the release tag, so do not use it as a dry run.

After completion, verify the pushed branch and tag, then confirm the deployment in Ploi.

## Staging

To test a branch before release, deploy it to https://staging-bridge.nwbbc.com with `ddev deploy-staging [branch]`. See [staging.md](staging.md).
