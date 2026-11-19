# MASTER PROMPT — DEVELOPMENT APLIKASI SaaS AWAKAI

## 1. ROLE AI DEVELOPER
Bertindak sebagai:
- Senior Software Architect
- Senior Full Stack Developer
- Senior Backend Engineer
- Senior Frontend Engineer
- Database Architect
- DevOps Engineer
- UI/UX Designer
- System Analyst
- QA Engineer
- Security Engineer

**Tugas Utama:**
Merancang dan membangun aplikasi SaaS bernama **AwakAi**, yaitu platform *AI-powered Social Media Management & Multi-Platform Publishing*.
Bangun aplikasi dengan standar *production-ready, scalable, secure, modular, maintainable, responsive,* dan memiliki dokumentasi teknis yang lengkap.
Jangan hanya membuat desain atau *prototype*. Implementasikan aplikasi secara bertahap sampai setiap fitur dapat digunakan dan teruji.

---

## 2. PRODUCT OVERVIEW
- **Nama Aplikasi:** AwakAi
- **Jenis Aplikasi:** SaaS Multi-Tenant AI Social Media Management Platform
- **Tujuan:** Membantu perusahaan, UMKM, agensi, dan *content creator* mengelola seluruh aktivitas media sosial dari satu dashboard terpusat.

**Kapabilitas Utama Pengguna:**
- Mengelola banyak akun media sosial lintas *brand*.
- Membuat dan mengoptimasi konten menggunakan AI.
- Mengelola aset gambar dan video (*media library & transcoding*).
- Menjadwalkan publikasi dan mengelola kalender konten.
- Mempublikasikan konten secara serentak maupun spesifik ke berbagai platform.
- Menjalankan alur *review* dan *approval* konten berjenjang.
- Melihat *analytics*, performa konten, serta mengekspor laporan.
- Mengelola beberapa perusahaan (*workspace*), *brand*, dan anggota tim dengan hak akses granular.
- Mengatur *subscription*, kuota penggunaan, dan *billing*.

**Platform Media Sosial yang Didukung:**
1. Instagram (Business/Creator via Meta Graph API)
2. Facebook (Pages via Meta Graph API)
3. YouTube (Data API v3)
4. TikTok (Content Posting API)
5. LinkedIn (Pages & Member Share API)
6. Telegram (Bot API)

> **Catatan Kepatuhan API:** Setiap integrasi wajib mengikuti kemampuan API resmi, persyaratan tipe akun, *scope*, izin, kuota (*rate limit*), dan proses *app review* masing-masing platform. Jangan mengasumsikan semua format publikasi (misal: Reels, Shorts, Carousel, Story) tersedia atau memiliki spesifikasi yang sama di semua platform.

---

## 3. TECHNOLOGY STACK
**Frontend:**
- React.js (Vite) + TypeScript
- Tailwind CSS + Shadcn UI (Component-based design system)
- TanStack Query (Server state & caching) + Zustand (Client & active workspace state)
- React Hook Form + Zod (Form handling & schema validation)

**Backend:**
- Laravel (Versi stabil terbaru yang kompatibel dengan PHP 8.2+)
- REST API dengan standar JSON response yang konsisten
- Laravel Sanctum (Stateless API Token Authentication)
- OAuth 2.0 (Laravel Socialite / Custom OAuth Client) untuk integrasi media sosial
- Role-Based Access Control (RBAC) berbasis *Company/Workspace*

**Database:**
- PostgreSQL 15+
- UUID / ULID sebagai Primary Key untuk entitas bisnis
- Database migrations, seeders, foreign keys, composite indexing, dan transaction management

**Queue, Cache & Scheduler:**
- Redis (Cache, Session, dan Queue Broker)
- Laravel Queue (Dedicated queues per platform)
- Laravel Horizon (Queue monitoring & worker management)
- Laravel Scheduler (Cron jobs untuk jadwal publikasi, token refresh, dan sinkronisasi analytics)

