#!/usr/bin/env bash

# Replaces the staging database with a gzipped SQL dump read from stdin.
# Runs on the staging server as the staging site user, normally through
# `ddev staging-refresh`. It refuses to run unless Laravel reports APP_ENV=staging.
#
# Staging keeps its own integration credentials: they are saved before the
# import, every copied production credential is deleted (cascading to its
# idempotency keys), and the saved staging rows are restored. Production tokens
# therefore never authenticate against staging.

set -euo pipefail

APP_ROOT="${1:?Application root is required}"
BACKUP_DIR="${STAGING_BACKUP_DIR:-$HOME/backups}"
BACKUPS_TO_KEEP="${STAGING_BACKUPS_TO_KEEP:-3}"

if [[ ! -f "$APP_ROOT/artisan" || ! -f "$APP_ROOT/bootstrap/app.php" ]]; then
    printf 'ERROR: Laravel application not found at %s.\n' "$APP_ROOT" >&2
    exit 1
fi

cd "$APP_ROOT"

umask 077
WORK_DIR="$(mktemp -d)"
CLIENT_CONFIG="$WORK_DIR/client.cnf"
APP_IS_DOWN=false

cleanup() {
    if [[ "$APP_IS_DOWN" == true ]]; then
        php artisan up >/dev/null 2>&1 || true
    fi
    rm -rf "$WORK_DIR"
}
trap cleanup EXIT

DATABASE_NAME="$(php -r '
    require "vendor/autoload.php";
    $app = require "bootstrap/app.php";
    $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

    if (! $app->environment("staging")) {
        fwrite(STDERR, sprintf("ERROR: Expected APP_ENV=staging, found APP_ENV=%s.\n", $app->environment()));
        exit(1);
    }

    $connection = config("database.connections.".config("database.default"));
    if (! is_array($connection) || ! in_array($connection["driver"] ?? null, ["mysql", "mariadb"], true)) {
        fwrite(STDERR, "ERROR: The default Laravel database connection is not MySQL/MariaDB.\n");
        exit(1);
    }

    $database = $connection["database"] ?? null;
    if (! is_string($database) || ! preg_match("/^[A-Za-z0-9_]+$/", $database) || ! str_contains($database, "staging")) {
        fwrite(STDERR, "ERROR: Refusing to import into a database whose name does not contain \"staging\".\n");
        exit(1);
    }

    $contents = "[client]\n";
    foreach (["user" => "username", "password" => "password", "host" => "host", "port" => "port", "socket" => "unix_socket"] as $option => $key) {
        $value = (string) ($connection[$key] ?? "");
        if ($value === "") {
            continue;
        }
        if (preg_match("/[\\r\\n]/", $value)) {
            fwrite(STDERR, "ERROR: Database option {$option} contains a newline.\n");
            exit(1);
        }
        $contents .= sprintf("%s=\"%s\"\n", $option, addcslashes($value, "\\\\\""));
    }

    if (file_put_contents($argv[1], $contents, LOCK_EX) === false || ! chmod($argv[1], 0600)) {
        fwrite(STDERR, "ERROR: Could not write the MariaDB client configuration.\n");
        exit(1);
    }

    print $database;
' "$CLIENT_CONFIG")"

DUMP_BINARY="$(command -v mariadb-dump || command -v mysqldump)"
CLIENT_BINARY="$(command -v mariadb || command -v mysql)"
db() { "$CLIENT_BINARY" --defaults-extra-file="$CLIENT_CONFIG" "$DATABASE_NAME" "$@"; }

# 1. Receive the dump completely before touching anything.
INCOMING="$WORK_DIR/incoming.sql.gz"
cat > "$INCOMING"
gzip -t "$INCOMING"
{ gzip -dc "$INCOMING" 2>/dev/null || true; } | head -c 262144 > "$WORK_DIR/head.sql"
if ! grep -q 'CREATE TABLE' "$WORK_DIR/head.sql"; then
    printf 'ERROR: The incoming dump does not look like a database dump.\n' >&2
    exit 1
fi
printf 'Received %s of compressed SQL.\n' "$(du -h "$INCOMING" | cut -f1)"

# 2. Back up the current staging database and its integration credentials.
mkdir -p "$BACKUP_DIR"
BACKUP_FILE="$BACKUP_DIR/$DATABASE_NAME-$(date -u +%Y%m%dT%H%M%SZ).sql.gz"
"$DUMP_BINARY" --defaults-extra-file="$CLIENT_CONFIG" --single-transaction --quick --hex-blob \
    --default-character-set=utf8mb4 "$DATABASE_NAME" | gzip > "$BACKUP_FILE"
printf 'Backed up staging to %s\n' "$BACKUP_FILE"
find "$BACKUP_DIR" -maxdepth 1 -name "$DATABASE_NAME-*.sql.gz" -printf '%T@ %p\n' \
    | sort -rn | tail -n +"$((BACKUPS_TO_KEEP + 1))" | cut -d' ' -f2- | xargs -r rm -f

CREDENTIALS_FILE="$WORK_DIR/credentials.sql"
: > "$CREDENTIALS_FILE"
if [[ -n "$(db -N -e "SHOW TABLES LIKE 'integration_credentials'")" ]]; then
    "$DUMP_BINARY" --defaults-extra-file="$CLIENT_CONFIG" --single-transaction --no-create-info \
        --skip-triggers --replace --complete-insert --hex-blob --default-character-set=utf8mb4 \
        "$DATABASE_NAME" integration_credentials > "$CREDENTIALS_FILE"
    printf 'Saved %s staging integration credential(s).\n' "$(db -N -e 'SELECT COUNT(*) FROM integration_credentials')"
fi

# 3. Replace the database.
php artisan down --retry=30 >/dev/null
APP_IS_DOWN=true

DROP_SQL="$WORK_DIR/drop.sql"
{
    printf 'SET FOREIGN_KEY_CHECKS=0;\n'
    db -N -e "SELECT CONCAT('DROP ', IF(TABLE_TYPE = 'VIEW', 'VIEW', 'TABLE'), ' IF EXISTS \`', TABLE_NAME, '\`;') FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE()"
    printf 'SET FOREIGN_KEY_CHECKS=1;\n'
} > "$DROP_SQL"
db < "$DROP_SQL"

gzip -dc "$INCOMING" | db
printf 'Imported the production snapshot.\n'

# 4. Remove production credentials (cascades to their idempotency keys) and copied runtime state.
db -e 'DELETE FROM integration_credentials;'
for table in jobs job_batches failed_jobs sessions cache cache_locks; do
    if [[ -n "$(db -N -e "SHOW TABLES LIKE '$table'")" ]]; then
        db -e "DELETE FROM \`$table\`;"
    fi
done

# 5. Bring the schema up to the deployed branch, then restore staging's own credentials.
php artisan migrate --force
if [[ -s "$CREDENTIALS_FILE" ]]; then
    db < "$CREDENTIALS_FILE"
fi
printf 'Integration credentials now on staging: %s\n' "$(db -N -e 'SELECT COUNT(*) FROM integration_credentials')"

php artisan optimize:clear >/dev/null
php artisan optimize >/dev/null
php artisan queue:restart >/dev/null

php artisan up >/dev/null
APP_IS_DOWN=false
printf 'Staging refresh complete.\n'
