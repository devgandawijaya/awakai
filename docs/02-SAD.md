# SYSTEM ARCHITECTURE DOCUMENT (SAD)
## Proyek: AwakAi — AI-Powered Multi-Tenant Social Media Management SaaS
**Versi Dokumen:** 1.0.0  
**Status:** Phase 0A Blueprint  
**Arsitektur:** Modular Monolith with Asynchronous Queue & Platform Adapter Pattern  
**Tanggal:** 2026-11-19  

---

## 1. IKHTISAR ARSITEKTUR (ARCHITECTURAL OVERVIEW)

AwakAi mengadopsi pendekatan **Modular Monolith** dengan pemisahan domain bisnis yang tegas di sisi backend (`app/Modules/`) dan arsitektur berbasis komponen (*Feature-Sliced / Domain Modules*) di sisi frontend SPA. Pola arsitektur ini dipilih untuk:
1. Memaksimalkan kecepatan pengembangan (*developer velocity*) tanpa overhead latensi jaringan antar-mikroservis.
2. Memudahkan penegakan transaksi database ACID dan integritas referensial antar-entitas.
3. Menjamin isolasi domain yang rapi sehingga siap diekstraksi menjadi microservice independen jika beban trafik skala tinggi memerlukan partisi fisik di masa depan.

```mermaid
graph TB
    subgraph ClientLayer["Frontend Client Layer (React + Vite SPA)"]
        UI["Web Application (React, Vite, TS, Tailwind, Shadcn UI)"]
        State["State Management (Zustand: Workspace & Auth | TanStack Query: Server State)"]
    end

    subgraph GatewayLayer["Gateway & Reverse Proxy"]
        Nginx["Nginx Reverse Proxy & Static File Server"]
    end

    subgraph BackendApp["Backend Application (Laravel Modular Monolith - PHP 8.2+)"]
        AuthMiddleware["Sanctum Auth & CompanyContext Middleware"]
        ModulesRouter["Module Route Aggregator"]
        
        subgraph DomainModules["app/Modules/*"]
            ModAuth["Auth & Security"]
            ModTenant["Company & Workspace"]
            ModRBAC["RBAC & Team"]
            ModBrand["Brand Management"]
            ModMedia["Media & Transcoding"]
            ModContent["Content & Workflow"]
            ModSocial["Social Integration & OAuth"]
            ModPublishing["Publishing Engine"]
            ModAI["AI Content Studio"]
            ModAnalytics["Analytics & Reporting"]
            ModNotification["Notification Service"]
            ModBilling["Subscription & Billing"]
            ModAdmin["Super Admin Control Plane"]
        end
    end

    subgraph QueueStorageLayer["Asynchronous Workers & Data Stores"]
        Horizon["Laravel Horizon (Queue Workers)"]
        Scheduler["Laravel Scheduler (Cron)"]
        Postgres[(PostgreSQL 15+ Relational DB)]
        Redis[(Redis 7+ Cache & Queue Broker)]
        MinIO[(S3-Compatible Object Storage MinIO/AWS S3)]
        FFmpeg["FFmpeg Transcoding Engine"]
    end

    subgraph ExternalServices["External Ecosystem APIs"]
        SocialAPIs["Social Media APIs (Meta, YouTube, TikTok, LinkedIn, Telegram)"]
        AIAPIs["AI Providers (Google Gemini API, OpenAI API)"]
        PaymentGateways["Payment Gateways (Midtrans / Xendit / Stripe)"]
    end

    UI -->|HTTPS Requests + Bearer Token + X-Company-ID| Nginx
    Nginx -->|Proxy /api| BackendApp
    BackendApp --> AuthMiddleware
    AuthMiddleware --> ModulesRouter
    ModulesRouter --> DomainModules

    ModPublishing -.->|Dispatch Job| Redis
    ModMedia -.->|Dispatch Transcode Job| Redis
    Redis --> Horizon
    Horizon --> FFmpeg
    Horizon --> MinIO
    Horizon --> SocialAPIs

    ModAI --> AIAPIs
    ModBilling --> PaymentGateways
    BackendApp --> Postgres
    BackendApp --> Redis
    BackendApp --> MinIO
    Scheduler -->|Trigger Periodic Tasks| BackendApp
```

