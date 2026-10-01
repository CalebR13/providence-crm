#!/usr/bin/env bash

set -euo pipefail

APP_ROOT="${1:?Application root is required}"
EXPECTED_ENV="${2:?Expected application environment is required}"

if [[ ! -f "$APP_ROOT/artisan" || ! -f "$APP_ROOT/bootstrap/app.php" ]]; then
    printf 'ERROR: Laravel application not found at %s.\n' "$APP_ROOT" >&2
    exit 1
fi

cd "$APP_ROOT"

DUMP_BINARY="$(command -v mariadb-dump || command -v mysqldump || true)"
if [[ -z "$DUMP_BINARY" ]]; then
    printf 'ERROR: mariadb-dump or mysqldump is required on the remote server.\n' >&2
    exit 1
fi

umask 077
CLIENT_CONFIG="$(mktemp)"
trap 'rm -f "$CLIENT_CONFIG"' EXIT

DATABASE_NAME="$(php -r '
    require "vendor/autoload.php";
    $app = require "bootstrap/app.php";
    $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

    $expectedEnvironment = $argv[2];
    if (! $app->environment($expectedEnvironment)) {
        fwrite(STDERR, sprintf(
            "ERROR: Expected APP_ENV=%s, found APP_ENV=%s.\n",
            $expectedEnvironment,
            $app->environment()
        ));
        exit(1);
    }

    $connectionName = config("database.default");
    $connection = config("database.connections.{$connectionName}");
    if (! is_array($connection) || ! in_array($connection["driver"] ?? null, ["mysql", "mariadb"], true)) {
        fwrite(STDERR, "ERROR: The default Laravel database connection is not MySQL/MariaDB.\n");
        exit(1);
    }

    if (filled($connection["url"] ?? null)) {
        fwrite(STDERR, "ERROR: DB_URL is not supported by the export helper.\n");
        exit(1);
    }

    if (($connection["options"] ?? []) !== []) {
        fwrite(STDERR, "ERROR: Database SSL options are not supported by the export helper.\n");
        exit(1);
    }

    $database = $connection["database"] ?? null;
    if (! is_string($database) || $database === "" || str_starts_with($database, "-") || preg_match("/[[:cntrl:]]/", $database)) {
        fwrite(STDERR, "ERROR: Laravel returned an invalid database name.\n");
        exit(1);
    }

    $option = static function (string $name, mixed $value): string {
        if ($value === null || $value === "") {
            return "";
        }

        $value = (string) $value;
        if (preg_match("/[\\r\\n]/", $value)) {
            fwrite(STDERR, sprintf("ERROR: Database option %s contains a newline.\n", $name));
            exit(1);
        }

        return sprintf("%s=\"%s\"\n", $name, addcslashes($value, "\\\\\""));
    };

    $contents = "[client]\n";
    $contents .= $option("user", $connection["username"] ?? null);
    $contents .= $option("password", $connection["password"] ?? null);
    $contents .= $option("host", $connection["host"] ?? null);
    $contents .= $option("port", $connection["port"] ?? null);
    $contents .= $option("socket", $connection["unix_socket"] ?? null);

    if (file_put_contents($argv[1], $contents, LOCK_EX) === false || ! chmod($argv[1], 0600)) {
        fwrite(STDERR, "ERROR: Could not create the temporary MariaDB client configuration.\n");
        exit(1);
    }

    print $database;
' "$CLIENT_CONFIG" "$EXPECTED_ENV")"

"$DUMP_BINARY" \
    --defaults-extra-file="$CLIENT_CONFIG" \
    --single-transaction \
    --quick \
    --skip-lock-tables \
    --hex-blob \
    --default-character-set=utf8mb4 \
    "$DATABASE_NAME"
