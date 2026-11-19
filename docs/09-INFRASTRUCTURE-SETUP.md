# DOCKER INFRASTRUCTURE & ENVIRONMENT SETUP
## Proyek: AwakAi — AI-Powered Multi-Tenant Social Media Management SaaS
**Versi Dokumen:** 1.0.0  
**Status:** Phase 0B Blueprint  
**File Konfigurasi:** `docker-compose.yml`, `.env.example`, `infrastructure/nginx/default.conf`  
**Tanggal:** 2026-11-19  

---

## 1. IKHTISAR INFRASTRUKTUR SISTEM (CONTAINER TOPOLOGY)

Infrastruktur AwakAi dirancang untuk berjalan secara terisolasi dan mandiri (*fully containerized*) menggunakan Docker & Docker Compose. Arsitektur ini menjamin paritas lingkungan antara mesin pengembangan lokal, *staging*, dan *production*.

```mermaid
graph TB
    subgraph HostPorts["Host Port Bindings"]
        P80["Port 80 / 443 (HTTP/S)"]
        P3000["Port 3000 (Vite Dev Server)"]
        P5432["Port 5432 (Postgres DB)"]
        P6379["Port 6379 (Redis Broker)"]
        P9002["Port 9002/9003 (MinIO API & Console)"]
    end

    subgraph InternalNetwork["Docker Bridge Network: awak-network"]
        NginxGateway["awak-nginx (Nginx 1.25 Alpine)"]
        FrontendService["awak-frontend (Node 20 Alpine)"]
        BackendAPI["awak-backend (PHP 8.2-FPM + FFmpeg)"]
        HorizonWorkers["awak-horizon (Laravel Horizon Worker Pool)"]
        CronScheduler["awak-scheduler (Laravel Schedule Work)"]
        PostgresDB[("awak-postgres (PostgreSQL 15 Alpine)")]
        RedisBroker[("awak-redis (Redis 7.2 Alpine)")]
        MinIOStorage[("awak-minio (S3 Compatible Storage)")]
        MinIOInit["awak-minio-init (Bucket Auto-Creator)"]
    end

    subgraph PersistentVolumes["Docker Named Volumes"]
        VolPG["pgdata"]
        VolRedis["redisdata"]
        VolMinIO["miniodata"]
    end

    P80 --> NginxGateway
    P3000 --> FrontendService
    P5432 --> PostgresDB
    P6379 --> RedisBroker
    P9002 --> MinIOStorage

    NginxGateway -->|Reverse Proxy /| FrontendService
    NginxGateway -->|Reverse Proxy /api| BackendAPI

    BackendAPI --> PostgresDB
    BackendAPI --> RedisBroker
    BackendAPI --> MinIOStorage

    HorizonWorkers --> PostgresDB
    HorizonWorkers --> RedisBroker
    HorizonWorkers --> MinIOStorage

    CronScheduler --> BackendAPI
    MinIOInit -.->|Initializes Buckets| MinIOStorage

    PostgresDB --- VolPG
    RedisBroker --- VolRedis
    MinIOStorage --- VolMinIO
```

---

## 2. DETAIL 8 LAYANAN DOCKER COMPOSE

| No | Nama Service | Container Name | Base Image | Port Host:Container | Volume Persistence | Deskripsi & Tanggung Jawab |
|---|---|---|---|---|---|---|
| 1 | `frontend` | `awak-frontend` | `node:20-alpine` | `3000:3000` | Bind `./frontend:/app` | Server pengembangan React + Vite + TypeScript + Tailwind. |
| 2 | `backend` | `awak-backend` | `custom php:8.2-fpm-alpine` | Internal (9000) | Bind `./backend:/var/www/backend` | REST API Laravel dengan ekstensi PostgreSQL, Redis, GD, dan binary sistem **FFmpeg**. |
| 3 | `nginx` | `awak-nginx` | `nginx:1.25-alpine` | `80:80`, `443:443` | Bind config `./infrastructure/nginx/default.conf` | Web server reverse proxy, SSL termination, static media server, dan API gateway. |
| 4 | `postgres` | `awak-postgres` | `postgres:15-alpine` | `5432:5432` | `pgdata:/var/lib/postgresql/data` | Database relasional utama multi-tenant PostgreSQL 15+. |
| 5 | `redis` | `awak-redis` | `redis:7.2-alpine` | `6379:6379` | `redisdata:/data` | In-memory broker untuk cache, session store, dan antrean queue dengan password authentication. |
| 6 | `horizon` | `awak-horizon` | `custom php:8.2-fpm-alpine` | Internal | Bind `./backend:/var/www/backend` | Master supervisor antrean background jobs independen per platform media sosial. |
| 7 | `scheduler` | `awak-scheduler` | `custom php:8.2-fpm-alpine` | Internal | Bind `./backend:/var/www/backend` | Container eksekutor cron job berkala (`php artisan schedule:work`). |
| 8 | `minio` | `awak-minio` | `minio/minio:RELEASE.*` | `9002:9000`, `9003:9001` | `miniodata:/data` | Object storage kompatibel AWS S3 untuk menyimpan aset media asli, hasil kompresi, dan thumbnail. |

