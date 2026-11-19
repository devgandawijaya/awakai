# AWAKAI ARCHITECTURE & DESIGN BLUEPRINTS
## Dokumentasi Arsitektur & Spesifikasi Sistem AwakAi SaaS

Selamat datang di repositori dokumentasi teknis **AwakAi**, sebuah platform *SaaS Multi-Tenant AI-Powered Social Media Management & Multi-Platform Publishing*.

Dokumentasi ini disusun secara bertahap sesuai panduan **Gated Execution Roadmap** pada file `promt.md`.

---

## 📑 DAFTAR DOKUMEN BLUEPRINT

### TAHAP SELESAI: PHASE 0A — SYSTEM & DATABASE BLUEPRINT
| No | Dokumen | Lokasi File | Deskripsi Singkat |
|---|---|---|---|
| 1 | **Software Requirement Specification (SRS)** | [`docs/01-SRS.md`](01-SRS.md) | Cakupan sistem, 9 user personas, spesifikasi kebutuhan fungsional (FR-01 s.d. FR-16) untuk 16 modul utama, kebutuhan non-fungsional (Security, Zero Data Leakage, Rate Limits, Performance), dan asumsi API resmi. |
| 2 | **System Architecture Document (SAD)** | [`docs/02-SAD.md`](02-SAD.md) | Arsitektur Modular Monolith, Clean Layered Design (`Controller -> FormRequest -> Service -> Action/Adapter -> Model`), arsitektur isolasi multi-tenant (`BelongsToCompany` & `CompanyScope`), antrean asinkron independen per platform, Platform Adapter pattern, AI Context-Aware engine, dan topologi infrastruktur Docker. |
| 3 | **Module Breakdown & User Flows** | [`docs/03-MODULE-BREAKDOWN-AND-USER-FLOW.md`](03-MODULE-BREAKDOWN-AND-USER-FLOW.md) | Rincian komponen frontend & backend untuk 16 modul bisnis, serta 8 diagram alur interaksi pengguna (Registration, OAuth Connection, FFmpeg Media Transcoding, AI Studio, Composer & Variants, Approval Workflow, Publishing Pipeline, Billing). |
| 4 | **Entity Relationship Diagram (ERD)** | [`docs/04-ERD.md`](04-ERD.md) | Diagram relasi entitas visual lengkap berbasis Mermaid.js yang memodelkan 8 domain data dan lebih dari 50 tabel dengan kardinalitas dan foreign key yang ketat. |
| 5 | **Detailed PostgreSQL Database Schema** | [`docs/05-DATABASE-SCHEMA.md`](05-DATABASE-SCHEMA.md) | Spesifikasi skema tabel PostgreSQL 15+ ternormalisasi (kolom, tipe data, UUID primary key, composite indexing dengan `company_id` sebagai leading column, constraints, dan encrypted token fields). |

### TAHAP SELESAI: PHASE 0B — API, SECURITY & INFRA BLUEPRINT
| No | Dokumen | Lokasi File | Deskripsi Singkat |
|---|---|---|---|
| 6 | **RBAC Permission Matrix** | [`docs/06-RBAC-PERMISSION-MATRIX.md`](06-RBAC-PERMISSION-MATRIX.md) | Matriks hak akses komprehensif 9 peran terhadap seluruh granular permissions per domain, mapping Laravel Policy, dan aturan isolasi wewenang tenant vs sistem. |
| 7 | **REST API Specification** | [`docs/07-REST-API-SPECIFICATION.md`](07-REST-API-SPECIFICATION.md) | Spesifikasi endpoint RESTful API lengkap (URL, Header, Payload Request, Format Respons JSON standar, Error Code, dan HTTP Status Codes untuk seluruh modul). |
| 8 | **Social & AI Integration Architecture** | [`docs/08-INTEGRATION-ARCHITECTURE.md`](08-INTEGRATION-ARCHITECTURE.md) | Kontrak interface `SocialPublisherInterface` & `AIProviderInterface`, spesifikasi teknis 6 platform adapter (Meta, YouTube, TikTok, LinkedIn, Telegram), arsitektur AI Multi-Provider (Gemini & OpenAI), Brand Voice context injection, serta Payment Gateway abstraction. |
| 9 | **Infrastructure Setup & Docker Topology** | [`docs/09-INFRASTRUCTURE-SETUP.md`](09-INFRASTRUCTURE-SETUP.md) | Topologi kontainer Docker, rincian 8 service utama (Frontend, Backend, Nginx, PostgreSQL, Redis, Horizon, Scheduler, MinIO), health checks, network isolation, dan panduan running environment. |
| 10 | **Docker Compose & Environment Template** | [`docker-compose.yml`](../docker-compose.yml) & [`.env.example`](../.env.example) | Konfigurasi orkestrasi container dan template konfigurasi variabel lingkungan produksi dan lokal. |

---

## 🔒 PRINSIP & BATASAN ARSITEKTUR WAJIB (STRICT CONSTRAINTS)

1. **Stateless Auth & Workspace Context:**
   - Autentikasi berbasis Laravel Sanctum Bearer Token (`Authorization: Bearer <token>`).
   - Setiap request API wajib menyertakan header `X-Company-ID` untuk memvalidasi konteks workspace tenant aktif.
2. **Strict Tenant Isolation Engine (Zero Data Leakage):**
   - Penegakan di tingkat ORM melalui trait `BelongsToCompany` dan global scope `CompanyScope`.
   - Konteks `company_id` diserialisasi ke seluruh background job dan dipulihkan saat eksekusi worker di Laravel Horizon.
3. **Fault-Isolated Asynchronous Publishing:**
   - Dedicated queues per platform media sosial (`queue:publish-instagram`, `queue:publish-youtube`, dll.).
   - Kegagalan di satu platform tidak membatalkan penerbitan di platform lain.
   - Idempotency lock via Redis atomik dan exponential backoff retry untuk penanganan error 429 / gangguan jaringan.
4. **Enkripsi Kredensial & Token:**
   - Seluruh token (`access_token`, `refresh_token`) dan kredensial OAuth (`client_secret`) dienkripsi simetris menggunakan `AES-256-CBC` via Laravel Crypt.
5. **AI Multi-Provider Agnostic:**
   - Menggunakan kontrak `AIProviderInterface` yang mengabstraksi Google Gemini API dan OpenAI API dengan pemotongan kredit atomik di PostgreSQL.

---

## 🚀 LANGKAH BERIKUTNYA: PHASE 1 (IMPLEMENTASI KODE)

Sesuai aturan **Gated Execution Roadmap** pada `promt.md`:
> *"Lanjutkan ke Phase 0B setelah disetujui, lalu minta persetujuan sebelum menulis kode Phase 1."*

Setelah Phase 0B ini disetujui, tahap berikutnya adalah **Phase 1 — Foundation & Multi-Tenant Core**:
1. Inisialisasi skeleton aplikasi Backend Laravel (Modular Monolith) & Frontend React (Vite + TypeScript + Tailwind + Shadcn UI).
2. Setup migrasi database dasar PostgreSQL (Users, Companies, Roles, Permissions, UserRoles, CompanyUsers, Sessions, AuditLogs).
3. Implementasi core engine multi-tenant: Trait `BelongsToCompany`, `CompanyScope`, Middleware `EnsureValidCompanyContext`, dan resolver header `X-Company-ID`.
4. Implementasi API Autentikasi Stateless Sanctum (`register`, `login`, `logout`, `switch-workspace`).
5. Kerangka antarmuka Dashboard SPA dan Landing Page dasar.
6. Automated Unit & Feature Tests untuk Tenant Isolation & Auth.
