# UTransit — Phase 9: Real DIU Data Integration & Local End-to-End Test Report

**Date:** 2026-12-13  
**Project Directory:** `/Users/My Work/UTransit`

---

## 1. Real DIU Transport Data Import Templates

All 5 import-ready CSV templates have been created in `templates/csv/` using clearly labeled placeholder values (zero invented DIU bus numbers, coordinates, or schedules):

1. `templates/csv/stops.csv` — `code,name,landmark,latitude,longitude,is_campus_stop,is_active`
2. `templates/csv/routes.csv` — `code,name,origin_name,destination_name,color_hex,distance_km,estimated_duration_min,description,is_active`
3. `templates/csv/route_stops.csv` — `route_code,stop_code,stop_order,direction,distance_from_start_km,estimated_minutes_from_start,average_dwell_seconds`
4. `templates/csv/buses.csv` — `bus_number,registration_number,name,bus_type,capacity,operational_status,primary_route_code,notes`
5. `templates/csv/schedules.csv` — `route_code,bus_number,direction,departure_time,arrival_time,days_of_week,is_holiday_schedule,is_active,notes`

**Recommended Import Order (Admin Dashboard → CSV Import & Data Health):**
`stops` → `routes` → `route_stops` (automatically builds GeoJSON LineString geometry) → `buses` → `schedules`.

**Built-In Import Validations:**
- **Dry-run mode (`dry_run: true`)** before writing to the database.
- **Duplicate detection** for `bus_number`, `registration_number`, route `code`, and stop `code`.
- **Invalid GPS coordinate rejection** (checks latitude `-90..90`, longitude `-180..180`, and rejects `0,0`).
- **Data health warnings** (`GET /api/admin/data-health`) for routes missing schedules, routes missing stops, and active buses without assigned routes.
- **Destructive action confirmations** before deleting buses or purging demo records (`DELETE /api/admin/demo-data` with `confirm: true`).

---

## 2. Local End-to-End Test Report (12-Step Workflow)

Executed via `cd backend && php artisan test` (**26/26 tests passed, 203 assertions, 1.18s**), specifically `Phase9RealDataAndE2eTest`:

| # | Workflow Step | Result | Evidence |
| --- | --- | --- | --- |
| 1 | Student registration and login | **PASSED** | Two students registered via `/api/auth/register` and issued Sanctum Bearer tokens |
| 2 | Admin login and permissions | **PASSED** | Transport Admin logged in; Student blocked (`403`) on `/api/admin/data-health` |
| 3 | Create a REAL bus and assign a route | **PASSED** | `E2E-REAL-01` created (`is_demo: false`) and bound to `E2E-R1` |
| 4 | Create stops and schedules | **PASSED** | Origin & campus stops + outbound schedule created; `?include_demo=false` returned ONLY the 1 REAL bus (`demo_buses_count: 0`) |
| 5 | Student starts GPS contribution | **PASSED** | Explicit `confirmed_on_bus: true` & `privacy_consent_accepted: true` started active sessions |
| 6 | Submit GPS coordinates | **PASSED** | Both students submitted valid coordinates along the route corridor |
| 7 | Verify GPS reports | **PASSED** | Reports passed accuracy, clock-skew, route-snapping, and speed verification (`is_valid: true`) |
| 8 | Aggregate multiple contributors | **PASSED** | 2 independent devices aggregated cleanly (`active_contributors_count: 2`, confidence > 76%) |
| 9 | Update live bus position | **PASSED** | `live_bus_positions` updated to `tracking_status: live` |
| 10 | Receive real-time map updates | **PASSED** | `BusPositionUpdated` broadcast event dispatched for `utransit.live` and `utransit.bus.{id}` |
| 11 | Stop GPS contribution | **PASSED** | `/api/gps/stop-session` stopped session immediately |
| 12 | Verify privacy & access restrictions | **PASSED** | Public `/api/buses/{id}/live` contained zero student emails, `device_hash`, `raw_latitude`, or `raw_longitude` |

Additional CSV Validation Tests (`test_csv_import_validation_duplicate_bus_invalid_coords_and_demo_purge`):
- Invalid coordinates (`199.5, 90.3`) rejected during dry-run: **PASSED**
- Duplicate `bus_number` detected and blocked: **PASSED**
- Missing schedule warning flagged by `/api/admin/data-health`: **PASSED**
- Confirmed demo purge (`DELETE /api/admin/demo-data`) removed all `is_demo = true` records while preserving `is_demo = false` REAL records: **PASSED**

---

## 3. Remaining Demo Dependencies

| File / Component | Demo Dependency | How to Disable for Production |
| --- | --- | --- |
| `backend/database/Seeders/DemoDataSeeder.php` | Seeds 3 `[DEMO]` accounts, 3 `[DEMO]` routes, 9 `[DEMO]` stops, 3 `[DEMO]` buses, schedules, and 1 `[DEMO]` announcement. | Do **not** run `DemoDataSeeder` in production; run `RolePermissionSeeder` only, or use Admin → **Purge Demo Data**. |
| `backend/config/utransit.php` | `demo_mode` defaults to `true` when `UTRANSIT_DEMO_MODE` is unset (for local dev convenience). | Set `UTRANSIT_DEMO_MODE=false` in production `backend/.env` (already the default in `backend/.env.example`). |
| `frontend/src/app/login/page.tsx` | Displays a `[DEMO] Seeded Accounts` helper box for local evaluation. | Remove or gate behind `process.env.NODE_ENV !== 'production'` before campus pilot launch. |

---

## 4. Missing Real-World Information Required from DIU Transport Office

Before launching a campus pilot, obtain and import the following official records via `templates/csv/*.csv`:

1. **Official DIU Bus Registry**: Official bus numbers (e.g., Dolphin/Suryamukhi fleet IDs), BRTA registration numbers, bus types (AC/non-AC), seating capacities, and current operational status.
2. **Official Route List & Descriptions**: Approved route codes, names, origins, destinations, and route colors.
3. **Verified Stop GPS Coordinates**: Exact surveyed latitude/longitude and landmarks for every pickup/drop-off stop and Daffodil Smart City (DSC) campus gates.
4. **Ordered Stop Sequences & Distances**: Outbound (to DSC) and return (from DSC) stop orders, inter-stop distances, and typical travel minutes.
5. **Official Timetables**: Regular semester departure/return schedules, weekend/Friday schedules, and exam/holiday schedules.
6. **Authorized Admin Accounts**: Official DIU Transport Office staff emails for `super_admin` and `transport_admin` onboarding.