---

## 3. MEKANISME HEALTHCHECK & KEANDALAN

Seluruh container dikonfigurasi dengan:
1. `restart: unless-stopped` untuk menjamin pemulihan otomatis saat host mengalami crash atau restart.
2. `healthcheck` native:
   - **Postgres:** `pg_isready -U awakai_user -d awakai_db`.
   - **Redis:** `redis-cli -a <password> ping`.
   - **Nginx:** Memanggil endpoint `/health` internal.
   - **Backend:** Memvalidasi socket `php-fpm -t`.
   - **Horizon:** Memeriksa status antrean worker via `php artisan horizon:status`.
   - **MinIO:** Memvalidasi status kesiapan `/minio/health/live`.
3. `depends_on` dengan `condition: service_healthy` untuk menjamin urutan booting container yang tepat (Database dan Redis wajib sehat sebelum Backend, Horizon, dan Nginx mulai memproses lalu lintas).

---

## 4. ISOLASI JARINGAN & PENANGANAN OAUTH TUNNELING

### 4.1 Isolasi Jaringan Internal (`awak-network`)
Seluruh container backend berkomunikasi menggunakan DNS internal Docker (`postgres`, `redis`, `minio`, `backend`). Port database dan redis diekspos ke host hanya untuk kenyamanan debugging database GUI lokal (misal: DBeaver, TablePlus).

### 4.2 Solusi Anti-Dead-End OAuth Lokal
Salah satu kendala umum pengembangan aplikasi media sosial lokal adalah penolakan redirect URI `http://localhost` oleh Meta, TikTok, dan Google OAuth:
1. Konfigurasi `.env` menyediakan variabel `APP_OAUTH_REDIRECT_BASE_URL`.
2. Pengembang dapat menjalankan tunnel HTTPS seperti **Ngrok** (`ngrok http 80`) atau **Cloudflare Tunnel**.
3. Cukup atur nilai `APP_OAUTH_REDIRECT_BASE_URL=https://awakai.ngrok-free.app` di `.env`, maka seluruh alur callback OAuth 2.0 Meta, TikTok, Google, dan LinkedIn akan berfungsi penuh tanpa modifikasi kode.

---

## 5. PANDUAN MENJALANKAN LINGKUNGAN PENGEMBANGAN

### Langkah 1: Kloning & Persiapan Environment
```bash
cp .env.example .env
```
*(Sesuaikan kredensial dan API keys jika sudah tersedia)*.

### Langkah 2: Build & Jalankan Seluruh Kontainer
```bash
docker compose up -d --build
```

### Langkah 3: Periksa Status Kesihatan Layanan
```bash
docker compose ps
```
Pastikan seluruh service berstatus `Up (healthy)`.

### Langkah 4: Jalankan Migrasi Database & Seeding Awal (Pada Phase 1)
```bash
docker compose exec backend php artisan key:generate
docker compose exec backend php artisan migrate --seed
```

### Langkah 5: Mengakses Layanan
- **Web App Dashboard:** `http://localhost` (Port 80) atau `http://localhost:3000` (Direct Vite).
- **REST API Endpoint:** `http://localhost/api/v1`
- **Laravel Horizon Dashboard:** `http://localhost/horizon`
- **MinIO Object Storage Console:** `http://localhost:9003` (User: `awakai_minio_admin`, Pass: `awakai_minio_secret`).
