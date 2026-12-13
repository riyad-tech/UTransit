# UTransit — Production Deployment Guide

This guide covers deploying **UTransit** to a staging or production Linux server using Docker Compose, PostgreSQL + PostGIS, Redis, Laravel Reverb, and Nginx with TLS (HTTPS/WSS).

---

## 1. Environment Configuration

Copy templates and set strong, unique secrets (never commit `.env` files):

```bash
cp .env.example .env
cp backend/.env.example backend/.env
cp frontend/.env.example frontend/.env.local
```

Required production values in `backend/.env`:
- `APP_ENV=production`, `APP_DEBUG=false`, `APP_KEY=` (generate with `php artisan key:generate`)
- `DB_CONNECTION=pgsql`, `DB_HOST=postgis`, `DB_PASSWORD=<strong-password>`
- `REDIS_CLIENT=predis`, `REDIS_HOST=redis`, `CACHE_STORE=redis`, `QUEUE_CONNECTION=redis`, `SESSION_DRIVER=redis`
- `BROADCAST_CONNECTION=reverb` with strong `REVERB_APP_KEY` and `REVERB_APP_SECRET`
- `CORS_ALLOWED_ORIGINS=https://utransit.diu.edu.bd`
- `SANCTUM_TOKEN_EXPIRATION=10080`
- `FCM_SERVER_KEY=<firebase-key>` (optional, for mobile push)

---

## 2. Docker Deployment

```bash
docker compose build
docker compose up -d
docker compose exec backend php artisan migrate --force
docker compose exec backend php artisan db:seed --class=RolePermissionSeeder --force
docker compose exec backend php artisan config:cache
docker compose exec backend php artisan route:cache
```

> [!CAUTION]
> **Do NOT run `DemoDataSeeder` in production.** Create real super admin credentials via `php artisan tinker` or a dedicated production onboarding script, and import verified DIU buses, routes, stops, and schedules through the Admin Dashboard.

Verify container health:
```bash
docker compose ps
curl -fsS http://127.0.0.1:8000/api/health
```

---

## 3. Scheduler & Queue Worker

- **Queue Worker**: Already defined as the `queue` service in `docker-compose.yml` (`php artisan queue:work redis --sleep=3 --tries=3 --max-time=3600`).
- **Scheduler**: Add a host cron entry (or dedicated scheduler container) to run Laravel's scheduler every minute so `utransit:prune-gps` executes every 2 minutes:

```cron
* * * * * docker compose -f /opt/utransit/docker-compose.yml exec -T backend php artisan schedule:run >> /var/log/utransit-schedule.log 2>&1
```

---

## 4. HTTPS & WebSocket Reverse Proxy (Nginx)

Terminate TLS at Nginx (Let's Encrypt / Certbot) and proxy:
- `https://utransit.diu.edu.bd/` -> `http://127.0.0.1:3000` (Next.js)
- `https://utransit.diu.edu.bd/api/` -> `http://127.0.0.1:8000/api/` (Laravel API)
- `wss://utransit.diu.edu.bd/app/` -> `http://127.0.0.1:8080` (Laravel Reverb with `Upgrade` / `Connection "upgrade"` headers)

---

## 5. Database Backup & Restore (PostgreSQL + PostGIS)

**Automated daily backup:**
```bash
docker compose exec -T postgis pg_dump -U "$DB_USERNAME" -d "$DB_DATABASE" -Fc > /backups/utransit_$(date +%F_%H%M).dump
```

**Restore from backup:**
```bash
docker compose exec -T postgis pg_restore -U "$DB_USERNAME" -d "$DB_DATABASE" --clean --if-exists < /backups/utransit_YYYY-MM-DD_HHMM.dump
```

---

## 6. Logging & Monitoring

- Monitor `/api/health` and `/up` with an external uptime probe (every 60s).
- Monitor `/api/admin/dashboard` KPI `gps_health_percent` and `suspicious_reports_6h` for GPS spoofing spikes.
- Ship `backend/storage/logs/laravel.log` and container stdout logs to centralized log aggregation (e.g. Loki / Datadog / CloudWatch) with log rotation.

---

## 7. Rollback Procedure

1. Put API into maintenance mode: `docker compose exec backend php artisan down`
2. Check out previous verified Git tag/commit.
3. If a migration must be reversed: `docker compose exec backend php artisan migrate:rollback --step=1 --force` (or restore the pre-deploy `pg_dump`).
4. Rebuild and restart services: `docker compose up -d --build`
5. Bring API back online: `docker compose exec backend php artisan up`

---

## 8. Pre-Pilot Staging Checklist

- [ ] Run `docker compose up -d` on staging server and verify `postgis` and `redis` health checks are `healthy`.
- [ ] Verify PostGIS spatial query path (`ST_ClosestPoint`) with a real GPS contribution on PostgreSQL.
- [ ] Verify live Reverb WebSocket updates propagate to `/map` without page refresh.
- [ ] Run `flutter analyze && flutter test` in `mobile/` and test foreground + locked-screen behavior on physical Android 14 and iOS devices.
- [ ] Confirm zero `[DEMO]` records exist in the production database before student launch.
