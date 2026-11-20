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

### TAHAP SELESAI: PHASE 10 — PRODUCTION HARDENING & SYSTEM HANDOVER
| No | Dokumen | Lokasi File | Deskripsi Singkat |
|---|---|---|---|
| 11 | **Production Deployment & Maintenance Guide** | [`docs/10-PRODUCTION-DEPLOYMENT-AND-MAINTENANCE.md`](10-PRODUCTION-DEPLOYMENT-AND-MAINTENANCE.md) | Panduan komprehensif deployment produksi (Docker & Kubernetes/Bare-Metal), konfigurasi security headers, SSL/TLS, database backup & disaster recovery playbook, dan monitoring stack. |
| 12 | **System Handover & Verification Report** | [`docs/11-SYSTEM-HANDOVER-AND-VERIFICATION.md`](11-SYSTEM-HANDOVER-AND-VERIFICATION.md) | Laporan serah terima sistem, ringkasan verifikasi seluruh fase implementasi (0A s.d. 10), matriks arsitektur, verifikasi isolasi multi-tenant, serta prosedur acceptance sign-off. |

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

## 🏆 STATUS PROJECT & ROADMAP EXECUTION: 100% COMPLETED

Seluruh 10 fase pengembangan sesuai panduan **Gated Execution Roadmap** pada `promt.md` telah berhasil diselesaikan secara tuntas dan terverifikasi:

- ✅ **Phase 0A & 0B**: System Architecture, ERD, Schema, API Specs, Security & Infra Blueprints.
- ✅ **Phase 1**: Foundation & Multi-Tenant Core (Sanctum Auth, RBAC, Multi-Tenant Engine `X-Company-ID`).
- ✅ **Phase 2**: Brand Management, Media Library (FFmpeg Deduplication) & Content Composer.
- ✅ **Phase 3**: Social Media Integration Engine (Instagram, Facebook, YouTube, TikTok, LinkedIn, Telegram Adapters).
- ✅ **Phase 4**: Fault-Tolerant Publishing Pipeline (Dedicated Redis Queues, Horizon, Atomic Lock, Exponential Backoff).
- ✅ **Phase 5**: AI Content Studio & Brand Voice Context Engine (Gemini & OpenAI Adapters, Atomic Credit Metering).
- ✅ **Phase 6**: Approval Workflow Engine & Multi-Channel Notifications (Database, Telegram Bot, Email).
- ✅ **Phase 7**: Analytics, Performance Metrics & Reporting Engine (PDF/Excel Export, Sync Cron Job).
- ✅ **Phase 8**: SaaS Subscription, Quota Enforcement & Billing Engine (Midtrans, Xendit, Stripe, Invoicing).
- ✅ **Phase 9**: Super Admin Control Plane, Dynamic CMS & Helpdesk Ticketing System.
- ✅ **Phase 10**: Production Hardening, Query Optimization, Automated Tests, Backup Scripts & System Handover.
