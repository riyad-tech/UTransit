# UTransit — Staging Environment Specification

## Service Topology (`docker-compose.staging.yml`)

| Service | Image / Build | Networks | Public Ports | Health Check |
| --- | --- | --- | --- | --- |
| `postgis` | `postgis/postgis:17-3.5` | `utransit-internal` only | **None** | `pg_isready` |
| `redis` | `redis:7-alpine` (`--appendonly yes --requirepass`) | `utransit-internal` only | **None** | `redis-cli -a ... ping` |
| `backend` | `infra/docker/backend.Dockerfile` (PHP 8.4) | `utransit-internal`, `utransit-edge` | Internal `8000` | `curl /api/health` |
| `reverb` | `infra/docker/backend.Dockerfile` (`reverb:start`) | `utransit-internal`, `utransit-edge` | Internal `8080` | PHP socket check `8080` |
| `queue` | `infra/docker/backend.Dockerfile` (`queue:work redis`) | `utransit-internal` | None | Restart policy `unless-stopped` |
| `scheduler` | `infra/docker/backend.Dockerfile` (`schedule:work`) | `utransit-internal` | None | Restart policy `unless-stopped` |
| `frontend` | `infra/docker/frontend.Dockerfile` (Node 24 + Next.js 16) | `utransit-edge` | Internal `3000` | `wget http://127.0.0.1:3000/` |
| `nginx` | `nginx:1.27-alpine` | `utransit-edge` | `80`, `443` | TLS 1.2/1.3 + WSS `/app` |

## Security & Hardening Defaults
- `APP_DEBUG=false`, `APP_ENV=staging`
- `SESSION_SECURE_COOKIE=true`, `SESSION_HTTP_ONLY=true`, `SESSION_SAME_SITE=lax`, `SESSION_ENCRYPT=true`
- `TRUSTED_PROXIES` configured in `backend/bootstrap/app.php` for accurate client IP rate-limiting behind Nginx
- `CORS_ALLOWED_ORIGINS` strictly locked to the staging domain
- `SANCTUM_TOKEN_EXPIRATION=10080` (7 days)
- `UTRANSIT_DEMO_MODE=false` (ensuring demo data never leaks into staging/pilot)
- PostgreSQL (`5432`) and Redis (`6379`) isolated on `internal: true` Docker network with zero host port bindings

## Environment Templates
- Root Compose: `.env.staging.example`
- Backend: `backend/.env.staging.example`
- Frontend: `frontend/.env.staging.example` (baked into Next.js client bundle via Docker `ARG`s)