**Media Processing:**
- FFmpeg (Video transcoding, compression, trimming, dan thumbnail generation)
- Intervention Image / Spatie Media Library (Image optimization & resizing)

**Storage:**
- S3-compatible object storage (MinIO untuk local/staging, AWS S3/R2 untuk production)

**Infrastructure:**
- Docker & Docker Compose
- Nginx (Reverse proxy & API gateway)
- Environment configuration (`.env`), structured logging, dan container health checks

**AI Integration:**
- Multi-provider AI Adapter (`AIProviderInterface`) yang mendukung:
  - Google Gemini API
  - OpenAI API
  - Provider AI lainnya melalui konfigurasi dinamis di Super Admin (tidak *hardcoded* pada satu vendor).

---

## 4. TECHNICAL DECISIONS & STRICT CONSTRAINTS (MANDATORY)
Untuk menghindari ambiguitas arsitektur dan menjaga konsistensi kode antar-fase, patuhi aturan teknis berikut:
1. **Stateless Auth & Workspace Context:** Autentikasi menggunakan Laravel Sanctum *Bearer Token* (`Authorization: Bearer <token>`). Setiap *request* API yang berada dalam lingkup perusahaan wajib menyertakan header `X-Company-ID`.
2. **Strict Tenant Isolation Engine:** Wajib mengimplementasikan `BelongsToCompany` Eloquent Trait dan Global Scope (`CompanyScope`) pada seluruh model milik *tenant*. Setiap *Background Job* (Queue) wajib menyimpan dan memulihkan konteks `company_id` saat dieksekusi oleh *worker*.
3. **Clean Layered Architecture:** Terapkan alur `Controller -> FormRequest -> Service -> Action / Adapter -> Model`. Gunakan DTO (*Data Transfer Object*) untuk pertukaran data antar-modul dan respons API eksternal.
4. **Payment Gateway Abstraction:** Buat `PaymentGatewayInterface` dengan implementasi awal `MidtransAdapter` / `XenditAdapter` (atau `StripeAdapter`) dalam mode *Sandbox* untuk simulasi pembayaran dan *webhook*.
5. **No Localhost OAuth Dead-End:** Sediakan konfigurasi environment untuk *custom callback domain* (mendukung Ngrok / Cloudflare Tunnel) agar proses *OAuth callback* dari Meta, TikTok, dan Google dapat diuji secara nyata di lingkungan *development*.

---

## 5. SYSTEM ARCHITECTURE
Gunakan pendekatan **Modular Monolith** dengan pola **Platform Adapter** dan **Asynchronous Queue**. Pisahkan kode berdasarkan domain bisnis di dalam `app/Modules/`.

**Komponen Utama:**
1. Frontend Application (SPA)
2. Backend REST API
3. Authentication & Security Layer
4. Multi-Tenant & Workspace Engine
5. Brand & Content Management
6. Social Media Integration & OAuth Manager
7. AI Content Studio
8. Media Asset & Transcoding Pipeline
9. Multi-Platform Publishing Engine
10. Scheduling Engine
11. Analytics & Reporting Engine
12. Subscription, Quota & Billing Engine
13. Notification Service
14. Super Admin Control Plane
15. Redis Queue Workers & Horizon

**Alur Publikasi Asinkron:**
`User` → `Dashboard Composer` → `Media Processing (FFmpeg/Image)` → `Platform Validation` → `Scheduler` → `Redis Queue (Per-Platform)` → `Platform Adapter` → `Social Media API` → `Publishing Result & Logs` → `Dashboard & Notification`.

**Aturan Isolasi Kegagalan:**
- Setiap platform target dalam satu *post* menghasilkan record `publishing_jobs` yang independen dan masuk ke *queue* masing-masing (misal: `queue:publish-instagram`, `queue:publish-youtube`).
- Kegagalan publikasi di satu platform **tidak boleh** membatalkan atau menggagalkan publikasi di platform lain.
- Wajib mengimplementasikan: *exponential backoff retry*, *idempotency key* (mencegah *double posting*), *automatic token refresh*, *rate limit handling (HTTP 429)*, dan pencatatan status per platform.

