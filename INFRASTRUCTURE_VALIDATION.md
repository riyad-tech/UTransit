# UTransit — Infrastructure Validation & Verification Matrix

## Verification Status Legend
- **Locally verified**: Executed and passed in the local macOS workspace.
- **Docker verified**: Executed and passed inside running Docker containers.
- **Staging server verified**: Executed and passed on the live staging server over HTTPS/WSS.
- **Physical-device verified**: Executed and passed on real Android 14+ and iOS smartphones.
- **Not yet verified**: Ready in code/config, awaiting staging host or physical hardware.

---

## Current Verification Status

| Component / Check | Status | Evidence / Procedure |
| --- | --- | --- |
| Laravel 13 API, RBAC (6 roles), Auth, IDOR, Rate Limits | **Locally verified** | 26/26 PHPUnit tests passed (203 assertions) |
| GPS Verification, Deduplication, Outlier Filtering, Spoof Detection, Confidence Scoring | **Locally verified** | Automated tests in `GpsCrowdsourcingEngineTest`, `ProductionReadinessAuditTest`, `Phase9RealDataAndE2eTest` |
| Real vs Demo separation & CSV Import validation | **Locally verified** | `Phase9RealDataAndE2eTest` + 5 CSV templates in `templates/csv/` |
| Next.js 16 + Tailwind CSS v4 + MapLibre GL JS production build | **Locally verified** | 14/14 routes compiled, 0 warnings, live HTTP 200 verified on `localhost:3000` |
| GPS Retention command (`utransit:prune-gps`) & 2-min schedule | **Locally verified** | `php artisan schedule:list` & `php artisan utransit:prune-gps` exit 0 |
| Docker Compose staging stack (`docker-compose.staging.yml`) | **Not yet verified** (Docker daemon unavailable in sandbox) | Run `docker compose --env-file .env.staging -f docker-compose.staging.yml up -d` & `./infra/scripts/verify-staging.sh` |
| PostgreSQL 17 + PostGIS `ST_ClosestPoint` & `GIST` spatial indexes | **Not yet verified** (Staging server) | Verified by `verify-staging.sh` step 2 (`PostGIS_Full_Version()` + `pg_indexes`) |
| Redis password auth, caching, and `queue:work redis` processing | **Not yet verified** (Staging server) | Verified by `verify-staging.sh` step 3 + test announcement notification job |
| Laravel Reverb live WSS (`/app`) + authenticated private channel (`utransit.conversation.{id}`) | **Not yet verified** (Staging server) | Verified via browser DevTools Network → WS tab on `https://staging.utransit.diu.edu.bd/map` |
| PostgreSQL backup & restore (`backup-postgres.sh` / `restore-postgres.sh`) | **Not yet verified** (Staging server) | Run backup + restore drill on staging before pilot |
| Flutter mobile app (`flutter analyze`, `flutter test`, Android 14 & iOS locked-screen GPS) | **Not yet verified** (Physical device) | Requires Flutter SDK + physical Android/iOS test devices |
