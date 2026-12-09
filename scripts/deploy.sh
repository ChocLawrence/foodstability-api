#!/usr/bin/env bash

# ============================================================
# Deploy script: foodstability-api (Laravel 8 + PostgreSQL)
# Called by GitHub Actions on push to main.
# Manual: bash /var/www/foodstability-api/scripts/deploy.sh
#         (DEPLOY_BRANCH=<branch> to deploy another branch)
# ============================================================

set -euo pipefail

APP_DIR="/var/www/foodstability-api"
BRANCH="${DEPLOY_BRANCH:-main}"

cd "$APP_DIR"

echo "[$(date '+%Y-%m-%d %H:%M:%S')] Starting foodstability-api deployment ($BRANCH)..."

# 1. Maintenance mode; make sure the app comes back up even if a step fails
php artisan down --retry=60
trap 'echo "[$(date "+%Y-%m-%d %H:%M:%S")] Deployment failed — bringing app back online..."; php artisan up' ERR

# 2. Pull latest code
git fetch origin "$BRANCH"
git reset --hard "origin/$BRANCH"

# 3. PHP dependencies
composer install --no-dev --optimize-autoloader --no-interaction

# 4. Database migrations
php artisan migrate --force

# 5. Rebuild caches
php artisan config:cache
php artisan route:cache
php artisan view:cache
php artisan event:cache

# 6. Storage symlink (public/storage -> storage/app/public)
php artisan storage:link --force 2>/dev/null || php artisan storage:link

# 7. Writable dirs stay owned by deploy (the FPM pool runs as deploy)
chown -R deploy:deploy storage bootstrap/cache

# 8. Back online
php artisan up
trap - ERR

# 9. Reload PHP-FPM to pick up new code (reloads every pool on the box)
sudo /usr/bin/systemctl reload php8.3-fpm

echo "[$(date '+%Y-%m-%d %H:%M:%S')] foodstability-api deployment complete."