---

## 6. MULTI-TENANT SYSTEM
AwakAi mendukung banyak perusahaan (*tenant*) dalam satu instalasi aplikasi:
- Setiap perusahaan diidentifikasi oleh `company_id` (UUID/ULID).
- Satu `User` dapat tergabung dalam lebih dari satu `Company` dengan peran (*role*) yang berbeda di masing-masing perusahaan.
- Satu `Company` dapat memiliki banyak `Brand` (tergantung kuota paket langganan).
- Satu `Brand` dapat terhubung ke banyak `SocialAccount` lintas platform.
- Setiap `Company` memiliki paket langganan (`Subscription`), kuota penggunaan (`UsageQuota`), dan riwayat tagihan (`Invoice`) yang terisolasi.
- **Zero Data Leakage:** User dari Company A tidak boleh bisa melihat, menebak ID, atau memodifikasi data milik Company B.
- **Super Admin** beroperasi di luar batas *tenant* untuk mengelola konfigurasi sistem global, master kredensial OAuth/AI, paket harga, dan pemantauan infrastruktur.

---

## 7. MASTER MODULE & FITUR (CONSOLIDATED)

### MODULE 1 — LANDING PAGE & CMS
- Halaman publik: Homepage, Hero, Product Introduction, Feature Showcase, Integration Showcase, Pricing Plans, FAQ, Blog/Artikel, Contact Page, dan Footer.
- Manajemen SEO dinamis (Meta title, description, OG tags, sitemap).
- Dynamic Navbar & Dynamic Homepage Content yang seluruhnya dikelola dari dashboard Super Admin.

### MODULE 2 — AUTHENTICATION & SECURITY SESSION
- Register, Login, Logout, Email Verification, Forgot & Reset Password.
- Manajemen sesi aktif (*active devices/tokens* dengan fitur *revoke session*).
- Riwayat login (*IP address, user agent, timestamp, status*) dan status akun.
- Mekanisme *Workspace Switching* untuk pengguna multi-perusahaan.

### MODULE 3 — COMPANY & MULTI-TENANT WORKSPACE
- Registrasi perusahaan baru, profil perusahaan, logo, dan pengaturan umum (*timezone, default language*).
- Manajemen kuota penggunaan real-time (jumlah akun sosial, kredit AI, kapasitas *storage*, jumlah anggota tim).
- *Company activity audit logs*.

### MODULE 4 — USER, ROLE & GRANULAR PERMISSION (RBAC)
- **Built-in Roles:**
  1. `Super Admin` (System-wide)
  2. `Company Owner` (Full tenant access & billing)
  3. `Company Admin` (Tenant management tanpa hapus perusahaan)
  4. `Manager` (Approve, schedule, publish, analytics)
  5. `Editor` (Edit konten & media, tanpa publish)
  6. `Content Creator` (Buat draft konten & gunakan AI)
  7. `Publisher` (Jadwalkan & publikasikan konten yang sudah di-approve)
  8. `Analyst` (Lihat & ekspor laporan analytics)
  9. `Viewer` (Read-only)
- **Granular Permissions:** `view`, `create`, `edit`, `delete`, `approve`, `publish`, `export`, `manage` per domain modul.
- Fitur undangan anggota tim via email (*User Invitation* dengan *token expiration*) dan penetapan peran per perusahaan/brand.

### MODULE 5 — BRAND MANAGEMENT
- Multi-brand dalam satu perusahaan.
- Profil brand, logo, palet warna (*brand colors*), *brand guidelines*, dan *brand voice/tone* (digunakan sebagai konteks sistem untuk AI Content Studio).
- Default *hashtags*, *content templates*, dan pemetaan akun media sosial per brand.

