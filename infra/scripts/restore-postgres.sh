#!/usr/bin/env bash
set -euo pipefail

if [ $# -lt 1 ]; then
  echo "Usage: $0 /backups/utransit_staging_YYYYMMDD_HHMMSS.dump"
  exit 1
fi

BACKUP_FILE="$1"
COMPOSE="docker compose --env-file .env.staging -f docker-compose.staging.yml"

echo "Putting backend into maintenance mode..."
$COMPOSE exec -T backend php artisan down || true

echo "Restoring ${BACKUP_FILE}..."
$COMPOSE exec -T postgis pg_restore -U "${DB_USERNAME:-utransit}" -d "${DB_DATABASE:-utransit_staging}" --clean --if-exists "${BACKUP_FILE}"

echo "Running pending migrations and bringing backend back up..."
$COMPOSE exec -T backend php artisan migrate --force
$COMPOSE exec -T backend php artisan up
echo "Restore complete."
