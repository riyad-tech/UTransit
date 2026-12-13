# UTransit — PostgreSQL + PostGIS Backup & Restore Procedure

## 1. Automated Backups

`docker-compose.staging.yml` mounts a persistent `utransit_staging_backups` volume at `/backups` inside the `postgis` container.

**Manual / On-Demand Backup:**
```bash
chmod +x infra/scripts/backup-postgres.sh
./infra/scripts/backup-postgres.sh
```

**Recommended Nightly Cron (Staging & Production Host):**
```cron
0 2 * * * cd /opt/utransit && ./infra/scripts/backup-postgres.sh >> /var/log/utransit-backup.log 2>&1
```

Retention recommendation: keep daily dumps for 14 days and weekly dumps for 8 weeks (and sync encrypted copies off-host to object storage such as S3/R2).

---

## 2. Restore Procedure

```bash
chmod +x infra/scripts/restore-postgres.sh
./infra/scripts/restore-postgres.sh /backups/utransit_staging_YYYYMMDD_HHMMSS.dump
```

The script safely:
1. Puts Laravel into maintenance mode (`php artisan down`).
2. Restores the custom-format dump with `--clean --if-exists` (preserving PostGIS geometries & GIST indexes).
3. Runs `php artisan migrate --force`.
4. Brings the API back online (`php artisan up`).

---

## 3. Verification After Restore
```bash
./infra/scripts/verify-staging.sh
```
Confirm PostGIS version, GIST indexes, bus/route/stop counts, and `/api/health` return `200 OK`.
