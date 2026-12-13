# UTransit — Phase 11: Staging Deployment Report

**Date:** 2026-12-13  
**Project Directory:** `/Users/My Work/UTransit`  
**Deployment Execution Status:** **STOPPED BEFORE REMOTE DEPLOYMENT (No Staging VPS Accessible / Authorized)**

> [!IMPORTANT]
> No staging VPS IP, SSH target, or cloud deployment authorization was provided in this environment, and the local sandbox does not have Docker Engine access. In accordance with Phase 11 rules, **no remote deployment was executed and no deployment success is claimed.** All deployment assets have been inspected, hardened, and prepared for immediate execution once a staging VPS is provisioned.

---

## 1. Pre-Deployment Inspection & Fixes Applied

Inspected `docker-compose.staging.yml`, `infra/nginx/staging.conf`, `infra/docker/backend.Dockerfile`, `infra/docker/frontend.Dockerfile`, `.env.staging.example`, `backend/.env.staging.example`, `frontend/.env.staging.example`, and `infra/scripts/*.sh`.

| # | Finding | Severity | Fix Applied |
| --- | --- | --- | --- |
| 1 | Missing root `.gitignore` risked committing `.env.staging` or `infra/certs/*.pem` private keys. | **High** | Created root `.gitignore` ignoring all `.env*` secrets, `*.pem`/`*.key` TLS keys, SQLite DBs, and dumps; added `infra/certs/.gitkeep`. |
| 2 | `infra/nginx/staging.conf` used deprecated `listen 443 ssl http2;` (Nginx 1.25+/1.27 uses `http2 on;`) and lacked `/.well-known/acme-challenge/` for Certbot renewals. | **Medium** | Updated `staging.conf` to `listen 443 ssl; http2 on;` and added ACME challenge location on port 80. |
| 3 | `infra/scripts/verify-staging.sh` did not source `.env.staging`, causing `psql` to fall back to default credentials if custom `DB_USERNAME`/`DB_DATABASE` were set. | **Medium** | Added safe `.env.staging` sourcing at the top of `verify-staging.sh` and verified syntax with `bash -n`. |

---

## 2. Pre-Deployment Safety Checklist

Verify every item on the staging VPS **before** running `docker compose up -d`:

- [ ] Strong unique secrets generated (`openssl rand -base64 32`) for `DB_PASSWORD`, `REDIS_PASSWORD`, `REVERB_APP_KEY`, `REVERB_APP_SECRET`, and Laravel `APP_KEY`.
- [ ] `APP_ENV=staging`, `APP_DEBUG=false`, `UTRANSIT_DEMO_MODE=false`.
- [ ] `CORS_ALLOWED_ORIGINS` and `SANCTUM_STATEFUL_DOMAINS` match exact staging HTTPS domain (no wildcards).
- [ ] `SESSION_SECURE_COOKIE=true`, `SESSION_HTTP_ONLY=true`, `SESSION_ENCRYPT=true`.
- [ ] `NEXT_PUBLIC_API_URL`, `REVERB_PUBLIC_HOST`, `REVERB_PUBLIC_PORT=443`, `REVERB_PUBLIC_SCHEME=https` set in `.env.staging` (baked at `frontend` Docker build time).
- [ ] TLS certificate and private key installed at `infra/certs/fullchain.pem` and `infra/certs/privkey.pem` (`chmod 600 privkey.pem`).
- [ ] Zero secrets committed (`git status` confirms `.env.staging` and `infra/certs/*.pem` are untracked/ignored).

---

## 3. Exact Staging VPS Setup & Deployment Instructions

Run the following on a fresh Ubuntu 22.04/24.04 VPS once provisioned and DNS `A` record points `staging.utransit.diu.edu.bd` to the VPS IP:

```bash
# 1. Install Docker Engine & Compose plugin
curl -fsSL https://get.docker.com | sudo sh
sudo usermod -aG docker "$USER"
docker --version && docker compose version

# 2. Configure UFW Firewall (allow SSH, HTTP, HTTPS only — NEVER 5432 or 6379)
sudo ufw allow OpenSSH
sudo ufw allow 80/tcp
sudo ufw allow 443/tcp
sudo ufw --force enable

# 3. Obtain TLS Certificate (Certbot standalone before Nginx starts)
sudo apt-get update && sudo apt-get install -y certbot
sudo certbot certonly --standalone -d staging.utransit.diu.edu.bd
mkdir -p /opt/utransit/infra/certs
sudo cp /etc/letsencrypt/live/staging.utransit.diu.edu.bd/fullchain.pem /opt/utransit/infra/certs/
sudo cp /etc/letsencrypt/live/staging.utransit.diu.edu.bd/privkey.pem /opt/utransit/infra/certs/
sudo chmod 600 /opt/utransit/infra/certs/privkey.pem

# 4. Prepare staging environment files
cd /opt/utransit
cp .env.staging.example .env.staging
cp backend/.env.staging.example backend/.env.staging
cp frontend/.env.staging.example frontend/.env.staging
# Edit .env.staging and backend/.env.staging with real generated secrets

# 5. Build and launch all 8 services
docker compose --env-file .env.staging -f docker-compose.staging.yml build
docker compose --env-file .env.staging -f docker-compose.staging.yml up -d

# 6. Run migrations, seed roles ONLY (no demo data), and warm caches
docker compose --env-file .env.staging -f docker-compose.staging.yml exec backend php artisan key:generate --force
docker compose --env-file .env.staging -f docker-compose.staging.yml exec backend php artisan migrate --force
docker compose --env-file .env.staging -f docker-compose.staging.yml exec backend php artisan db:seed --class=RolePermissionSeeder --force
docker compose --env-file .env.staging -f docker-compose.staging.yml exec backend php artisan config:cache
docker compose --env-file .env.staging -f docker-compose.staging.yml exec backend php artisan route:cache

# 7. Run automated staging verification script
chmod +x infra/scripts/*.sh
./infra/scripts/verify-staging.sh
```