---

## 2. PRINSIP DESAIN & POLA ARSITEKTUR LAPISAN (LAYERED ARCHITECTURE)

Backend mengimplementasikan pola **Clean Layered Architecture** dengan alur data satu arah yang ketat:
```
HTTP Request → Controller → FormRequest (Validation) → Service (Business Logic) → Action / Adapter → Model (Eloquent ORM) → Database
                                                                  ↓
                                                      DTO (Data Transfer Object)
```

### 2.1 Tanggung Jawab Masing-Masing Lapisan:
1. **Controller (`app/Modules/{Domain}/Controllers`):**
   - Menerima HTTP Request, mendelegasikan validasi ke `FormRequest`.
   - Mengambil konteks `Company` dari request context.
   - Memanggil `Service` atau `Action` terkait.
   - Mengembalikan response JSON standar yang seragam (`ApiResponse::success` atau `ApiResponse::error`).
   - Tidak boleh mengandung query database atau business logic langsung.

2. **FormRequest (`app/Modules/{Domain}/Requests`):**
   - Menangani validasi input schema, sanitasi tipe data, dan otorisasi level request.
   - Mengembalikan pesan error validasi terstruktur (HTTP 422).

3. **Data Transfer Object (`app/Modules/{Domain}/DTOs`):**
   - Objek data strongly-typed yang memvalidasi struktur data saat berpindah antar modul atau saat menerima respon dari API eksternal pihak ketiga.

4. **Service (`app/Modules/{Domain}/Services`):**
   - Mengorkestrasi aturan bisnis (*business logic*), kalkulasi kuota, pengecekan otorisasi tingkat domain, dan transaksi database (`DB::transaction`).

5. **Action / Platform Adapter (`app/Modules/{Domain}/Actions` & `Adapters`):**
   - Unit logika spesifik yang melakukan satu tugas tunggal (*Single Responsibility Principle*).
   - Adapter membungkus SDK/API pihak ketiga di balik interface terstandardisasi.

6. **Model & Trait (`app/Modules/{Domain}/Models`):**
   - Representasi entitas database Eloquent.
   - Mengimplementasikan `BelongsToCompany` trait untuk otomatisasi tenant filtering.

---

## 3. MULTI-TENANT ISOLATION ENGINE (ZERO DATA LEAKAGE)

Keamanan dan isolasi data antar-perusahaan merupakan batasan arsitektur paling kritis (*strictly enforced constraint*).

```mermaid
sequenceDiagram
    autonumber
    actor User as Client (Frontend SPA)
    participant Nginx as Nginx API Gateway
    participant AuthMW as Sanctum & Context Middleware
    participant Controller as Domain Controller
    participant Scope as Eloquent Global Scope (CompanyScope)
    participant DB as PostgreSQL Database

    User->>Nginx: GET /api/v1/posts (Header: Bearer Token, X-Company-ID: UUID-A)
    Nginx->>AuthMW: Forward Request
    AuthMW->>AuthMW: Authenticate User via Sanctum Token
    AuthMW->>AuthMW: Verify User is Member of Company UUID-A
    alt Invalid Company Access
        AuthMW-->>User: 403 Forbidden (Unauthorized Company Access)
    else Context Valid
        AuthMW->>AuthMW: Bind current_company_id = UUID-A to Service Container
        AuthMW->>Controller: Pass Request
        Controller->>Scope: Post::all()
        Note over Scope: Injects "WHERE company_id = UUID-A"
        Scope->>DB: SELECT * FROM content_posts WHERE company_id = 'UUID-A'
        DB-->>Controller: Return Tenant Isolated Data
        Controller-->>User: 200 OK (Standard JSON Response)
    end
```

