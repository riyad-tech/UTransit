# UTransit — Automated & Manual Test Results

**Execution Date:** 2026-12-13  
**Backend Runtime:** PHP 8.4.28, Laravel 13.46.0, PHPUnit 12.5.48  
**Frontend Runtime:** Node.js 24.16.0, Next.js 16.5.1 (Turbopack)

---

## Automated Test Suite Summary

| Suite | Command | Result | Details |
| --- | --- | --- | --- |
| Backend Feature & Security Suite | `cd backend && php artisan test` | **PASSED** | **24/24 tests passed, 161 assertions, 988 ms** |
| GPS Retention Scheduler Check | `php backend/artisan schedule:list` | **PASSED** | `*/2 * * * * php artisan utransit:prune-gps` registered |
| GPS Retention Execution | `php backend/artisan utransit:prune-gps` | **PASSED** | Exited `0` cleanly |
| Frontend Production Build & TypeScript | `npm --prefix frontend run build` | **PASSED** | **13/13 routes compiled**, 0 TypeScript errors |
| Local Dev Servers | `artisan serve` + `next dev` | **PASSED** | Running on `http://127.0.0.1:8000` & `http://localhost:3000` |

---

## Workflow-by-Workflow Verification Matrix

### 1. Authentication, RBAC & Security
| Workflow | Status | Evidence |
| --- | --- | --- |
| Student registration, login, profile fetch, logout | **PASSED** | `AuthAndRbacTest::test_student_can_register_login_fetch_profile_and_logout` |
| Registration cannot self-assign `super_admin` | **PASSED** | `AuthAndRbacTest::test_registration_cannot_self_assign_admin_role` |
| All 6 roles (`student`, `teacher`, `staff`, `passenger`, `transport_admin`, `super_admin`) access boundaries | **PASSED** | `ProductionReadinessAuditTest::test_all_six_roles_have_correct_access_boundaries` |
| Unauthenticated requests blocked (401) | **PASSED** | `SecurityAndPrivacyAuditTest::test_unauthenticated_requests_to_protected_endpoints_return_401` |
| `transport_admin` cannot promote to or suspend `super_admin` | **PASSED** | `SecurityAndPrivacyAuditTest` & `ProductionReadinessAuditTest` |
| Account suspension immediately revokes Sanctum tokens | **PASSED** | `ProductionReadinessAuditTest::test_idor_protection_and_suspension_token_revocation` |
| IDOR protection (notifications, lost & found) | **PASSED** | `ProductionReadinessAuditTest::test_idor_protection_and_suspension_token_revocation` |

### 2. Fleet, Routes, Stops, Schedules & Admin
| Workflow | Status | Evidence |
| --- | --- | --- |
| Admin CRUD for stops, routes, buses, schedules, trips | **PASSED** | `AdminFleetManagementTest::test_transport_admin_can_crud_stops_routes_buses_schedules_and_trips` |
| Bus search by bus number, route, and stop name | **PASSED** | `AdminFleetManagementTest` |
| Admin dashboard KPIs, analytics, and CSV export | **PASSED** | `AdminFleetManagementTest` & `CommunityAndAnalyticsTest` |

### 3. GPS Crowdsourcing Real-World Scenarios
| Scenario | Status | Evidence |
| --- | --- | --- |
| Explicit bus confirmation & privacy consent required | **PASSED** | `GpsCrowdsourcingEngineTest::test_session_requires_explicit_consent_and_bus_confirmation` |
| Maintenance/inactive bus rejects GPS session (422) | **PASSED** | `ProductionReadinessAuditTest::test_idor_protection_and_suspension_token_revocation` |
| One contributor -> `LIVE` with single-contributor confidence cap (<= 76%) | **PASSED** | `GpsCrowdsourcingEngineTest::test_same_device_multiple_reports_do_not_inflate_contributor_count` |
| Duplicate reports from same device do NOT inflate contributor count | **PASSED** | `GpsCrowdsourcingEngineTest::test_same_device_multiple_reports_do_not_inflate_contributor_count` |
| Two agreeing contributors increase confidence above single-contributor cap | **PASSED** | `GpsCrowdsourcingEngineTest::test_multiple_independent_contributors_increase_confidence_and_filter_outlier` |
| Three+ contributors with spatial outlier filtered (`is_outlier = true`) | **PASSED** | `GpsCrowdsourcingEngineTest::test_multiple_independent_contributors_increase_confidence_and_filter_outlier` |
| Five concurrent contributors aggregate & dispatch `BusPositionUpdated` | **PASSED** | `ProductionReadinessAuditTest::test_disconnect_reconnect_and_five_concurrent_contributors_broadcast_reverb` |
| Conflicting 2-contributor GPS downgrades from `LIVE` to `ESTIMATED` | **PASSED** | `ProductionReadinessAuditTest::test_conflicting_two_contributors_downgrade_from_live_to_estimated` |
| Poor GPS accuracy (> 120 m) rejected | **PASSED** | `ProductionReadinessAuditTest::test_poor_gps_accuracy_is_rejected` |
| Teleportation / impossible speed flagged `is_suspicious` | **PASSED** | `GpsCrowdsourcingEngineTest::test_teleportation_spoof_is_flagged_suspicious` |
| Bus stopped at station (`is_stopped=true`) vs moving (`is_stopped=false`) | **PASSED** | `ProductionReadinessAuditTest::test_bus_stopped_vs_moving_and_live_estimated_offline_transitions` |
| Stale GPS transitions (`LIVE` -> `ESTIMATED` -> `OFFLINE`) | **PASSED** | `ProductionReadinessAuditTest::test_bus_stopped_vs_moving_and_live_estimated_offline_transitions` |
| Contributor disconnect (`stop-session`) and reconnect | **PASSED** | `ProductionReadinessAuditTest::test_disconnect_reconnect_and_five_concurrent_contributors_broadcast_reverb` |
| Privacy: no student email, `device_hash`, `raw_latitude`, or `raw_longitude` on public endpoints | **PASSED** | `GpsCrowdsourcingEngineTest` & `ProductionReadinessAuditTest` |

### 4. Live Map, ETA & Community
| Workflow | Status | Evidence |
| --- | --- | --- |
| `/api/live/map` returns buses, routes, stops & honest demo status | **PASSED** | `LiveMapAndEtaTest::test_live_map_returns_buses_routes_stops_and_honest_demo_status` |
| `/api/trips/{id}/eta` returns stop ETAs without fabricated traffic | **PASSED** | `LiveMapAndEtaTest::test_trip_eta_endpoint_returns_stop_etas_without_fabricating_live_traffic` |
| Chat messages, emoji reactions, moderation delete, reports, lost & found | **PASSED** | `CommunityAndAnalyticsTest::test_student_can_chat_react_submit_report_and_post_lost_found` |

### 5. Staging-Only Checks (Not Executed in Local Sandbox)
| Check | Status | Reason |
| --- | --- | --- |
| Live PostgreSQL + PostGIS `ST_ClosestPoint` / `GIST` query execution | **NOT EXECUTED (Environment)** | PostGIS server not running in sandbox (SQLite used for PHPUnit). |
| Live Redis cache, queue worker, and Reverb WebSocket socket delivery | **NOT EXECUTED (Environment)** | Redis server & Docker not accessible in sandbox (`Event::fake` verified dispatch). |
| Docker Compose build & health checks | **NOT EXECUTED (Environment)** | Docker daemon not accessible in sandbox. |
| `flutter analyze`, `flutter test`, and physical Android/iOS background GPS test | **NOT EXECUTED (Environment)** | Flutter SDK & mobile emulators not installed in sandbox. |
