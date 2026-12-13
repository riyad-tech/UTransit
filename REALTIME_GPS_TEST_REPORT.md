# UTransit — Real-Time GPS Staging Test Report & Protocol

**Date:** 2026-12-13  
**Physical Android Field Test Status:** **PENDING STAGING VPS & PHYSICAL DEVICES**

---

## 1. What Has Been Verified (Automated Local Simulation)

Executed via `cd backend && php artisan test` (**26/26 tests passed, 203 assertions**):
- Explicit `confirmed_on_bus` & `privacy_consent_accepted` enforcement: **PASSED (Local)**
- Single contributor (`<= 76%` confidence cap) & duplicate same-device deduplication: **PASSED (Local)**
- Multi-contributor aggregation (2, 3, and 5 independent devices) + spatial outlier filtering: **PASSED (Local)**
- Conflicting 2-contributor GPS downgrade (`LIVE` → `ESTIMATED`): **PASSED (Local)**
- Poor GPS accuracy (`> 120 m`) rejection & teleportation spoof detection: **PASSED (Local)**
- `LIVE` → `ESTIMATED` (5 min stale) → `OFFLINE` (20 min stale) transitions & stopped/moving detection: **PASSED (Local)**
- Immediate session stop (`POST /api/gps/stop-session`) & post-stop `409` rejection: **PASSED (Local)**
- Privacy isolation (no student email, `device_hash`, `raw_latitude`, or `raw_longitude` on public endpoints): **PASSED (Local)**

---

## 2. Controlled Physical Android Staging Test Protocol (Pending Execution)

Once the staging VPS is live (`https://staging.utransit.diu.edu.bd`), execute this test with **3 physical Android devices** (Device A, B, C) riding the same test bus and **1 observer laptop** open on `/map`:

| Test # | Scenario | Procedure | Expected Result | Field Result |
| --- | --- | --- | --- | --- |
| **GPS-01** | Permission & Explicit Consent | Install Flutter app (`--dart-define=API_BASE_URL=https://staging.utransit.diu.edu.bd/api`) on Device A. Attempt to start without checkboxes; then accept and grant Android location permission. | Start button disabled until both checkboxes checked; OS permission prompt appears; persistent foreground notification shown. | **PENDING** |
| **GPS-02** | Single Contributor Live Update | Device A starts sharing on Test Bus 1 while moving. | Observer `/map` transitions bus to green `LIVE` badge without page refresh; contributor count = `1`, confidence `<= 76%`. | **PENDING** |
| **GPS-03** | Multi-Contributor Aggregation | Device B and Device C join the same bus and start sharing. | Observer `/map` shows contributor count = `3`, confidence rises above `85%`, marker snaps smoothly along route polyline. | **PENDING** |
| **GPS-04** | Outlier / Conflict Resilience | Device C steps off bus or moves > 400 m away while A & B stay on bus. | Device C report flagged `is_outlier` in Admin GPS Monitor; bus marker stays accurately with A & B. | **PENDING** |
| **GPS-05** | Immediate Stop Sharing | Tap **Stop Sharing** on Devices A, B, C. | Foreground notification disappears immediately; zero further `/api/gps/contribute` requests sent. | **PENDING** |
| **GPS-06** | LIVE → ESTIMATED → OFFLINE | Wait 4 minutes after all devices stop, then 16 minutes. | Scheduler (`utransit:prune-gps`) downgrades bus to amber `ESTIMATED` after ~3 min and gray `OFFLINE` after ~15 min. | **PENDING** |
| **GPS-07** | Privacy Isolation Check | Inspect `/api/live/map`, `/api/buses/{id}/live`, and WSS frames in Chrome DevTools. | Zero student names, emails, user IDs, device hashes, or unsnapped `raw_latitude`/`raw_longitude` fields present. | **PENDING** |
