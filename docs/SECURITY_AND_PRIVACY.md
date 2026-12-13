# UTransit Security & Privacy Architecture

## Privacy Guarantees (Student GPS Crowdsourcing)
1. **No Silent Tracking**: Starting a GPS contribution session requires explicit `confirmed_on_bus: true` and `privacy_consent_accepted: true` plus OS/browser location permission.
2. **Strict Separation of Raw vs Published Data**: Raw student coordinates are stored privately in `gps_reports` (hidden `device_hash`, never returned on any public endpoint). Public APIs (`/api/live/map`, `/api/buses/{id}/live`) and WebSocket broadcasts (`BusPositionUpdated`) expose **only** verified, route-snapped aggregate bus-level coordinates from `live_bus_positions`.
3. **Instant Opt-Out**: Students can tap **Stop Sharing** at any time (`POST /api/gps/stop-session`), and abandoned sessions are automatically stopped after 20 minutes of inactivity.
4. **Retention Policy**: `php artisan utransit:prune-gps` deletes raw `gps_reports` older than `UTRANSIT_GPS_RETENTION_DAYS` (default 14 days) and downgrades stale buses to `estimated` or `offline`.
5. **Honest Status & Platform Labels**: `LIVE GPS`, `ESTIMATED`, and `OFFLINE` are strictly separated; web/PWA UI explicitly informs users that browsers cannot guarantee background GPS when locked.

## Security Controls
- **Authentication**: Laravel Sanctum Bearer tokens with hashed passwords (`bcrypt`/`argon2` via Laravel's `hashed` cast).
- **RBAC**: 6 roles (`student`, `teacher`, `staff`, `passenger`, `transport_admin`, `super_admin`). Public registration rejects admin role assignment. Only `super_admin` can assign administrative roles.
- **Account Suspension**: `EnsureAccountActive` middleware immediately blocks suspended users across all authenticated endpoints.
- **Rate Limiting**: Applied to `/api/auth/*` (20/min), `/api/gps/*` (60/min), chat messages (30/min), reports/lost-found (15/min), and public discovery (120/min).
- **GPS Abuse Prevention**: Accuracy threshold, clock-skew validation, route-corridor matching, teleportation/speed spoof detection, same-device deduplication (`device_hash` + `user_id`), and 3+ contributor spatial outlier filtering.
- **Audit Logging**: All auth events, admin CRUD, user status/role changes, moderation actions, and GPS session lifecycle events are recorded in `audit_logs`.
- **Secrets Management**: Zero hardcoded credentials; all DB, Redis, Reverb, and FCM keys are loaded via environment variables.