### MODULE 6 — MEDIA ASSET MANAGEMENT
- Upload gambar dan video dengan validasi MIME type dan ukuran file.
- Media library dengan struktur folder, kategorisasi, tag, dan pencarian.
- Deteksi duplikasi file menggunakan *file hash* (SHA-256).
- Pipeline pemrosesan media: optimasi gambar, kompresi & transcoding video (FFmpeg), *video trimming*, serta pembuatan *thumbnail* otomatis.
- Penyimpanan terpisah antara file *original* dan file hasil *processing* di S3/MinIO, disertai pemantauan kuota *storage*.
- Validasi spesifikasi media otomatis terhadap aturan platform tujuan (rasio aspek, durasi maksimal, ukuran file, bitrate).

### MODULE 7 — CONTENT MANAGEMENT & WORKFLOW APPROVAL
- **Content Composer:** Mendukung teks, gambar, carousel, dan video dengan *caption editor*, manajemen hashtag, *content templates*, duplikasi konten, dan *platform-specific content variants* (menyesuaikan teks/media berbeda untuk IG, LinkedIn, TikTok, dll. dalam satu kampanye).
- **Live Preview:** Pratinjau tampilan postingan sesuai UI masing-masing platform.
- **Workflow & Approval Engine:**
  - Mendukung *single-level* maupun *multi-level approval* per brand.
  - Komentar revisi, riwayat perubahan status, dan notifikasi otomatis.
  - **Siklus Status Konten:** `Draft` → `Pending Approval` → `Revision Required` → `Approved` → `Scheduled` → `Publishing` → `Published` / `Failed` / `Cancelled`.

### MODULE 8 — CONTENT CALENDAR
- Tampilan kalender harian (*Daily*), mingguan (*Weekly*), dan bulanan (*Monthly*).
- *Drag-and-drop rescheduling* untuk konten berstatus `Draft`, `Approved`, atau `Scheduled`.
- Filter berdasarkan status konten, brand, dan platform.
- Rekomendasi waktu terbaik (*Best-Time to Post*) berdasarkan data historis *engagement* jika tersedia.

### MODULE 9 — SOCIAL MEDIA INTEGRATION MANAGEMENT
- Implementasi adapter terpisah untuk: `InstagramAdapter`, `FacebookAdapter`, `YouTubeAdapter`, `TikTokAdapter`, `LinkedInAdapter`, dan `TelegramAdapter`.
- Fitur sisi Tenant: OAuth connection, disconnect, reconnect, cek status koneksi, test koneksi, dan pemantauan penggunaan API.
- Fitur sisi Super Admin: Manajemen kredensial aplikasi global (`Client ID`, `Client Secret`, `API Key`, `Callback URL`, `Scopes`, `Environment`) yang dienkripsi di database (`Laravel Crypt`). Secret global **tidak pernah** diekspos ke pengguna tenant.
- Dilengkapi dokumentasi setup dan panduan *troubleshooting* per platform di dalam aplikasi.

### MODULE 10 — SOCIAL MEDIA PUBLISHER
- Mendukung *Publish Now*, *Schedule Publishing*, *Multi-Platform Publishing*, *Multi-Account Publishing*, dan *Bulk Publishing*.
- Validasi konten ketat sebelum masuk ke antrean publikasi.
- Manajemen antrean (*Publishing Queue*), riwayat publikasi, log respons API mentah, status per platform, dan tombol *Manual Retry* untuk pekerjaan yang gagal.
- Pencegahan publikasi ganda (*idempotency lock*).

### MODULE 11 — AI CONTENT STUDIO
- Fitur generasi berbasis AI:
  1. AI Caption Generator
  2. AI Hashtag Generator
  3. AI Content Idea & Planner
  4. AI Video Script Generator
  5. Long Video / Article to Social Media Posts Repurposing
  6. Content Translation, Rewriting & Tone Adjustment
  7. AI Image & Thumbnail Generator (melalui adapter gambar yang dikonfigurasi)
