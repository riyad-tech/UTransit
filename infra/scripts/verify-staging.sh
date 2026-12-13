#!/usr/bin/env bash
set -euo pipefail

if [ -f .env.staging ]; then
  set -a
  # shellcheck disable=SC1091
  source .env.staging
  set +a
fi

COMPOSE="docker compose --env-file .env.staging -f docker-compose.staging.yml"

echo "=== 1. Container Health Status ==="
$COMPOSE ps

echo "=== 2. PostgreSQL + PostGIS Extension & Spatial Indexes ==="
$COMPOSE exec -T postgis psql -U "${DB_USERNAME:-utransit}" -d "${DB_DATABASE:-utransit_staging}" -c "SELECT PostGIS_Full_Version();"
$COMPOSE exec -T postgis psql -U "${DB_USERNAME:-utransit}" -d "${DB_DATABASE:-utransit_staging}" -c "SELECT indexname, tablename FROM pg_indexes WHERE indexname LIKE '%gist%';"

echo "=== 3. Redis Connectivity ==="
$COMPOSE exec -T backend php artisan tinker --execute="echo 'Redis PING: ' . \Illuminate\Support\Facades\Redis::ping() . PHP_EOL;"

echo "=== 4. Laravel API Health & Scheduler ==="
$COMPOSE exec -T backend curl -fsS http://127.0.0.1:8000/api/health && echo ""
$COMPOSE exec -T backend php artisan schedule:list
$COMPOSE exec -T backend php artisan utransit:prune-gps

echo "=== 5. Reverb WebSocket Port Reachability ==="
$COMPOSE exec -T reverb php -r 'echo (@fsockopen("127.0.0.1", 8080) ? "Reverb OK\n" : exit(1));'

echo "=== 6. Confirm PostgreSQL & Redis Are NOT Publicly Published ==="
$COMPOSE port postgis 5432 2>/dev/null && echo "WARNING: postgis port exposed!" && exit 1 || echo "OK: postgis internal only"
$COMPOSE port redis 6379 2>/dev/null && echo "WARNING: redis port exposed!" && exit 1 || echo "OK: redis internal only"

echo "=== Staging Infrastructure Verification Complete ==="
