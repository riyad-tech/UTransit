# UTransit — Staging Health Report

**Date:** 2026-12-13  
**Staging Server Status:** **NOT YET DEPLOYED** (No staging VPS provided in this session)

---

## Infrastructure Health Matrix

| Component | Local Verification | Staging VPS Status | Staging Verification Command & Expected Output |
| --- | --- | --- | --- |
| **PostgreSQL 17 + PostGIS** | Schema & migrations verified (SQLite) | **PENDING VPS** | `./infra/scripts/verify-staging.sh` → `PostGIS_Full_Version()` returns `3.5`, 4 `GIST` indexes present, port `5432` not published |
| **Redis (Password Auth)** | Predis client configured | **PENDING VPS** | `verify-staging.sh` → `Redis PING: PONG`, port `6379` not published |
| **Laravel 13 API** | **PASSED** (26/26 tests, 203 assertions) | **PENDING VPS** | `curl -fsS https://staging.utransit.diu.edu.bd/api/health` → `200 OK`, `success: true` |
| **Laravel Reverb (WSS)** | Event dispatch verified (`Event::fake`) | **PENDING VPS** | `verify-staging.sh` → `Reverb OK`; Chrome DevTools WS `/app` → `101 Switching Protocols` |
| **Queue Worker (`redis`)** | Job dispatch configured | **PENDING VPS** | `docker compose ... logs queue` shows clean processing with 0 failed jobs |
| **Scheduler (`schedule:work`)** | **PASSED** (`*/2 * * * * utransit:prune-gps`) | **PENDING VPS** | `docker compose ... logs scheduler` shows `utransit:prune-gps` running every 2 min |
| **Next.js 16 Frontend** | **PASSED** (14/14 routes, HTTP 200, 44 KB CSS) | **PENDING VPS** | `curl -I https://staging.utransit.diu.edu.bd/map` → `200 OK`, Tailwind CSS + MapLibre tiles load |
| **Persistent Volumes** | Defined in `docker-compose.staging.yml` | **PENDING VPS** | Restart `postgis` container and confirm records persist in `utransit_staging_pgdata` |
| **Backup & Restore** | Scripts syntax-verified (`bash -n`) | **PENDING VPS** | `./infra/scripts/backup-postgres.sh` followed by `./infra/scripts/restore-postgres.sh` completes with exit `0` |

---

## Summary
- **Tested Locally:** Application code, 26 PHPUnit tests, Next.js production build, live local HTTP 200 checks, script syntax (`bash -n`).
- **Pending Staging Server Evidence:** All 9 live container/infrastructure checks above must be executed on the staging VPS and recorded here before pilot sign-off.