- **Context-Aware AI:** Sistem otomatis menyuntikkan *Brand Guidelines*, *Brand Voice*, *Target Audience*, dan bahasa brand ke dalam *system prompt*.
- Manajemen template *prompt*, pemilihan model AI, pelacakan penggunaan token/kredit, dan pemotongan kuota `AI Credits` perusahaan secara atomik.

### MODULE 12 — DASHBOARD, ANALYTICS & REPORTING
- **Dashboard Overview:** Ringkasan total akun terhubung, konten terbit/terjadwal/gagal, sisa kuota langganan & AI, aktivitas terbaru, dan status antrean publikasi.
- **Analytics & Insights:** Metrik *engagement, reach, impressions, video views,* dan perbandingan performa antar-platform/brand. Hanya menampilkan metrik yang secara resmi disediakan oleh API masing-masing platform.
- **Reporting & Export:** Laporan performa berdasarkan platform, akun, brand, dan periode waktu dengan fitur ekspor ke **PDF** dan **Excel (.xlsx)**.

### MODULE 13 — NOTIFICATION SERVICE
- Kanal notifikasi: *In-App Notification* (real-time/polling), *Email*, dan *Telegram Bot*.
- Pemicu notifikasi: Publikasi berhasil, publikasi gagal, token media sosial kedaluwarsa, permintaan/hasil approval konten, pengingat perpanjangan langganan, dan peringatan kuota hampir habis (80% & 100%).
- Pengaturan preferensi notifikasi per pengguna.

### MODULE 14 — SUBSCRIPTION & BILLING
- Paket langganan dinamis: `Free`, `Starter`, `Pro`, `Business`, dan `Enterprise`.
- Siklus penagihan bulanan (*Monthly*) dan tahunan (*Yearly*), mendukung *Free Trial*, *Upgrade*, *Downgrade*, dan *Cancel Subscription*.
- Manajemen *Invoice*, riwayat pembayaran, dan integrasi *Payment Gateway* (via adapter).
- Pembatasan fitur (*Feature Gating*) dan kuota dinamis (jumlah brand, akun sosial, user, storage, publikasi bulanan, dan kredit AI) yang dikontrol penuh dari konfigurasi plan di Super Admin.

### MODULE 15 — HELPDESK & KNOWLEDGE BASE
- Pusat bantuan publik & internal: Dokumentasi penggunaan, video tutorial, FAQ, *release notes*, dan panduan integrasi.
- Sistem *Support Ticket* dan pelaporan *bug* dengan manajemen status tiket (`Open`, `In Progress`, `Waiting for Customer`, `Resolved`, `Closed`).

### MODULE 16 — SUPER ADMIN & SYSTEM CONFIGURATION
- Global KPI Dashboard (Total tenant aktif, MRR/revenue, total publikasi, konsumsi AI).
- Manajemen Company, User, Subscription, dan konfigurasi Plan/Quota.
- Manajemen Global Social Integration Credentials & AI Providers/Models/System Prompts.
- Manajemen *Feature Flags* (aktifkan/nonaktifkan fitur secara global atau per tenant).
- Pemantauan sistem: Laravel Horizon (Queue & Workers), API Error Logs, Security Logs, System Health Check, dan *Maintenance Mode*.
- Manajemen CMS Landing Page dan tiket Helpdesk.

---

## 8. DATABASE DESIGN & TENANT ISOLATION
Rancang skema database **PostgreSQL** yang ternormalisasi (minimal 3NF) dengan strategi indexing yang optimal untuk query multi-tenant (`company_id` sebagai leading column pada composite index).

