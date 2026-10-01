#!/usr/bin/env bash

set -euo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
TMP="$(mktemp -d)"
trap 'rm -rf "$TMP"' EXIT

mkdir -p "$TMP/bin"

cat > "$TMP/bin/ssh" <<'EOF'
#!/usr/bin/env bash
set -euo pipefail

printf '%s\n' "$*" >> "$TEST_SSH_LOG"
cat >/dev/null

if [[ "${TEST_SSH_FAIL:-false}" == true ]]; then
    exit 42
fi

if [[ "${TEST_EMPTY_EXPORT:-false}" != true ]]; then
    printf '%s\n' 'CREATE TABLE test (id BIGINT);'
fi
EOF

cat > "$TMP/bin/ddev" <<'EOF'
#!/usr/bin/env bash
set -euo pipefail

printf '%s\n' "$*" >> "$TEST_DDEV_LOG"
if [[ "${1:-}" == import-db ]]; then
    dump_file="${2#--file=}"
    gzip -dc "$dump_file" > "$TEST_IMPORTED_SQL"
fi
EOF

chmod +x "$TMP/bin/ssh" "$TMP/bin/ddev"

cat > "$TMP/db-sync.env" <<'EOF'
DB_SYNC_PRODUCTION_SSH_TARGET=test@example.com
DB_SYNC_PRODUCTION_APP_ROOT=/var/www/bridge
DB_SYNC_PRODUCTION_SSH_PORT=22
EOF

export PATH="$TMP/bin:$PATH"
export DDEV_APPROOT="$ROOT"
export DB_SYNC_CONFIG_FILE="$TMP/db-sync.env"
export TEST_DDEV_LOG="$TMP/ddev.log"
export TEST_IMPORTED_SQL="$TMP/imported.sql"
export TEST_SSH_LOG="$TMP/ssh.log"

"$ROOT/.ddev/commands/host/db-pull" production > "$TMP/success.out"

grep -q '^import-db --file=' "$TEST_DDEV_LOG"
grep -q 'CREATE TABLE test' "$TEST_IMPORTED_SQL"
grep -q 'bash -s -- /var/www/bridge production' "$TEST_SSH_LOG"
if compgen -G "$ROOT/.ddev/.downloads/production-db.*.sql.gz" >/dev/null; then
    printf 'Temporary database dump was not removed.\n' >&2
    exit 1
fi

: > "$TEST_DDEV_LOG"
if TEST_EMPTY_EXPORT=true "$ROOT/.ddev/commands/host/db-pull" production > "$TMP/empty.out" 2>&1; then
    printf 'Expected an empty export to fail.\n' >&2
    exit 1
fi

if [[ -s "$TEST_DDEV_LOG" ]]; then
    printf 'An empty export must not be imported.\n' >&2
    exit 1
fi

if TEST_SSH_FAIL=true "$ROOT/.ddev/commands/host/db-pull" production > "$TMP/ssh-failure.out" 2>&1; then
    printf 'Expected an SSH failure to fail the pull.\n' >&2
    exit 1
fi

if [[ -s "$TEST_DDEV_LOG" ]]; then
    printf 'A failed SSH export must not be imported.\n' >&2
    exit 1
fi

if compgen -G "$ROOT/.ddev/.downloads/production-db.*.sql.gz" >/dev/null; then
    printf 'A failed database pull left a temporary dump behind.\n' >&2
    exit 1
fi

if "$ROOT/.ddev/commands/host/db-pull" staging > "$TMP/invalid-environment.out" 2>&1; then
    printf 'Expected an invalid environment to fail.\n' >&2
    exit 1
fi

export DB_SYNC_BACKUP_DIR="$TMP/backups/success"
"$ROOT/.ddev/commands/host/db-backup" production > "$TMP/backup-success.out"

BACKUP_DUMP="$(compgen -G "$DB_SYNC_BACKUP_DIR/production-db-*.sql.gz")"
if [[ -z "$BACKUP_DUMP" ]]; then
    printf 'Expected a retained production database backup.\n' >&2
    exit 1
fi

gzip -dc "$BACKUP_DUMP" | grep -q 'CREATE TABLE test'
if [[ -s "$TEST_DDEV_LOG" ]]; then
    printf 'A database backup must not invoke DDEV import.\n' >&2
    exit 1
fi

export DB_SYNC_BACKUP_DIR="$TMP/backups/failure"
if TEST_EMPTY_EXPORT=true "$ROOT/.ddev/commands/host/db-backup" production > "$TMP/backup-empty.out" 2>&1; then
    printf 'Expected an empty backup export to fail.\n' >&2
    exit 1
fi

if compgen -G "$DB_SYNC_BACKUP_DIR/*" >/dev/null || compgen -G "$DB_SYNC_BACKUP_DIR/.*.partial" >/dev/null; then
    printf 'A failed database backup left an artifact behind.\n' >&2
    exit 1
fi

printf 'Database pull and backup tests passed.\n'
