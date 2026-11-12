# Ploi deploy script for bridge.nwbbc.com (Ploi site 385585, server nw-production).
# Kept in the repository for reference; Ploi holds the live copy. Update both together.
# Production deploys the `production` branch, which only `ddev deploy` moves.
cd /home/connect-nwbbc/bridge.nwbbc.com
set -e

APP_ROOT="$(pwd)"

git fetch origin production
git fetch --tags origin

TARGET_SHA="$(git rev-parse origin/production)"
RELEASE_TAG="$(git tag --points-at "$TARGET_SHA" | grep -E '^v[0-9]+\.[0-9]+\.[0-9]+$' | sort -V | tail -n 1 || true)"

if [ -n "$RELEASE_TAG" ]; then
  APP_VERSION="${RELEASE_TAG#v}"

  if ! printf '%s' "$APP_VERSION" | grep -Eq '^[0-9]+\.[0-9]+\.[0-9]+$'; then
    echo "ERROR: invalid app version from tag: $RELEASE_TAG"
    exit 1
  fi

  echo "Deploying release: $RELEASE_TAG"
  echo "App version: $APP_VERSION"
else
  echo "No v* release tag found on origin/production; deploying origin/production."
fi

git reset --hard "$TARGET_SHA"

composer install --no-interaction --prefer-dist --optimize-autoloader --no-dev
php artisan migrate --force

command -v node >/dev/null 2>&1 || { echo "ERROR: node is not installed"; exit 1; }
command -v npm >/dev/null 2>&1 || { echo "ERROR: npm is not installed"; exit 1; }

npm ci --include=dev --no-audit --no-fund
npm run build
test -f public/build/manifest.json || { echo "ERROR: Vite manifest missing"; exit 1; }

php artisan optimize:clear
php artisan optimize
php artisan queue:restart

sudo service php8.4-fpm reload

echo "Application deployed!"