### 3.1 Komponen Inti Multi-Tenancy:
1. **Header Konteks Workspace (`X-Company-ID`):**
   Setiap request API yang beroperasi pada lingkup tenant wajib menyertakan header `X-Company-ID`. Jika header kosong atau pengguna yang terautentikasi tidak memiliki relasi aktif di tabel `company_users` untuk ID tersebut, sistem menolak request dengan kode HTTP 403.
2. **Global Scope (`CompanyScope`):**
   Global scope Eloquent secara otomatis menambahkan klausa `WHERE company_id = ?` pada setiap operasi `SELECT`, `UPDATE`, dan `DELETE`.
3. **Trait `BelongsToCompany`:**
   Ditempelkan pada seluruh Model milik tenant:
   - Secara otomatis mengaitkan model ke `CompanyScope`.
   - Mengisi kolom `company_id` secara otomatis saat event model `creating` berjalan.
4. **Isolasi Background Job (Queue Context Restoration):**
   Ketika sebuah *Job* dimasukkan ke antrean Redis (misal: publikasi konten, proses video), `company_id` wajib diserialisasi ke dalam payload job. Saat worker mengeksekusi job tersebut di container terpisah, middleware job memulihkan konteks `CompanyContext::set($this->companyId)` sebelum business logic dieksekusi.
5. **Super Admin Bypass Exception:**
   Hanya pengguna dengan `ROLE_SUPER_ADMIN` yang mengakses endpoint khusus `/api/v1/admin/*` yang diizinkan memanggil query tanpa `CompanyScope` menggunakan metode eksplisit `withoutGlobalScope(CompanyScope::class)`.

---

## 4. ASYNCHRONOUS PUBLISHING ENGINE ARCHITECTURE

Publikasi media sosial adalah operasi I/O-heavy yang rentan terhadap latensi jaringan dan *rate limiting*. AwakAi menerapkan arsitektur publikasi asinkron berbasis antrean independen per platform.

```mermaid
flowchart TD
    Composer["Content Composer"] --> Validate["Pre-Publishing Validator (Specs, Media, Token)"]
    Validate -->|Valid| CreatePost["Create Post & Status: Scheduled/Publishing"]
    CreatePost --> SplitJobs["Split into Dedicated Platform Publishing Jobs"]
    
    SplitJobs --> JobIG["PublishingJob (Instagram)"]
    SplitJobs --> JobFB["PublishingJob (Facebook)"]
    SplitJobs --> JobYT["PublishingJob (YouTube)"]
    SplitJobs --> JobTK["PublishingJob (TikTok)"]
    SplitJobs --> JobLI["PublishingJob (LinkedIn)"]
    SplitJobs --> JobTG["PublishingJob (Telegram)"]

    subgraph RedisQueues["Redis Dedicated Queues"]
        QIG["queue:publish-instagram"]
        QFB["queue:publish-facebook"]
        QYT["queue:publish-youtube"]
        QTK["queue:publish-tiktok"]
        QLI["queue:publish-linkedin"]
        QTG["queue:publish-telegram"]
    end

    JobIG --> QIG
    JobFB --> QFB
    JobYT --> QYT
    JobTK --> QTK
    JobLI --> QLI
    JobTG --> QTG

    subgraph Workers["Laravel Horizon Worker Pool"]
        WIG["Instagram Worker"]
        WFB["Facebook Worker"]
        WYT["YouTube Worker"]
        WTK["TikTok Worker"]
        WLI["LinkedIn Worker"]
        WTG["Telegram Worker"]
    end

    QIG --> WIG
    QFB --> WFB
    QYT --> WYT
    QTK --> WTK
    QLI --> WLI
    QTG --> WTG

    subgraph Adapters["Platform Adapters (SocialPublisherInterface)"]
        AdIG["InstagramAdapter"]
        AdFB["FacebookAdapter"]
        AdYT["YouTubeAdapter"]
        AdTK["TikTokAdapter"]
        AdLI["LinkedInAdapter"]
        AdTG["TelegramAdapter"]
    end

    WIG --> AdIG
    WFB --> AdFB
    WYT --> AdYT
    WTK --> AdTK
    WLI --> AdLI
    WTG --> AdTG

    AdIG --> API_IG["Meta Graph API"]
    AdFB --> API_FB["Meta Graph API"]
    AdYT --> API_YT["YouTube Data API v3"]
    AdTK --> API_TK["TikTok Posting API"]
    AdLI --> API_LI["LinkedIn API"]
    AdTG --> API_TG["Telegram Bot API"]

    AdIG --> LogResult["Record Result & Raw API Log"]
    AdFB --> LogResult
    AdYT --> LogResult
    AdTK --> LogResult
    AdLI --> LogResult
    AdTG --> LogResult
```

