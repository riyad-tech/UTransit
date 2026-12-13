#!/usr/bin/env bash
set -euo pipefail

COMPOSE="docker compose --env-file .env.staging -f docker-compose.staging.yml"
TIMESTAMP=$(date +%Y%m%d_%H%M%S)
BACKUP_FILE="/backups/utransit_staging_${TIMESTAMP}.dump"

echo "Creating PostgreSQL custom-format backup at ${BACKUP_FILE}..."
$COMPOSE exec -T postgis pg_dump -U "${DB_USERNAME:-utransit}" -d "${DB_DATABASE:-utransit_staging}" -Fc -f "${BACKUP_FILE}"
echo "Backup completed: ${BACKUP_FILE}"
