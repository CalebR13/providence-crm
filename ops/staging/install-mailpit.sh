#!/usr/bin/env bash

# Installs a pinned Mailpit binary into the current (non-root) user's home and
# prepares its web UI login. Run it as the staging site user; a Ploi daemon then
# runs Mailpit, and nginx proxies /mailpit/ to it. Safe to re-run: it reinstalls
# the binary and keeps the existing login and stored messages.
#
# Usage: bash install-mailpit.sh [ui-username]
# Prints the generated UI password once, when the login file is first created.

set -euo pipefail

# Pin the version and the SHA-256 of its linux-amd64 asset together (GitHub release
# asset digest: gh api repos/axllent/mailpit/releases/tags/<tag> --jq '.assets[].digest').
MAILPIT_VERSION="${MAILPIT_VERSION:-v1.32.0}"
MAILPIT_SHA256="${MAILPIT_SHA256:-4b5993c978e8604c70d43927e2ad103b311bba3b1822fa0cf1d4ee4ec890a93c}"
MAILPIT_HOME="${MAILPIT_HOME:-$HOME/mailpit}"
UI_USER="${1:-staging}"
ASSET="mailpit-linux-amd64.tar.gz"
BASE_URL="https://github.com/axllent/mailpit/releases/download/$MAILPIT_VERSION"

if [[ "$(id -u)" -eq 0 ]]; then
    printf 'ERROR: run this as the staging site user, not root.\n' >&2
    exit 1
fi

umask 077
mkdir -p "$MAILPIT_HOME/bin"
WORK_DIR="$(mktemp -d)"
trap 'rm -rf "$WORK_DIR"' EXIT

curl -fsSL -o "$WORK_DIR/$ASSET" "$BASE_URL/$ASSET"
printf '%s  %s\n' "$MAILPIT_SHA256" "$WORK_DIR/$ASSET" | sha256sum -c -

tar -xzf "$WORK_DIR/$ASSET" -C "$WORK_DIR" mailpit
install -m 700 "$WORK_DIR/mailpit" "$MAILPIT_HOME/bin/mailpit.new"
mv -f "$MAILPIT_HOME/bin/mailpit.new" "$MAILPIT_HOME/bin/mailpit"

if [[ ! -s "$MAILPIT_HOME/ui-auth" ]]; then
    PASSWORD="$(openssl rand -base64 18 | tr -d '/+=' | cut -c1-20)"
    HASH="$(php -r 'echo password_hash($argv[1], PASSWORD_BCRYPT);' "$PASSWORD")"
    printf '%s:%s\n' "$UI_USER" "$HASH" > "$MAILPIT_HOME/ui-auth"
    chmod 600 "$MAILPIT_HOME/ui-auth"
    printf 'Mailpit UI login: %s / %s\n' "$UI_USER" "$PASSWORD"
fi

"$MAILPIT_HOME/bin/mailpit" version
