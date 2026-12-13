# UTransit — Known Limitations & Pre-Pilot Notes

1. **Staging Infrastructure Verification Pending**
   - PostgreSQL + PostGIS (`ST_ClosestPoint` / `GIST`), Redis, Laravel Reverb live WebSockets, and Docker Compose health checks are implemented and configured, but were not executed live inside the local sandbox environment. These must be verified on a staging host before pilot launch.

2. **Flutter Mobile SDK & Physical Device Testing Pending**
   - The Flutter mobile app (`mobile/`) includes Sanctum auth, secure token storage, battery-adaptive GPS reporting, explicit consent, and compliant `AndroidManifest.xml` / `Info.plist` files. However, `flutter analyze`, `flutter test`, and field tests on physical Android 14+ and iOS devices (foreground service notification, battery optimization exemptions, network drop recovery) must be run on a workstation with the Flutter SDK installed.

3. **Web / PWA Background GPS Restriction (Platform Limitation)**
   - Mobile browsers (Safari iOS and Chrome Android) throttle or suspend `navigator.geolocation` when a tab is backgrounded or the phone screen is locked. The `/contribute` UI explicitly communicates this limitation and directs users to keep the tab open or use the Flutter mobile app for continuous background sharing.

4. **No External Live Traffic Feed**
   - The Smart ETA engine (`EtaService`) calculates ETAs honestly from verified passenger GPS speed, route distance, stop dwell times, and schedule/delay patterns. It does **not** fabricate live traffic congestion. External traffic providers (e.g., OSRM/Mapbox/Google Routes) can be integrated in a future release if budgeted.

5. **Seeded `[DEMO]` Data**
   - Local development seeds `[DEMO]` DIU-area routes, buses, stops, schedules, and accounts (`is_demo = true`). Production deployments must skip `DemoDataSeeder` and load verified operational DIU transport data.

6. **Turbopack CSS Warning (Non-blocking)**
   - Next.js 16.5.1 Turbopack logs a non-blocking warning on `@custom-variant dark` in `frontend/src/app/globals.css`. The production build exits `0` and dark mode functions normally.