### 4.1 Prinsip Kegagalan Terisolasi (Fault-Isolated Publishing):
- Satu postingan konten dengan target 3 platform (misal: Instagram, TikTok, LinkedIn) akan membuat **3 record independen** di tabel `publishing_jobs`.
- Jika API TikTok mengalami HTTP 429 atau error 500, worker TikTok akan menjadwalkan retry secara lokal, **tanpa menghentikan atau membatalkan publikasi di Instagram dan LinkedIn**.
- Setiap job memiliki status siklus sendiri: `queued`, `processing`, `success`, `failed`.

### 4.2 Idempotency Lock & Jitter Backoff:
- **Idempotency Key:** Dihitung dari `sha256(company_id + post_id + platform_id + scheduled_at)`. Sebelum eksekusi pemanggilan API eksternal, worker memperoleh *Redis Atomic Lock* selama 10 menit. Jika kunci sudah aktif, job duplikat langsung diabaikan.
- **Handling Rate Limit (HTTP 429):** Worker membaca header `Retry-After` dari respons API media sosial. Jika tidak ada header tersebut, worker menjadwalkan ulang job dengan formula eksponensial:  
  `delay = (2 ^ attempt) * 30 detik + random_jitter(0, 15 detik)`.

---

## 5. SOCIAL MEDIA INTEGRATION & OAUTH ARCHITECTURE

Integrasi media sosial mengikuti pola **Platform Adapter** yang patuh pada kontrak seragam `SocialPublisherInterface`.

```mermaid
classDiagram
    class SocialPublisherInterface {
        <<interface>>
        +validate(PublishPayloadDTO payload) ValidationResultDTO
        +publish(SocialAccount account, PublishPayloadDTO payload) PublishResultDTO
        +getStatus(SocialAccount account, string platformPostId) array
        +refreshToken(SocialAccount account) bool
    }

    class InstagramAdapter {
        -MetaGraphClient client
        +validate(PublishPayloadDTO payload) ValidationResultDTO
        +publish(SocialAccount account, PublishPayloadDTO payload) PublishResultDTO
        +getStatus(SocialAccount account, string platformPostId) array
        +refreshToken(SocialAccount account) bool
    }

    class FacebookAdapter {
        -MetaGraphClient client
        +validate(PublishPayloadDTO payload) ValidationResultDTO
        +publish(SocialAccount account, PublishPayloadDTO payload) PublishResultDTO
        +getStatus(SocialAccount account, string platformPostId) array
        +refreshToken(SocialAccount account) bool
    }

    class YouTubeAdapter {
        -GoogleApiClient client
        +validate(PublishPayloadDTO payload) ValidationResultDTO
        +publish(SocialAccount account, PublishPayloadDTO payload) PublishResultDTO
        +getStatus(SocialAccount account, string platformPostId) array
        +refreshToken(SocialAccount account) bool
    }

    class TikTokAdapter {
        -TikTokApiClient client
        +validate(PublishPayloadDTO payload) ValidationResultDTO
        +publish(SocialAccount account, PublishPayloadDTO payload) PublishResultDTO
        +getStatus(SocialAccount account, string platformPostId) array
        +refreshToken(SocialAccount account) bool
    }

    class LinkedInAdapter {
        -LinkedInApiClient client
        +validate(PublishPayloadDTO payload) ValidationResultDTO
        +publish(SocialAccount account, PublishPayloadDTO payload) PublishResultDTO
        +getStatus(SocialAccount account, string platformPostId) array
        +refreshToken(SocialAccount account) bool
    }

    class TelegramAdapter {
        -TelegramBotClient client
        +validate(PublishPayloadDTO payload) ValidationResultDTO
        +publish(SocialAccount account, PublishPayloadDTO payload) PublishResultDTO
        +getStatus(SocialAccount account, string platformPostId) array
        +refreshToken(SocialAccount account) bool
    }

    SocialPublisherInterface <|.. InstagramAdapter
    SocialPublisherInterface <|.. FacebookAdapter
    SocialPublisherInterface <|.. YouTubeAdapter
    SocialPublisherInterface <|.. TikTokAdapter
    SocialPublisherInterface <|.. LinkedInAdapter
    SocialPublisherInterface <|.. TelegramAdapter
```