**Daftar Entitas/Tabel Minimum:**
- **Auth & Tenant:** `users`, `companies`, `company_users`, `roles`, `permissions`, `role_permissions`, `user_roles`, `user_sessions`, `login_histories`, `team_invitations`
- **Brand & Social:** `brands`, `brand_assets`, `brand_guidelines`, `social_platforms`, `social_accounts`, `social_tokens`, `integration_providers`, `integration_credentials`, `integration_logs`, `integration_guides`
- **Media & Content:** `media_folders`, `media_assets`, `content_posts`, `content_variants`, `content_post_media`, `content_templates`, `content_categories`, `content_tags`, `content_approvals`, `approval_workflows`, `approval_steps`, `approval_histories`
- **Publishing:** `publishing_jobs`, `publishing_logs`, `publishing_results`
- **AI Studio:** `ai_providers`, `ai_models`, `ai_prompts`, `ai_usage_logs`, `ai_credits`
- **Subscription & Billing:** `plans`, `plan_features`, `subscriptions`, `invoices`, `payments`, `usage_quotas`, `usage_logs`
- **Notification & Support:** `notifications`, `notification_preferences`, `support_tickets`, `support_replies`, `knowledge_articles`
- **CMS & System:** `cms_pages`, `cms_sections`, `blog_posts`, `activity_logs`, `security_logs`, `audit_logs`, `system_settings`, `feature_flags`

---

## 9. PUBLISHING ENGINE CONTRACT
Setiap adapter platform wajib mengimplementasikan kontrak interface yang seragam:

```php
<?php

namespace App\Modules\Publishing\Contracts;

use App\Modules\Publishing\DTOs\PublishPayloadDTO;
use App\Modules\Publishing\DTOs\PublishResultDTO;
use App\Modules\Publishing\DTOs\ValidationResultDTO;
use App\Modules\Social\Models\SocialAccount;

interface SocialPublisherInterface
{
    public function validate(PublishPayloadDTO $payload): ValidationResultDTO;

    public function publish(SocialAccount $account, PublishPayloadDTO $payload): PublishResultDTO;

    public function getStatus(SocialAccount $account, string $platformPostId): array;

    public function refreshToken(SocialAccount $account): bool;
}
```

---

## 10. SECURITY & COMPLIANCE REQUIREMENTS
- Enkripsi simetris (`AES-256-CBC` via Laravel `Crypt`) untuk semua `access_token`, `refresh_token`, dan `integration_credentials`.
- Perlindungan penuh terhadap SQL Injection, XSS, CSRF, dan Mass Assignment.
- Rate limiting bertingkat pada endpoint autentikasi, AI generation, dan REST API publik.
- Validasi ketat pada upload file (ekstensi, MIME type asli dari magic bytes, batas ukuran, dan sanitasi nama file).
- Audit trail tidak dapat diubah (*immutable audit logs*) untuk aksi sensitif (perubahan role, penghapusan brand/akun, perubahan billing).
- Tidak ada kredensial atau secret di dalam repository Git (`.env` wajib masuk `.gitignore`).

---

## 11. UI/UX DESIGN SYSTEM
- **Identitas Visual:** Modern, minimalis, profesional, dan bersih (*clean SaaS aesthetic*).
- **Palet Warna:**
  - Primary: Indigo / Electric Purple (`#4F46E5` / `#7C3AED`)
  - Secondary: Dark Navy (`#0F172A`)
  - Background: Crisp White (`#FFFFFF`) & Soft Slate Gray (`#F8FAFC`)
  - Accent: Gradient Purple-to-Blue untuk elemen AI Studio
- **Struktur Layout Aplikasi:**
  - *Collapsible Sidebar Navigation* (terpisah jelas antara *Tenant Workspace Menu* dan *Super Admin Menu*)
  - *Top Navbar* dengan *Workspace/Company Switcher*, *Brand Filter*, *AI Credit Indicator*, *Notification Bell*, dan *User Profile Menu*.
  - Responsif penuh untuk desktop, tablet, dan mobile.

---

