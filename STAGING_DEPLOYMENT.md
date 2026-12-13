# UTransit — Staging Deployment Guide

This guide deploys **UTransit** to a staging Linux server using `docker-compose.staging.yml` with full TLS (HTTPS + WSS), PostGIS, password-protected Redis, Laravel Reverb, Queue Worker, and Scheduler.

---

## 1. Prerequisites on the Staging Server
- Ubuntu 22.04/24.04 (or equivalent Linux host) with Docker Engine 24+ and Docker Compose v2.
- Domain pointed to the staging server (e.g., `staging.utransit.diu.edu.bd`).
- TLS certificate placed in `./infra/certs/fullchain.pem` and `./infra/certs/privkey.pem` (e.g., via Let's Encrypt / Certbot).
- Firewall allowing inbound **80/tcp** and **443/tcp** only (do **not** open 5432 or 6379).

---

## 2. Configure Staging Environment Files

```bash
cp .env.staging.example .env.staging
cp backend/.env.staging.example backend/.env.staging
cp frontend/.env.staging.example frontend/.env.staging
```

Generate strong secrets and update `.env.staging` and `backend/.env.staging`:
- Strong `DB_PASSWORD`, `REDIS_PASSWORD`, `REVERB_APP_KEY`, `REVERB_APP_SECRET`
- Generate `APP_KEY` after starting backend or locally via `php artisan key:generate --show`
- Confirm `APP_ENV=staging`, `APP_DEBUG=false`, `UTRANSIT_DEMO_MODE=false`, `SESSION_SECURE_COOKIE=true`

---

## 3. Build & Launch Services

```bash
docker compose --env-file .env.staging -f docker-compose.staging.yml build
docker compose --env-file .env.staging -f docker-compose.staging.yml up -d
```

Initialize database migrations, roles/permissions, and Laravel caches:

```bash
docker compose --env-file .env.staging -f docker-compose.staging.yml exec backend php artisan migrate --force
docker compose --env-file .env.staging -f docker-compose.staging.yml exec backend php artisan db:seed --class=RolePermissionSeeder --force
docker compose --env-file .env.staging -f docker-compose.staging.yml exec backend php artisan config:cache
docker compose --env-file .env.staging -f docker-compose.staging.yml exec backend php artisan route:cache
```

---

## 4. Verify Deployment

```bash
chmod +x infra/scripts/verify-staging.sh
./infra/scripts/verify-staging.sh
```

Then run through `STAGING_TEST_CHECKLIST.md` before inviting pilot testers.
