# UTransit REST API Reference

Base URL: `/api`  
Response envelope:
```json
{
  "success": true,
  "message": "OK",
  "data": {}
}
```

## Health & Auth
- `GET /api/health` — Service status & metadata
- `POST /api/auth/register` — Register (`student`, `teacher`, `staff`, `passenger`; admin roles cannot be self-assigned)
- `POST /api/auth/login` — Authenticate and receive Sanctum Bearer token
- `POST /api/auth/logout` — Revoke current token (Auth)
- `GET /api/auth/me` — Current user, roles, permissions, student profile (Auth)
- `PATCH /api/auth/profile` — Update user & student profile (Auth)
- `POST /api/auth/fcm-token` — Register Firebase Cloud Messaging device token (Auth)

## Public Fleet, Live Map & ETA
- `GET /api/live/map` — All active buses with verified `live_position`, route GeoJSON polylines, stops, and network summary
- `GET /api/buses?q=&route_id=&operational_status=` — Search buses by bus number, route, origin, destination, or stop name
- `GET /api/buses/{id}` — Bus details, routes, schedules, active trip, live position
- `GET /api/buses/{id}/live` — Verified aggregate bus-level position (never exposes student GPS)
- `GET /api/buses/{id}/route` — Assigned routes, stops, schedules
- `GET /api/routes?q=` — Browse/search routes with ordered stops and operating buses
- `GET /api/routes/{id}` — Full route details
- `GET /api/stops?q=` — Browse/search stops
- `GET /api/stops/{id}/arrivals` — Upcoming buses and ETAs for a stop
- `GET /api/schedules` — Departure & return schedules
- `GET /api/trips` / `GET /api/trips/{id}` — Trip list & details
- `GET /api/trips/{id}/eta` — Smart ETA breakdown (next stop, destination, all stops, confidence, honest basis)
- `GET /api/announcements` — Published transport notices

## Passenger GPS Crowdsourcing (Auth + Rate Limited)
- `GET /api/gps/active-session` — Current user's active sharing session
- `POST /api/gps/start-session` — Requires `bus_id`, `confirmed_on_bus: true`, `privacy_consent_accepted: true`
- `POST /api/gps/contribute` — Submit GPS fix (`latitude`, `longitude`, `accuracy`, `speed`, `heading`, `battery_level`, `timestamp`); runs verification, route snapping, multi-contributor deduplication, outlier filtering, confidence scoring, and broadcasts `BusPositionUpdated` over Reverb
- `POST /api/gps/stop-session` — Immediately stop sharing

## Student Favourites, Notifications & Community (Auth)
- `GET /api/favourites` — Saved buses, routes, and stops
- `POST /api/favourites` — Save `{ type: "bus"|"route"|"stop", target_id }`
- `DELETE /api/favourites/{type}/{targetId}` — Remove favourite
- `GET /api/notifications` — In-app notifications & unread count
- `POST /api/notifications/{id}/read` / `POST /api/notifications/read-all`
- `GET /api/conversations` — Bus-wise & route-wise chat rooms
- `GET /api/conversations/{id}/messages` — Room messages with reactions & online status
- `POST /api/conversations/{id}/messages` — Send message (broadcasts via Reverb)
- `POST /api/messages/{id}/react` — Toggle emoji reaction
- `GET /api/reports` / `POST /api/reports` — Passenger reports
- `GET /api/lost-found` / `POST /api/lost-found` / `PATCH /api/lost-found/{id}` — Lost & Found

## Admin Endpoints (`transport_admin`, `super_admin`)
- `GET /api/admin/dashboard` — KPI analytics overview
- `GET /api/admin/gps-monitoring` — Bus confidence, contributor counts, suspicious/outlier feed
- `GET /api/admin/audit-logs` — Security & administrative audit trail
- `GET /api/admin/users` / `PATCH /api/admin/users/{id}` — User verification, suspension, role management
- `POST/PUT/DELETE /api/admin/buses`, `/routes`, `/stops`, `/schedules`
- `POST /api/admin/trips` / `POST /api/admin/trips/{id}/end`
- `POST/DELETE /api/admin/announcements`
- `DELETE /api/admin/messages/{id}` / `POST /api/admin/conversations/{id}/lock` / `PATCH /api/admin/reports/{id}`
- `GET /api/admin/analytics?period=daily|weekly|monthly`
- `GET /api/admin/analytics/export?period=weekly` — Download CSV report