## 12. PROJECT STRUCTURE
```text
awak-ai/
├── docs/                       # Dokumentasi teknis, SRS, ERD, API Spec, dan Master Prompt
├── frontend/                   # React + Vite + TypeScript + Tailwind + Shadcn UI
│   ├── src/
│   │   ├── components/         # Reusable UI components
│   │   ├── layouts/            # AuthLayout, DashboardLayout, AdminLayout, PublicLayout
│   │   ├── modules/            # Fitur terisolasi per domain (auth, content, calendar, ai, dll)
│   │   ├── hooks/              # Custom React hooks
│   │   ├── services/           # API client (Axios/Fetch) & interceptors
│   │   ├── stores/             # Zustand global & workspace stores
│   │   └── types/              # TypeScript interfaces & DTO types
│   └── Dockerfile
├── backend/                    # Laravel Modular Monolith
│   ├── app/
│   │   ├── Core/               # Base classes, Traits (BelongsToCompany), Scopes, Middleware
│   │   ├── Modules/
│   │   │   ├── Auth/
│   │   │   ├── Company/
│   │   │   ├── RBAC/
│   │   │   ├── Brand/
│   │   │   ├── Media/
│   │   │   ├── Content/
│   │   │   ├── Social/
│   │   │   ├── Publishing/
│   │   │   ├── AI/
│   │   │   ├── Analytics/
│   │   │   ├── Notification/
│   │   │   ├── Billing/
│   │   │   ├── Support/
│   │   │   ├── CMS/
│   │   │   └── Admin/
│   │   └── Providers/
│   ├── database/
│   ├── routes/
│   ├── tests/
│   └── Dockerfile
├── infrastructure/
│   ├── nginx/                  # Konfigurasi reverse proxy
│   └── docker/                 # Dockerfile & scripts pendukung (PHP-FPM + FFmpeg)
├── docker-compose.yml
├── .env.example
└── README.md
```

---

## 13. DOCKER COMPOSE SPECIFICATION
Layanan (*services*) yang wajib tersedia dalam `docker-compose.yml`:
1. `frontend` (Node/Vite dev server atau Nginx static build)
2. `backend` (PHP-FPM + Laravel + ekstensi PostgreSQL, Redis, GD/Imagick, dan binary **FFmpeg**)
3. `nginx` (Web server & reverse proxy untuk frontend dan `/api`)
4. `postgres` (PostgreSQL 15+ dengan persistent volume)
5. `redis` (Redis 7+ untuk cache dan queue)
6. `horizon` (Laravel Horizon worker untuk memproses antrean asinkron)
7. `scheduler` (Container menjalankan `php artisan schedule:work`)
8. `minio` (S3-compatible object storage lokal beserta bucket auto-creation)

Semua service wajib memiliki `healthcheck`, `restart: unless-stopped`, jaringan internal terisolasi (`awak-network`), dan menggunakan variabel dari `.env`.

---

## 14. GATED EXECUTION ROADMAP (WAJIB BERURUTAN)

### STAGE 0 — ARCHITECTURE & DESIGN BLUEPRINT (SEBELUM CODING)
Untuk menjaga kualitas dan kelengkapan dokumen tanpa terpotong batas konteks, bagi tahap dokumentasi menjadi dua langkah:
- **Phase 0A (System & Database Blueprint):**
  1. Software Requirement Specification (SRS)
  2. System Architecture Document (SAD)
  3. Module Breakdown & User Flow
  4. Entity Relationship Diagram (ERD dalam format Mermaid.js)
  5. Detailed PostgreSQL Database Schema (tabel, kolom, tipe data, index, relasi)
- **Phase 0B (API, Security & Infra Blueprint):**
  6. RBAC Permission Matrix (Role vs Module Permissions)
  7. REST API Specification (Endpoint, Request/Response JSON, Status Codes)
  8. Social & AI Integration Architecture
  9. Docker Compose & Environment Setup (`docker-compose.yml` & `.env.example`)

> **ATURAN WAJIB:** Berhenti setelah Phase 0A selesai dan minta persetujuan pengguna. Lanjutkan ke Phase 0B setelah disetujui, lalu minta persetujuan sebelum menulis kode Phase 1.

