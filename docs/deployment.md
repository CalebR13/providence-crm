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

Use `ddev deploy --skip-build` only when the local production build check is intentionally being skipped. The command still creates and pushes the release tag, so do not use it as a dry run.

After completion, verify the pushed branch and tag, then confirm the deployment in Ploi.
