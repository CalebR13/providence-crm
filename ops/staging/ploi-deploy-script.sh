# Ploi deploy script for staging-bridge.nwbbc.com (Ploi site 433182, server nw-production).
# Kept in the repository for reference; Ploi holds the live copy. Update both together.
# Staging deploys whatever is on the `staging` branch (see `ddev deploy-staging`).
cd /home/bridge-staging/staging-bridge.nwbbc.com
set -e

grep -q '^APP_ENV=staging$' .env || { echo "ERROR: APP_ENV is not staging"; exit 1; }

git fetch origin staging
git reset --hard origin/staging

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

echo "" | sudo -S service php8.4-fpm reload

# `ddev deploy-staging` waits for this marker.
git rev-parse HEAD > storage/framework/deployed-commit

echo "Staging deployed: $(git rev-parse --short HEAD)"
