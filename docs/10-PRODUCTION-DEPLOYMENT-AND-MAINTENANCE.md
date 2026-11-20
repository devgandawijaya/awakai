# DOKUMEN 10: PRODUCTION DEPLOYMENT & MAINTENANCE GUIDE

Dokumen ini merupakan panduan resmi *deployment*, pengerasan keamanan (*security hardening*), pemeliharaan, serta prosedur *Disaster Recovery* untuk platform **AwakAi** pada lingkungan produksi.

---

## 1. Arsitektur Topologi Produksi (Docker & High Availability)

Arsitektur produksi AwakAi dirancang dalam kontainer terisolasi berkinerja tinggi:

```
[ Klien / Browser / Mobile App ]
               │
      HTTPS (TLS 1.3 / Port 443)
               ▼
    [ Nginx Reverse Proxy & SSL ]
        │                  │
   /api/* (PHP 8.3)      /* (Static SPA Dist)
        ▼                  ▼
[ PHP-FPM Backend ]   [ React Vite Production Assets ]
        │
   ┌────┴───────────────────────────┬────────────────────────┐
   ▼                                ▼                        ▼
[ PostgreSQL 15+ ]          [ Redis 7 Cluster ]        [ S3 / MinIO Storage ]
(Multi-Tenant Data)         (Queues & Horizon)         (Assets & Media Library)
                                    ▲
                                    │
                    [ Horizon Multi-Queue Workers ]
                    - queue:publish-instagram
                    - queue:publish-facebook
                    - queue:publish-youtube
                    - queue:publish-tiktok
                    - queue:publish-linkedin
                    - queue:publish-telegram
                    - queue:media-processing
```

---

## 2. Hardening Konfigurasi Lingkungan (`.env.production`)

Pastikan seluruh variabel lingkungan kritis dikonfigurasi dengan aman:

```dotenv
APP_NAME=AwakAi
APP_ENV=production
APP_DEBUG=false
APP_URL=https://app.awakai.com

# Enkripsi & Keamanan Sesi
APP_KEY=base64:GENERATE_VIA_PHP_ARTISAN_KEY_GENERATE
SESSION_DRIVER=redis
SESSION_LIFETIME=120
SESSION_ENCRYPT=true
SESSION_PATH=/
SESSION_DOMAIN=.awakai.com
SESSION_SECURE_COOKIE=true
SESSION_HTTP_ONLY=true
SESSION_SAME_SITE=lax

# Database PostgreSQL Produksi
DB_CONNECTION=pgsql
DB_HOST=postgres-cluster.internal
DB_PORT=5432
DB_DATABASE=awakai_production
DB_USERNAME=awakai_prod_user
DB_PASSWORD=P@ssw0rd_Kriptografis_Kuat_Panjang_64_Karakter
DB_SSLMODE=prefer

# Redis Cache, Queue & Horizon
REDIS_CLIENT=phpredis
REDIS_HOST=redis-cluster.internal
REDIS_PASSWORD=Redis_Secret_Kriptografis
REDIS_PORT=6379
QUEUE_CONNECTION=redis

# Object Storage Produksi (AWS S3 / Cloudflare R2)
FILESYSTEM_DISK=s3
AWS_ACCESS_KEY_ID=R2_OR_S3_KEY
AWS_SECRET_ACCESS_KEY=R2_OR_S3_SECRET
AWS_DEFAULT_REGION=auto
AWS_BUCKET=awakai-production-media
AWS_URL=https://cdn.awakai.com
AWS_USE_PATH_STYLE_ENDPOINT=false

# Payment Gateway Produksi
MIDTRANS_IS_PRODUCTION=true
MIDTRANS_SERVER_KEY=Mid-server-LIVE-KEY
MIDTRANS_CLIENT_KEY=Mid-client-LIVE-KEY
XENDIT_SECRET_KEY=xnd_production_key
STRIPE_SECRET_KEY=sk_live_key
STRIPE_WEBHOOK_SECRET=whsec_live_key
```

---

## 3. Manajemen Worker & Scheduler Produksi

### A. Supervisor Configuration (`/etc/supervisor/conf.d/awakai-worker.conf`)
Untuk memastikan worker Horizon selalu berjalan (*daemonized*) dan melakukan *auto-restart* jika terjadi *crash*:

```ini
[program:awakai-horizon]
process_name=%(program_name)s
command=php /var/www/html/artisan horizon
autostart=true
autorestart=true
user=www-data
redirect_stderr=true
stdout_logfile=/var/log/supervisor/awakai-horizon.log
stopwaitsecs=3600
```

### B. Cron Scheduler (`crontab -e -u www-data`)
Menjalankan jadwal publikasi, refresh token, dan analitik setiap menit:

```bash
* * * * * cd /var/www/html && php artisan schedule:run >> /dev/null 2>&1
```

---

## 4. Prosedur Backup & Disaster Recovery (DRP)

### A. Otomasi Backup Harian (Cron Job)
Skrip backup otomatis terletak di `scripts/backup.sh` dan dijadwalkan setiap pukul 02:00 dini hari:

```bash
0 2 * * * /bin/bash /var/www/html/scripts/backup.sh >> /var/backups/awakai/logs/cron.log 2>&1
```

**Fitur Skrip Backup:**
1. Database dump PostgreSQL dengan kompresi `gzip -9`.
2. Hashing checksum SHA-256 otomatis (`.sha256`) untuk verifikasi integritas data.
3. Kebijakan retensi otomatis: menghapus cadangan yang berusia > 14 hari.

### B. Prosedur Pemulihan Bencana (*Disaster Recovery Restore*)
Jika terjadi kegagalan server total:

```bash
# 1. Masuk ke server baru dan siapkan kontainer database
docker compose up -d postgres

# 2. Jalankan skrip restore dengan menunjuk berkas cadangan
/bin/bash scripts/restore.sh /var/backups/awakai/database/awakai_db_20261120_020000.sql.gz

# 3. Jalankan migrasi terbaru untuk memastikan sinkronisasi
php artisan migrate --force

# 4. Nyalakan seluruh layanan
docker compose up -d
```

---

## 5. Prosedur Deployment Tanpa Downtime (*Zero-Downtime Deployment*)

Gunakan skrip deployment bertahap:

```bash
#!/usr/bin/env bash
set -e

echo "1. Memperbarui repositori..."
git pull origin master

echo "2. Membangun bundle frontend React..."
npm install --prefix frontend
npm run build --prefix frontend

echo "3. Menjalankan migrasi database..."
php artisan migrate --force

echo "4. Mengoptimasi cache konfigurasi dan rute..."
php artisan config:cache
php artisan route:cache
php artisan view:cache

echo "5. Melakukan rolling restart pada worker Horizon..."
php artisan horizon:terminate

echo "Deployment AwakAi sukses diselesaikan!"
```
