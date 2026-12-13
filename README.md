<p align="center">
  <img src="docs/assets/utransit-banner.svg" alt="UTransit — Your Campus. Your Bus. Live." width="100%" />
</p>

<p align="center">
  <img src="docs/assets/utransit-logo.png" alt="UTransit Logo" width="72" height="72" />
</p>

<h1 align="center">UTransit — University Transit</h1>

<p align="center">
  <strong>Your Campus. Your Bus. Live.</strong><br/>
  AI-powered university bus tracking &amp; smart transportation platform for <strong>Daffodil International University (DIU)</strong>,<br/>
  powered by <strong>Method 3 — Voluntary Student/Passenger GPS Crowdsourcing</strong>.
</p>

<p align="center">
  <a href="https://riyad-tech.github.io/UTransit/"><img src="https://img.shields.io/badge/Live_Preview-GitHub_Pages-10B981?style=for-the-badge&logo=githubpages&logoColor=white" alt="Live Preview" /></a>
  <a href="frontend/"><img src="https://img.shields.io/badge/Next.js_16-Tailwind_v4-102A43?style=for-the-badge&logo=nextdotjs&logoColor=white" alt="Next.js 16" /></a>
  <a href="backend/"><img src="https://img.shields.io/badge/Laravel_13-Reverb_%2B_Sanctum-2563EB?style=for-the-badge&logo=laravel&logoColor=white" alt="Laravel 13" /></a>
  <a href="backend/database/"><img src="https://img.shields.io/badge/PostgreSQL-PostGIS_%2B_Redis-0D9488?style=for-the-badge&logo=postgresql&logoColor=white" alt="PostgreSQL PostGIS" /></a>
  <a href="mobile/"><img src="https://img.shields.io/badge/Flutter-Android_%26_iOS-02569B?style=for-the-badge&logo=flutter&logoColor=white" alt="Flutter" /></a>
</p>

---

## Live Screenshots

### Live Bus Tracking Map (`/map`)
Interactive **MapLibre GL JS** tracking dashboard with OpenStreetMap tiles, route polylines, custom bus markers, live/estimated/offline KPIs, search, status filters, and follow-bus mode.

<p align="center">
  <img src="docs/screenshots/live-map.png" alt="UTransit Live Bus Tracking Map" width="100%" />
</p>

### Landing & Platform Overview (`/`)
<p align="center">
  <img src="docs/screenshots/home-hero.png" alt="UTransit Landing Page" width="100%" />
</p>

### Student Dashboard (`/dashboard`) & Route Explorer (`/routes`)
<table>
  <tr>
    <td width="50%">
      <img src="docs/screenshots/dashboard.png" alt="UTransit Student Dashboard" width="100%" />
      <p align="center"><sub><strong>Student Dashboard</strong> — Live fleet status, schedules, favourites &amp; notices</sub></p>
    </td>
    <td width="50%">
      <img src="docs/screenshots/routes.png" alt="UTransit Route Explorer" width="100%" />
      <p align="center"><sub><strong>Route Explorer</strong> — Corridors, ordered stops, operating buses &amp; search</sub></p>
    </td>
  </tr>
</table>

---

## Core Features

| Module | Highlights |
| --- | --- |
| **Live Bus Tracking** | Interactive MapLibre GL JS map, route polylines, stop pins, custom bus markers, follow-bus mode, transparent `LIVE` / `ESTIMATED` / `OFFLINE` badges, real-time Laravel Reverb updates. |
| **GPS Crowdsourcing Engine** | Voluntary opt-in consent, PostGIS/polyline route snapping, same-device deduplication, 3+ contributor spatial outlier filtering, teleportation spoof detection, confidence scoring (`0–100%`), instant Stop Sharing. |
| **Privacy by Architecture** | Individual student coordinates (`gps_reports`) and `device_hash` are never exposed publicly; only verified, route-snapped aggregate bus positions (`live_bus_positions`) are published. |
| **Smart ETA Engine** | Calculates next-stop & destination ETAs from verified speed, route distance, stop dwell time, and schedule delay patterns — without fabricating live traffic. |
| **Student App & Community** | Dashboard, Route Explorer, Bus Search, Favourites, In-App & FCM Notifications, real-time Bus/Route chat rooms with reactions, Passenger Reports, and Lost & Found. |
| **Admin & Data Management** | KPI analytics, Fleet/Route/Stop/Schedule/Trip CRUD, `REAL` vs `DEMO` separation, validated CSV bulk import (`templates/csv/`), GPS monitoring, user RBAC (6 roles), CSV exports, and audit logs. |
| **Flutter Mobile App** | Battery-adaptive Android & iOS GPS contributor app (`mobile/`) with explicit consent and compliant location manifests. |

---

## Repository Structure

```text
UTransit/
├── backend/                   # Laravel 13 API, Sanctum, Reverb, PostGIS migrations, 26 PHPUnit tests
├── frontend/                  # Next.js 16 (App Router), TypeScript, Tailwind CSS v4, MapLibre GL JS, PWA
├── mobile/                    # Flutter Android & iOS GPS contribution app
├── infra/                     # Dockerfiles, Nginx TLS/WSS proxy, PostgreSQL init, staging scripts
├── templates/csv/             # Import-ready CSV templates for official DIU transport data
├── docs/                      # REST API reference, Security/Privacy architecture, brand assets & screenshots
├── docker-compose.yml         # Local development Docker stack
└── docker-compose.staging.yml # Hardened staging stack (PostGIS, Redis, Reverb, Queue, Scheduler, Nginx)
```

---

## Quick Start (Local Development)

### 1. Backend (Laravel 13)
```bash
cd backend
composer install
cp .env.example .env
php artisan key:generate
php artisan migrate:fresh --seed
php artisan serve --port=8000
```

### 2. Frontend (Next.js 16)
```bash
cd frontend
npm install
npm run dev
```

Open `http://localhost:3000`.

### Seeded `[DEMO]` Accounts (Development Only)
- **Student:** `student@demo.utransit.edu` / `DemoPass123!`
- **Transport Admin:** `admin@demo.utransit.edu` / `DemoPass123!`
- **Super Admin:** `superadmin@demo.utransit.edu` / `DemoPass123!`

---

## Documentation
- [REST API Reference](docs/API.md)
- [Security & Privacy Architecture](docs/SECURITY_AND_PRIVACY.md)
- [Staging Deployment Guide](STAGING_DEPLOYMENT.md)
- [Backup & Restore Guide](BACKUP_AND_RESTORE.md)
- [Final Audit Report](FINAL_AUDIT_REPORT.md)
- [Phase 9 Real Data & E2E Report](PHASE_9_E2E_AND_DATA_INTEGRATION_REPORT.md)
