# UTransit — University Transit

**Your Campus. Your Bus. Live.**  
AI-powered university bus tracking and smart transportation platform designed for **Daffodil International University (DIU)**, powered by **Method 3 — Voluntary Student/Passenger GPS Crowdsourcing**.

[![Next.js](https://img.shields.io/badge/Frontend-Next.js_16_%2B_Tailwind_v4-102A43?style=flat-square)](frontend/)
[![Laravel](https://img.shields.io/badge/Backend-Laravel_13_%2B_Reverb-2563EB?style=flat-square)](backend/)
[![PostgreSQL](https://img.shields.io/badge/Database-PostgreSQL_%2B_PostGIS-0D9488?style=flat-square)](backend/database/)
[![Flutter](https://img.shields.io/badge/Mobile-Flutter_Android_%26_iOS-02569B?style=flat-square)](mobile/)

> **Live Web Preview (GitHub Pages):** https://riyad-tech.github.io/UTransit/  
> *(Static frontend preview — connect the Laravel 13 API via `NEXT_PUBLIC_API_URL` or run locally via Docker Compose for live GPS & WebSockets.)*

---

## Key Capabilities

- **Live Bus Tracking Map (`/map`)**: Interactive MapLibre GL JS map with OpenStreetMap tiles, route polylines, stop pins, custom bus markers, follow-bus mode, and transparent `LIVE` / `ESTIMATED` / `OFFLINE` status badges.
- **Privacy-First Passenger GPS Crowdsourcing (`/share-gps`)**: Explicit bus confirmation & location consent, PostGIS/polyline route snapping, same-device deduplication, 3+ contributor spatial outlier filtering, teleportation spoof detection, confidence scoring (`0–100%`), and instant Stop Sharing. Raw student coordinates are never exposed publicly.
- **Smart ETA Engine**: Route distance, verified live speed, stop dwell times, and schedule/delay patterns — never fabricates live traffic data.
- **Student Experience (`/dashboard`, `/routes`, `/community`, `/notifications`)**: Route Explorer, Bus Search, Favourites, In-App & FCM Notifications, Bus/Route real-time chat rooms with reactions, Passenger Reports, and Lost & Found.
- **Transport Administration (`/admin`)**: KPI analytics, Fleet/Route/Stop/Schedule/Trip CRUD, `REAL` vs `DEMO` data separation, validated CSV bulk import (`templates/csv/`), GPS monitoring, user management, CSV exports, and audit logs.
- **Flutter Mobile Contributor App (`mobile/`)**: Battery-adaptive Android & iOS GPS contribution app with explicit opt-in and compliant foreground/background location manifests.

---

## Repository Structure

```text
UTransit/
├── backend/                 # Laravel 13 API, Sanctum, Reverb, PostGIS migrations, 26 PHPUnit tests
├── frontend/                # Next.js 16 (App Router), TypeScript, Tailwind CSS v4, MapLibre GL JS, PWA
├── mobile/                  # Flutter Android & iOS GPS contribution app
├── infra/                   # Dockerfiles, Nginx TLS/WSS proxy, PostgreSQL init, staging scripts
├── templates/csv/           # Import-ready CSV templates for official DIU transport data
├── docs/                    # REST API reference & Security/Privacy architecture
├── docker-compose.yml       # Local development Docker stack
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

### Seeded `[DEMO]` Accounts (Local Development Only)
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