### 5.1 Siklus Keamanan Kredensial OAuth:
1. **Master Kredensial Global:** Disimpan di tabel `integration_credentials` oleh Super Admin. Nilai `client_secret` dienkripsi simetris menggunakan `Crypt::encryptString()` (AES-256-CBC).
2. **Custom Domain Callback:** Variabel `.env` `APP_OAUTH_REDIRECT_BASE_URL` memungkinkan pengalihan callback ke domain tunneling publik (seperti `https://awakai.ngrok-free.app/api/v1/oauth/callback/{platform}`) untuk pengujian lokal yang valid.
3. **Penyimpanan Token Tenant:** Setiap koneksi akun menghasilkan record di `social_tokens`. Kolom `access_token` dan `refresh_token` dienkripsi penuh di database.
4. **Token Refresh Lifecycle:** Scheduled cron task (`php artisan social:refresh-tokens`) memeriksa token yang akan kedaluwarsa dalam 72 jam dan memicu pembaruan token secara otomatis di latar belakang.

---

## 6. AI CONTENT STUDIO ARCHITECTURE

Arsitektur modul AI dirancang modular dan agnostik terhadap vendor AI (*multi-provider*), mencegah vendor lock-in.

```mermaid
graph LR
    UserReq["User Prompt / Feature Request"] --> ContextEngine["Context Injection Engine"]
    BrandDB[(Brand Guidelines, Tone & Voice)] --> ContextEngine
    ContextEngine --> CombinedPrompt["Augmented System & User Prompt"]
    CombinedPrompt --> AIManager["AIManager / Factory"]
    
    AIManager -->|Active Provider: Gemini| GeminiAdapter["Google Gemini Adapter"]
    AIManager -->|Active Provider: OpenAI| OpenAIAdapter["OpenAI Adapter"]
    
    GeminiAdapter --> GeminiAPI["Google Gemini API (Flash/Pro)"]
    OpenAIAdapter --> OpenAIAPI["OpenAI API (GPT-4o/o3-mini)"]
    
    GeminiAPI --> Metering["Token & Credit Metering Service"]
    OpenAIAPI --> Metering
    Metering --> AtomicDB[(Atomic DB Deduction: ai_credits)]
    Metering --> FormattedOutput["Structured JSON / Text Response"]
```

### 6.1 Context-Aware Brand Injection:
Sebelum dikirim ke LLM, sistem otomatis menginjeksi konteks brand aktif:
```text
SYSTEM INSTRUCTION:
Anda adalah asisten AI resmi untuk Brand: {brand_name}.
Panduan Karakter & Brand Voice: {brand_voice} (Contoh: Profesional, ramah, persuasif).
Target Audiens: {target_audience}.
Bahasa Komunikasi: {brand_language}.
Gaya Penulisan: {writing_style_rules}.
Dilarang menggunakan kata-kata terlarang: {prohibited_words}.
```

### 6.2 Atomic Credit Metering:
Untuk mencegah *race condition* dan eksploitasi kredit, pemotongan kredit AI dijalankan dalam transaksi database menggunakan PostgreSQL row-level lock:
```sql
SELECT balance FROM ai_credits WHERE company_id = ? FOR UPDATE;
```
Jika saldo kredit tidak mencukupi estimasi kebutuhan minimum, permintaan dibatalkan dengan respons HTTP 402 (*Payment Required / Insufficient Credits*).

