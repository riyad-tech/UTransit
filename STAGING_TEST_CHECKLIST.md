# UTransit — Staging Test Checklist

Execute every item on the live staging server (`https://staging.utransit.diu.edu.bd`) before approving a campus pilot.

## A. Infrastructure & Security
- [ ] `docker compose --env-file .env.staging -f docker-compose.staging.yml ps` shows all 8 services (`postgis`, `redis`, `backend`, `reverb`, `queue`, `scheduler`, `frontend`, `nginx`) healthy/running.
- [ ] `./infra/scripts/verify-staging.sh` passes all 6 checks (including confirming Postgres `5432` and Redis `6379` are **not** publicly exposed).
- [ ] `http://staging.utransit.diu.edu.bd` redirects `301` to `https://`.
- [ ] `GET https://staging.utransit.diu.edu.bd/api/health` returns `200 OK` and `APP_DEBUG=false` (no stack traces on error).
- [ ] CORS allows staging origin and rejects unauthorized origins.

## B. PostgreSQL + PostGIS & Backups
- [ ] `SELECT PostGIS_Full_Version();` succeeds.
- [ ] `GIST` indexes exist on `routes.geom`, `stops.location`, `gps_reports.location`, `live_bus_positions.location`.
- [ ] Backup (`./infra/scripts/backup-postgres.sh`) and restore (`./infra/scripts/restore-postgres.sh`) drill succeeds cleanly.
- [ ] `scheduler` container logs show `utransit:prune-gps` executing every 2 minutes.

## C. Real-Time (Redis, Queues, Reverb WSS)
- [ ] Redis `PING` succeeds with password authentication.
- [ ] Opening `/map` in Chrome DevTools → Network → WS establishes a `101 Switching Protocols` WSS connection to `/app/...`.
- [ ] Submitting a GPS fix via `/share-gps` updates `/map` in a second browser window **without refreshing**.
- [ ] Disconnecting Wi-Fi briefly and reconnecting automatically restores Echo/Reverb subscription.
- [ ] Sending a chat message in `/community` broadcasts to an authenticated peer in the same room via private channel `utransit.conversation.{id}`.
- [ ] Submitting 3+ concurrent GPS reports from different student accounts aggregates cleanly without race errors.

## D. Mobile App (Flutter — Physical Devices)
- [ ] `cd mobile && flutter analyze && flutter test` passes with 0 errors.
- [ ] Android 14+ shows persistent foreground notification while sharing and stops immediately on **Stop Sharing**.
- [ ] iOS prompts explicit `When In Use` / `Always` permission and stops immediately on **Stop Sharing**.
- [ ] Battery-adaptive interval slows down when stationary or below 20% battery.
