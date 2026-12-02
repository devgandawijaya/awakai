# AwakAi Deployment Guide (`DEPLOYMENT_GUIDE.md`)

## Production Architecture
AwakAi runs via Docker containers orchestrated by `docker-compose.yml`:
- `nginx`: TLS/HTTP gateway routing `/api` and `/docs` to `backend:9000` and web traffic to `frontend`.
- `backend`: PHP 8.3-FPM + FFmpeg (`infrastructure/docker/backend/Dockerfile`).
- `horizon`: `php artisan horizon` processing dedicated queues (`publish-*`, `media-processing`, `media-clipping`, `ai-automation`).
- `scheduler`: `php artisan schedule:work` executing `social:refresh-tokens`, `publishing:dispatch-scheduled`, `analytics:sync-metrics`, and `automations:dispatch`.
- `postgres`: PostgreSQL 16 with persistent volume `pgdata`.
- `redis`: Redis 7 AOF persistence with password auth (`REDIS_PASSWORD`).
- `minio`: S3-compatible object storage (`awakai-media` bucket).

## Production Checklist
1. Set `APP_ENV=production`, `APP_DEBUG=false`, strong `APP_KEY`, `DB_PASSWORD`, and `REDIS_PASSWORD` in `.env`.
2. Build and start services:
   ```bash
   docker-compose up -d --build
   docker-compose exec backend php artisan migrate --force
   docker-compose exec backend php artisan config:cache
   docker-compose exec backend php artisan route:cache
   ```
3. Verify health endpoints:
   - `GET /health` (Nginx)
   - `GET /api/v1/health` (Laravel API)
   - `GET /api/v1/admin/system/health` (Super Admin DB/Redis/Storage/Queue diagnostics)

## Backup & Restore
Use the provided scripts in `scripts/`:
- Linux/macOS: `./scripts/backup.sh` and `./scripts/restore.sh`
- Windows PowerShell: `.\scripts\backup.ps1` and `.\scripts\restore.ps1`