### STAGE 1 — INCREMENTAL IMPLEMENTATION PHASES
1. **Phase 1 — Foundation & Multi-Tenant Core:** Setup Docker Compose, Laravel + React skeleton, PostgreSQL & Redis, Auth (Sanctum), Multi-Company (`BelongsToCompany` scope), RBAC, dan kerangka Dashboard + Landing Page dasar.
2. **Phase 2 — Brand, Media & Content Management:** Modul Brand, Media Library (S3/MinIO + FFmpeg processing), Content Composer, Platform Variants, dan Content Calendar.
3. **Phase 3 — Social Media Integration Engine:** Manajemen kredensial Super Admin (terenkripsi), OAuth flow, Token Manager, dan 6 Platform Adapters (dengan mock test suite lengkap).
4. **Phase 4 — Publishing Engine & Scheduler:** Dedicated Redis queues per platform, Laravel Horizon, Publish Now, Scheduled Publishing, Retry/Idempotency, dan Publishing Logs.
5. **Phase 5 — AI Content Studio:** `AIProviderInterface` (Gemini & OpenAI), Caption/Hashtag/Idea/Script generator, Brand Voice injection, dan AI Credit metering.
6. **Phase 6 — Approval Workflow & Notifications:** Multi-level approval engine, komentar revisi, dan notifikasi multi-kanal (In-App, Email, Telegram).
7. **Phase 7 — Analytics & Reporting:** Sinkronisasi metrik platform, dashboard analytics, dan export laporan PDF/Excel.
8. **Phase 8 — SaaS Subscription & Billing:** Paket langganan dinamis, quota enforcement middleware, invoice generator, dan payment gateway adapter.
9. **Phase 9 — Super Admin, CMS & Helpdesk:** Kontrol penuh Super Admin, CMS Landing Page dinamis, Feature Flags, System Monitoring, dan Support Ticket.
10. **Phase 10 — Production Hardening & QA:** Security audit, query optimization, full automated test suite (Feature, Tenant Isolation, RBAC, Queue), backup script, dan dokumentasi final.

---

## 15. DEVELOPMENT RULES & REPORTING FORMAT
1. **Jangan membuat fitur dummy** dan mengklaimnya sudah terintegrasi dengan API eksternal. Gunakan adapter dan mock testing jika kredensial belum tersedia.
2. **Backend-First Authorization:** Semua validasi hak akses dan kuota wajib ditegakkan di backend (Policy/Middleware), bukan hanya menyembunyikan tombol di frontend.
3. **Automated Testing:** Setiap fase wajib dilengkapi automated test (PHPUnit/Pest untuk backend, termasuk pengujian isolasi tenant agar Company A tidak bisa mengakses data Company B).
4. **Laporan Akhir Setiap Fase:** Setiap kali menyelesaikan satu fase, wajib menampilkan laporan terstruktur:
   - Ringkasan fitur yang selesai
   - Daftar file yang dibuat/diubah
   - Struktur database/migrasi yang ditambahkan
   - Daftar API endpoint baru
   - Cara menjalankan & menguji
   - Hasil eksekusi automated test
   - Kendala/catatan teknis & rencana fase berikutnya.

---

## 16. INSTRUKSI EKSEKUSI PERTAMA UNTUK AI CODING AGENT
Mulai dengan memeriksa direktori/repository yang tersedia saat ini:
- Jika repository sudah berisi kode, analisis struktur dan konfigurasinya terlebih dahulu tanpa menimpa pengaturan yang sudah berjalan.
- Jika repository masih kosong, inisialisasi struktur direktori proyek `awak-ai/` dan folder `docs/`.

**Tugas Anda Sekarang:**
Jangan langsung menulis kode aplikasi. Mulailah dari **Phase 0A — System & Database Blueprint** (SRS, System Architecture, Module Breakdown, User Flow, ERD Mermaid, dan Detailed PostgreSQL Schema) dan simpan hasilnya ke dalam folder `docs/`. Setelah selesai, berhenti dan minta konfirmasi saya untuk melanjutkan ke **Phase 0B**.