---

## 7. MEDIA PROCESSING & TRANSCODING PIPELINE

Modul media menangani pemrosesan aset gambar dan video sebelum dipublikasikan ke platform media sosial.

```mermaid
sequenceDiagram
    autonumber
    actor User as User / Creator
    participant API as Media API Controller
    participant Storage as MinIO / S3 Storage
    participant DB as PostgreSQL DB
    participant Queue as Redis Queue (media-processing)
    participant Worker as FFmpeg Worker Container

    User->>API: Upload Video/Image (Multipart Form Data)
    API->>API: Validate Magic Bytes MIME & Size
    API->>API: Compute SHA-256 Hash
    alt File Hash Exists in Company
        API-->>User: 200 OK (Return Existing Asset - Deduplicated)
    else New Asset
        API->>Storage: Store Original File (bucket: originals/{uuid}.ext)
        API->>DB: Insert media_assets (status: processing)
        API->>Queue: Dispatch ProcessMediaJob(asset_id)
        API-->>User: 202 Accepted (Asset Uploaded, Processing Started)
        Queue->>Worker: Consume ProcessMediaJob
        Worker->>Storage: Download Original File
        Worker->>Worker: Transcode Video via FFmpeg (H.264/AAC, Target Bitrate)
        Worker->>Worker: Extract Thumbnail at 00:00:01
        Worker->>Storage: Upload Processed Video (bucket: processed/{uuid}.mp4)
        Worker->>Storage: Upload Thumbnail (bucket: thumbnails/{uuid}.jpg)
        Worker->>DB: Update media_assets (status: ready, dimensions, duration, urls)
        Worker-->>User: Trigger In-App Notification (Media Ready)
    end
```

### 7.1 Aturan Transcoding & Optimasi FFmpeg:
- **Video Standard:** Codec `libx264`, Audio codec `aac`, Container `mp4`, Pixel Format `yuv420p` untuk kompatibilitas universal di semua platform media sosial.
- **Image Standard:** Optimasi kompresi lossless/lossy via Intervention Image/Spatie, konversi ke format WebP dan JPG dengan resolusi maksimum 2048px pada sisi terpanjang.
- **Spec Verification:** Menghitung durasi, rasio aspek, dan bitrate untuk mencocokkan batasan spesifik platform (misal: Instagram Reels maksimal 90 detik, TikTok maksimal 10 menit).

---

## 8. INFRASTRUCTURE & CONTAINER TOPOLOGY

Sistem dijalankan dalam lingkungan kontainer terisolasi (*Docker*) dengan topologi berikut:

| Nama Layanan | Image Dasar | Port Host:Container | Deskripsi Fungsi |
|---|---|---|---|
| `frontend` | Node 20-alpine (Dev) / Nginx (Prod) | 3000:3000 | Server antarmuka React + Vite SPA |
| `backend` | PHP 8.2-FPM + FFmpeg | 9000:9000 | Container REST API Laravel Modular |
| `nginx` | Nginx 1.25-alpine | 80:80, 443:443 | Web server reverse proxy dan API Gateway |
| `postgres` | PostgreSQL 15-alpine | 5432:5432 | Database utama relasional multi-tenant |
| `redis` | Redis 7.2-alpine | 6379:6379 | In-memory broker untuk cache, session, dan queue |
| `horizon` | PHP 8.2-CLI + FFmpeg | - | Supervisor worker untuk memproses antrean Redis |
| `scheduler`| PHP 8.2-CLI | - | Cron container menjalankan `schedule:work` |
| `minio` | MinIO RELEASE.* | 9002:9000, 9003:9001 | Penyimpanan objek kompatibel S3 lokal |

Jaringan internal: Seluruh service tergabung dalam Docker Bridge Network bernama `awak-network`. Port database PostgreSQL dan Redis hanya diekspos ke host lokal untuk keperluan debugging, sedangkan akses produksi ditutup hanya untuk jaringan kontainer internal.
