# UTransit — Final Production Readiness & End-to-End Audit Report

**Project:** UTransit (Daffodil International University — DIU)  
**Audit Date:** 2026-12-13  
**Workspace:** `/Users/My Work/UTransit`

---

## Final Verdict: **READY FOR STAGING**

> [!IMPORTANT]
> **Why `READY FOR STAGING` (and not yet `READY FOR PILOT`):**  
> All application-layer functional workflows, GPS crowdsourcing verification algorithms, RBAC/IDOR/privacy security controls, and frontend production builds passed automated testing (**24/24 PHPUnit tests, 161 assertions; 13/13 Next.js routes compiled**). However, because Docker, PostgreSQL+PostGIS server, Redis server, Laravel Reverb daemon, and the Flutter SDK are not executable inside this local sandbox, live staging verification on those infrastructure services and physical Android/iOS devices must be completed before opening a campus pilot.

---

## Findings & Remediations

| ID | Severity | Area | Affected File | Evidence & Issue | Remediation & Verification |
| --- | --- | --- | --- | --- | --- |
| **AUD-01** | **High** | Privacy | `backend/app/Models/LiveBusPosition.php` | `raw_latitude` and `raw_longitude` were not in `$hidden`, allowing single-contributor unsnapped student coordinates to serialize on `/api/live/map` and `/api/buses/{id}/live`. | **FIXED.** Added `protected $hidden = ['raw_latitude', 'raw_longitude']`. Verified via regression test asserting `raw_latitude`/`raw_longitude` never appear in public JSON. |
| **AUD-02** | **High** | Security (CORS) | `backend/config/cors.php` | CORS config was unpublished, relying on Laravel's wildcard `*` default. | **FIXED.** Added explicit `config/cors.php` driven by `CORS_ALLOWED_ORIGINS` env variable with `supports_credentials => true`. |
| **AUD-03** | **Medium** | Security (Tokens) | `backend/config/sanctum.php` | `'expiration' => null` allowed issued Sanctum Bearer tokens to never expire. | **FIXED.** Set `'expiration' => env('SANCTUM_TOKEN_EXPIRATION', 10080)` (7-day default). |
| **AUD-04** | **Medium** | Security (Privilege & Revocation) | `backend/app/Http/Controllers/Api/AdminDashboardController.php` | `transport_admin` could attempt to modify a `super_admin` account, and suspending a user did not immediately purge existing Sanctum tokens. | **FIXED.** Blocked `transport_admin` from modifying `super_admin` (403) and added `$user->tokens()->delete()` on suspension. Verified via regression test. |
| **AUD-05** | **Medium** | GPS Integrity | `backend/app/Services/BusPositionAggregatorService.php` | Two contributors reporting strongly conflicting coordinates (>300 m spread) could still yield confidence > 80% and show `LIVE`. | **FIXED.** Added spatial conflict detection (`$contributorCount >= 2 && $agreementScore <= 30.0`) capping confidence below `live_min_confidence` so conflicting buses downgrade to `ESTIMATED`. Verified via regression test. |
| **AUD-06** | **Medium** | GPS Integrity | `backend/app/Http/Controllers/Api/GpsContributionController.php` | Users could start GPS contribution sessions on buses in `maintenance` or `inactive` status. | **FIXED.** Added `operational_status !== 'active'` guard returning HTTP `422`. Verified via regression test. |
| **AUD-07** | **Medium** | Operations (Retention) | `backend/routes/console.php` | `utransit:prune-gps` was not registered in Laravel's scheduler, so stale `LIVE` statuses and expired raw GPS reports would not prune automatically. | **FIXED.** Scheduled `utransit:prune-gps` every 2 minutes with `withoutOverlapping()`. Verified via `php artisan schedule:list`. |
| **AUD-08** | **Medium** | Configuration | `backend/.env.example`, `backend/config/services.php` | `backend/.env.example` was the stock Laravel template; `config/services.php` lacked the `fcm` block referenced by `FcmService`. | **FIXED.** Replaced `backend/.env.example` with full UTransit production template (`pgsql`, `predis`, `reverb`, `utransit`, `fcm`) and added `fcm` config to `config/services.php`. |
| **AUD-09** | **Medium** | Performance (N+1) | `backend/app/Http/Controllers/Api/ReportExportController.php` | Per-route average delay executed one `Trip::where(...)->avg()` query per route inside a `.map()` loop. | **FIXED.** Replaced with a single grouped `SELECT route_id, AVG(delay_minutes)` query. |
| **AUD-10** | **Medium** | Mobile Platform Config | `mobile/android/app/src/main/AndroidManifest.xml`, `mobile/ios/Runner/Info.plist` | Native Android and iOS location permission manifests were missing from `mobile/`. | **FIXED.** Created compliant `AndroidManifest.xml` (foreground service location + `usesCleartextTraffic="false"`) and `Info.plist` (explicit usage descriptions + `UIBackgroundModes`). |
| **AUD-11** | **Low** | Security (DOM XSS) | `frontend/src/components/map/LiveBusMap.tsx` | Bus marker creation interpolated `bus.bus_number` into `el.innerHTML`. | **FIXED.** Replaced with `document.createElement('span')` and `.textContent = bus.bus_number`. |
| **AUD-12** | **Info** | Build Warning | `frontend/src/app/globals.css` | Turbopack emits a non-blocking CSS parser warning for Tailwind v4 `@custom-variant dark` rule. | **OPEN (Non-blocking).** Production build exits `0` and dark mode works; monitor upstream Next.js/Tailwind v4 Turbopack update. |
| **AUD-13** | **Info** | Staging Verification | `docker-compose.yml`, `mobile/` | Live PostGIS, Redis, Reverb WebSocket server, and Flutter CLI could not be executed in this sandbox. | **OPEN (Staging Gate).** Must run staging smoke tests and `flutter analyze && flutter test` before pilot launch. |

---

## Security & Secrets Verification
- **Hardcoded secrets scan**: 0 matches across `backend/app`, `backend/config`, `frontend/src`, and `mobile/lib`.
- **RBAC**: All 6 roles verified with automated boundary tests.
- **IDOR**: Verified across notifications, lost & found items, and GPS contribution sessions.
- **Rate limiting**: Active on `/api/auth/*` (20/min), `/api/gps/*` (60/min), `/api/conversations/*/messages` (30/min), `/api/reports` & `/api/lost-found` (15/min), and public discovery (120/min).
- **Privacy**: Raw student GPS coordinates (`gps_reports`) and `device_hash` are strictly isolated and never returned on public endpoints.
