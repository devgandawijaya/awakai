# SOFTWARE REQUIREMENT SPECIFICATION (SRS)
## Proyek: AwakAi — AI-Powered Multi-Tenant Social Media Management SaaS
**Versi Dokumen:** 1.0.0  
**Status:** Phase 0A Blueprint  
**Target Rilis:** Production-Ready  
**Tanggal:** 2026-11-19  

---

## 1. PENDAHULUAN & RINGKASAN EKSEKUTIF

### 1.1 Latar Belakang
Pengelolaan media sosial modern untuk perusahaan, agensi periklanan, UMKM, dan kreator konten menghadapi tantangan fragmentasi platform, ketidakseragaman format media, kerumitan alur kerja persetujuan internal, dan inefisiensi pembuatan konten. Setiap platform (Instagram, Facebook, YouTube, TikTok, LinkedIn, Telegram) memiliki spesifikasi teknis, API endpoint, batasan kuota (*rate limits*), dan siklus token yang berbeda.

### 1.2 Tujuan Sistem
**AwakAi** dirancang sebagai platform Software as a Service (SaaS) Multi-Tenant berbasis cloud yang menyatukan:
1. **Multi-Brand & Multi-Account Management:** Pengelolaan terpusat akun media sosial dari berbagai brand di bawah satu atau banyak entitas bisnis (*company/workspace*).
2. **AI-Powered Content Generation:** Pembuatan draf konten, variasi teks (*caption*), tagar (*hashtags*), ide konten, naskah video (*script*), dan gambar menggunakan kecerdasan buatan terkontekstualisasi (*context-aware* terhadap *brand voice*).
3. **Automated Media Processing Pipeline:** Optimasi gambar dan pemrosesan video otomatis (transcoding FFmpeg, kompresi, pemotongan, dan pembuatan thumbnail) yang disesuaikan dengan aturan teknis setiap platform media sosial.
4. **Publishing & Scheduling Engine:** Mesin penjadwalan dan penerbitan konten asinkron dengan antrean independen per platform (*dedicated queues*), pencegah publikasi ganda (*idempotency*), penanganan *rate limit*, dan pemulihan otomatis jika terjadi kegagalan.
5. **Tiered Workflow & Approval:** Alur persetujuan konten bertingkat sebelum publikasi untuk menjaga kontrol kualitas dan kepatuhan merek.
6. **Unified Analytics & Reporting:** Pemantauan performa konten lintas platform dan pembuatan laporan otomatis dalam format PDF dan Excel.
7. **Multi-Tenant SaaS Engine:** Isolasi data ketat (*Zero Data Leakage*), sistem langganan dinamis, pembatasan kuota (*quota enforcement*), dan kontrol administratif Super Admin.

---

## 2. RUANG LINGKUP SISTEM (SCOPE OF SYSTEM)

### 2.1 Ruang Lingkup Termasuk (In-Scope)
- Antarmuka web responsif (desktop, tablet, mobile) berbasis React + TypeScript.
- RESTful API Backend berbasis Laravel Modular Monolith dengan autentikasi stateless (Laravel Sanctum).
- Database relasional PostgreSQL 15+ dengan partisi logis berbasis tenant (`company_id`).
- Antrean latar belakang (*background workers*) berbasis Redis dan Laravel Horizon.
- Penyimpanan objek kompatibel S3 (MinIO lokal / AWS S3/Cloudflare R2 produksi).
- Integrasi resmi OAuth 2.0 dan REST API untuk 6 platform:
  1. Meta Graph API (Instagram Business/Creator & Facebook Pages)
  2. Google YouTube Data API v3
  3. TikTok Content Posting API
  4. LinkedIn Pages & Member Share API
  5. Telegram Bot API
- Integrasi Multi-Provider AI (Google Gemini API & OpenAI API) dengan *dynamic provider switching*.
- Integrasi Payment Gateway Sandbox (Midtrans, Xendit, atau Stripe).

### 2.2 Ruang Lingkup Tidak Termasuk (Out-of-Scope)
- Akses ke akun personal Instagram atau Facebook profil pribadi yang tidak didukung secara resmi oleh Meta Graph API.
- Fitur scraping tidak resmi (unofficial API botting) yang melanggar Terms of Service media sosial.
- Pembayaran manual berbasis slip transfer bank tanpa verifikasi otomatis gateway.
- Aplikasi mobile native (iOS/Android) pada rilis v1 (antarmuka web dirancang mobile-responsive PWA-ready).

---

## 3. PENGGUNA SISTEM (USER PERSONAS & ROLES)

Sistem membedakan dua ranah akses utama: **Super Admin Control Plane** (lintas tenant) dan **Tenant Workspace** (terisolasi per perusahaan).

| Role ID | Nama Peran | Level | Deskripsi Hak Akses Utama |
|---|---|---|---|
| `ROLE_SUPER_ADMIN` | Super Admin | Sistem | Mengelola seluruh tenant, master OAuth credential, master AI provider, paket langganan, feature flag, dan monitoring server. |
| `ROLE_COMPANY_OWNER` | Company Owner | Tenant | Pemilik workspace perusahaan; kontrol penuh atas langganan, billing, anggota tim, brand, dan data bisnis. |
| `ROLE_COMPANY_ADMIN` | Company Admin | Tenant | Administrator operasional tenant; mengelola tim, brand, dan integrasi tanpa hak menghapus perusahaan atau transfer kepemilikan. |
| `ROLE_MANAGER` | Manager | Tenant | Meninjau (*review*), menyetujui (*approve*), menjadwalkan (*schedule*), menerbitkan konten, dan melihat laporan analitik. |
| `ROLE_EDITOR` | Editor | Tenant | Menyusun dan mengedit konten serta aset media; tidak memiliki otorisasi penerbitan langsung tanpa persetujuan. |
| `ROLE_CONTENT_CREATOR`| Content Creator | Tenant | Membuat draf konten, memanfaatkan AI Content Studio, dan mengunggah media ke pustaka aset. |
| `ROLE_PUBLISHER` | Publisher | Tenant | Menjadwalkan dan mengeksekusi penerbitan untuk konten yang telah berstatus *Approved*. |
| `ROLE_ANALYST` | Analyst | Tenant | Mengakses dashboard metrik performa dan mengekspor laporan analitik (PDF/Excel); akses read-only pada konten. |
| `ROLE_VIEWER` | Viewer | Tenant | Akses baca saja (*read-only*) terhadap draf konten, kalender, dan pustaka media tanpa hak manipulasi data. |

---

## 4. KEBUTUHAN FUNGSIONAL (FUNCTIONAL REQUIREMENTS)

### 4.1 Modul 1 — Landing Page & Dynamic CMS
- **FR-CMS-001:** Sistem menyediakan halaman publik: Beranda, Showcase Fitur, Integrasi Platform, Paket Harga (*Pricing Plans*), FAQ, Blog/Artikel, dan Formulir Kontak.
- **FR-CMS-002:** Super Admin dapat mengedit teks banner, headline, testimoni, tautan navigasi, dan item FAQ secara dinamis dari dashboard admin tanpa deployment ulang.
- **FR-CMS-003:** Sistem mengelola metadata SEO dinamis (Title, Meta Description, Open Graph tags, canonical URL, dan auto-generated XML Sitemap).

### 4.2 Modul 2 — Autentikasi & Manajemen Sesi Keamanan
- **FR-AUTH-001:** Registrasi pengguna baru dengan nama, email, kata sandi terenkripsi (bcrypt), dan verifikasi email via tautan bertanda tangan kriptografis.
- **FR-AUTH-002:** Login stateless dengan respons Bearer Token (Laravel Sanctum) dan mekanisme penyertaan header `X-Company-ID` untuk memuat sesi workspace aktif.
- **FR-AUTH-003:** Pengguna dapat berpindah workspace (*Workspace Switching*) tanpa perlu login ulang jika tergabung dalam lebih dari satu perusahaan.
- **FR-AUTH-004:** Sistem mencatat riwayat login pengguna (*IP address, User Agent, device type, timestamp, login status*).
- **FR-AUTH-005:** Pengguna dapat melihat daftar sesi/perangkat aktif dan melakukan pencabutan sesi (*revoke token/session*) secara individual atau menyeluruh.
- **FR-AUTH-006:** Alur lupa kata sandi (*Forgot & Reset Password*) dengan token kedaluwarsa 60 menit.

### 4.3 Modul 3 — Perusahaan & Multi-Tenant Workspace Engine
- **FR-TEN-001:** Setiap entitas perusahaan memiliki ID unik berbasis UUID v4/ULID (`company_id`).
- **FR-TEN-002:** Sistem menegakkan isolasi data multi-tenant di tingkat ORM melalui trait `BelongsToCompany` dan global scope `CompanyScope`.
- **FR-TEN-003:** Setiap perusahaan memiliki konfigurasi profil: nama perusahaan, logo, zona waktu default (misal: `Asia/Jakarta`), dan bahasa default.
- **FR-TEN-004:** Sistem melacak kuota penggunaan secara real-time: jumlah akun media sosial terhubung, sisa kredit token AI, kapasitas penyimpanan (bytes), dan jumlah anggota aktif.
- **FR-TEN-005:** Sistem mencatat *Audit Trail Log* untuk setiap perubahan sensitif di tingkat perusahaan.

### 4.4 Modul 4 — Pengguna, Peran & Granular RBAC
- **FR-RBAC-001:** Sistem mengimplementasikan relasi `User`, `Company`, `Role`, dan `Permission` secara granular.
- **FR-RBAC-002:** Seorang pengguna dapat memiliki peran berbeda di perusahaan yang berbeda (misal: *Owner* di Company A, *Analyst* di Company B).
- **FR-RBAC-003:** Fitur Undangan Tim (*Team Invitation*) via email dengan tautan unik bertoken kedaluwarsa (7 hari) dan penetapan peran awal.
- **FR-RBAC-004:** Otorisasi backend dievaluasi secara ketat di tingkat middleware dan form request sebelum controller dijalankan.

### 4.5 Modul 5 — Manajemen Brand
- **FR-BRD-001:** Satu perusahaan dapat membuat lebih dari satu brand sesuai batasan kuota paket langganan.
- **FR-BRD-002:** Setiap brand memiliki atribut identitas: nama brand, logo, kode warna heksadesimal (*brand colors*), *brand guidelines* (pedoman penulisan), dan *brand voice/tone* (misal: formal, santai, edukatif, provokatif).
- **FR-BRD-003:** Konfigurasi tagar default (*default hashtags*) dan template konten per brand.
- **FR-BRD-004:** Pemetaan akun media sosial terhubung secara eksklusif ke brand tertentu.

### 4.6 Modul 6 — Media Asset Management & Transcoding Pipeline
- **FR-MED-001:** Pengunggahan aset gambar (JPG, PNG, WebP) dan video (MP4, MOV) dengan validasi ukuran file dan MIME type asli berdasarkan *magic bytes*.
- **FR-MED-002:** Pustaka media terstruktur dengan folder hierarkis, tag, kategori, dan fitur pencarian.
- **FR-MED-003:** Deteksi duplikasi file menggunakan algoritma hash kriptografis SHA-256 sebelum penyimpanan fisik ke S3/MinIO.
- **FR-MED-004:** Pipeline pemrosesan asinkron: optimasi resolusi gambar, kompresi video menggunakan FFmpeg, pemotongan video (*trimming*), dan ekstraksi frame thumbnail otomatis pada detik ke-1.
- **FR-MED-005:** Validasi kesesuaian spesifikasi media terhadap aturan platform target:
  - Instagram Reels/TikTok: Rasio aspek 9:16, resolusi maksimal 1080x1920, durasi maksimal sesuai platform.
  - YouTube: Rasio 16:9 untuk standard video, 9:16 untuk Shorts.
  - LinkedIn/Facebook: Format gambar multi-rasio dan video hingga batasan ukuran tertentu.
- **FR-MED-006:** Penyimpanan terisolasi antara file master asli (*original*) dan file terkompresi hasil optimasi (*processed*).

### 4.7 Modul 7 — Manajemen Konten & Alur Kerja Persetujuan (Workflow)
- **FR-CNT-001:** Content Composer mendukung postingan teks tunggal, gambar tunggal, carousel (multi-gambar/video), dan video tunggal.
- **FR-CNT-002:** Fitur *Platform-Specific Content Variants* yang memungkinkan penyesuaian caption, hashtag, dan rasio media yang berbeda untuk setiap platform dalam satu kampanye pos yang sama.
- **FR-CNT-003:** Pratinjau interaktif (*Live Preview*) yang mensimulasikan tampilan antarmuka asli Instagram Feed, Facebook Post, LinkedIn Feed, TikTok, YouTube Shorts, dan Telegram Channel.
- **FR-CNT-004:** Siklus status konten mengikuti alur pasti:  
  `Draft` → `Pending Approval` → `Revision Required` → `Approved` → `Scheduled` → `Publishing` → `Published` / `Failed` / `Cancelled`.
- **FR-CNT-005:** Alur persetujuan fleksibel: *single-level approval* (oleh Manager) atau *multi-level approval* (berurutan dari Editor → Manager → Client/Owner).
- **FR-CNT-006:** Fitur catatan revisi dan riwayat log perubahan status konten secara kronologis.

### 4.8 Modul 8 — Kalender Konten (Content Calendar)
- **FR-CAL-001:** Tampilan kalender interaktif dalam format bulanan (*Monthly*), mingguan (*Weekly*), dan harian (*Daily*).
- **FR-CAL-002:** Penjadwalan ulang interaktif melalui mekanisme tarik-dan-lepas (*drag-and-drop*) untuk postingan berstatus `Draft`, `Approved`, atau `Scheduled`.
- **FR-CAL-003:** Filter konten berdasarkan Brand, Akun Sosial, Platform Target, dan Status Konten.
- **FR-CAL-004:** Rekomendasi Waktu Posting Terbaik (*Best-Time to Post*) berdasarkan riwayat *engagement* historis.

### 4.9 Modul 9 — Manajemen Integrasi & OAuth Media Sosial
- **FR-SOC-001:** Integrasi OAuth 2.0 resmi untuk Meta (Instagram Business & Facebook Pages), YouTube (Google OAuth), TikTok, dan LinkedIn.
- **FR-SOC-002:** Integrasi Telegram Bot melalui token bot resmi yang divalidasi ke API `getMe`.
- **FR-SOC-003:** Super Admin mengelola Master OAuth App Credentials (`client_id`, `client_secret`, `scopes`, `callback_url`) yang disimpan dengan enkripsi `AES-256-CBC`. Rahasia global ini tidak pernah diekspos ke tenant.
- **FR-SOC-004:** Penyimpanan token akun tenant (`access_token`, `refresh_token`, `token_secret`) dienkripsi secara simetris di database.
- **FR-SOC-005:** Sistem otomatis memperbarui (*auto-refresh*) access token yang mendekati masa kedaluwarsa melalui scheduled background worker.
- **FR-SOC-006:** Indikator status kesehatan koneksi akun (*Connected, Expired, Revoked, Rate-Limited*) dan tombol tes koneksi langsung.

### 4.10 Modul 10 — Social Media Publishing Engine
- **FR-PUB-001:** Mendukung mode penerbitan: *Publish Now* (seketika), *Scheduled Publishing* (berdasarkan waktu tertentu), dan *Bulk Publishing*.
- **FR-PUB-002:** Validasi ketat *pre-publishing*: kelayakan format media, panjang karakter teks, kepatuhan rasio aspek, dan status validitas token.
- **FR-PUB-003:** Antrean independen per platform: `queue:publish-instagram`, `queue:publish-facebook`, `queue:publish-youtube`, `queue:publish-tiktok`, `queue:publish-linkedin`, `queue:publish-telegram`.
- **FR-PUB-004:** Isolasi kegagalan mutlak: kegagalan publikasi pada satu platform tidak membatalkan atau menggagalkan publikasi pada platform lainnya dalam kampanye yang sama.
- **FR-PUB-005:** Pencegahan publikasi ganda menggunakan *Idempotency Key* (berbasis kombinasi hash `post_id + platform_id + timestamp_window`) dengan lock Redis atomik.
- **FR-PUB-006:** Penanganan *Rate Limit* (HTTP 429) dengan penundaan otomatis (*exponential backoff with jitter*).
- **FR-PUB-007:** Pencatatan log lengkap: raw API request payload, raw API response, platform post ID, tautan eksternal postingan, dan pesan error jika gagal.
- **FR-PUB-008:** Fitur tombol *Manual Retry* untuk pekerjaan publikasi yang gagal.

### 4.11 Modul 11 — AI Content Studio
- **FR-AI-001:** Abstraksi arsitektur multi-provider melalui antarmuka `AIProviderInterface` yang mengimplementasikan adapter Google Gemini API dan OpenAI API.
- **FR-AI-002:** Generator teks cerdas:
  1. AI Caption Generator dengan variasi gaya penulisan, target emosi, dan call-to-action (CTA).
  2. AI Hashtag Generator relevan berdasarkan topik dan analisis tren.
  3. AI Content Idea & Weekly Planner.
  4. AI Video Script Generator (pembuka hook, isi konten, dan penutup).
  5. Content Repurposing (mengubah artikel panjang atau transkrip video menjadi postingan ringkas untuk berbagai media sosial).
  6. Content Translation, Rewriting, dan Tone Adjustment.
- **FR-AI-003:** Kontekstualisasi Brand Cerdas: Sistem secara otomatis menginjeksi identitas brand, pedoman penulisan, persona audiens, dan *brand voice* ke dalam system prompt AI.
- **FR-AI-004:** Generator gambar dan thumbnail media sosial melalui provider AI image yang dikonfigurasi.
- **FR-AI-005:** Pengurangan kredit AI secara atomik pada database dan pencatatan log konsumsi token (*input tokens, output tokens, cost*).

### 4.12 Modul 12 — Dashboard, Analitik & Pelaporan
- **FR-ANL-001:** Dashboard ringkasan eksekutif: jumlah akun aktif, total postingan bulan ini, postingan terjadwal, persentase keberhasilan publikasi, sisa kredit AI, dan kapasitas penyimpanan.
- **FR-ANL-002:** Pengambilan metrik resmi platform media sosial: *Impressions, Reach, Engagement (Likes, Comments, Shares, Saves), Video Views, Click-Through Rate (CTR)*.
- **FR-ANL-003:** Visualisasi grafik tren performa berbasis rentang tanggal kustom (7 hari, 30 hari, 90 hari, tahun berjalan).
- **FR-ANL-004:** Ekspor laporan analitik terformat rapi ke dokumen **PDF** (layout grafis) dan lembar kerja **Excel (.xlsx)**.

### 4.13 Modul 13 — Layanan Notifikasi (Notification Service)
- **FR-NOT-001:** Notifikasi multi-kanal: *In-App Notification* (polling/real-time), *Email Transactional*, dan *Telegram Bot Notification*.
- **FR-NOT-002:** Pemicu notifikasi otomatis:
  - Publikasi berhasil atau gagal disertai alasan rincian error.
  - Token akun media sosial hampir kedaluwarsa atau terputus.
  - Permintaan persetujuan konten baru dan pengumuman hasil persetujuan.
  - Peringatan kuota pemakaian mencapai 80% dan 100%.
  - Notifikasi tagihan langganan dan bukti pembayaran berhasil.
- **FR-NOT-003:** Pengaturan preferensi notifikasi mandiri oleh setiap pengguna.

### 4.14 Modul 14 — Langganan, Kuota & Penagihan (Billing)
- **FR-BIL-001:** Tingkatan paket langganan dinamis: `Free`, `Starter`, `Pro`, `Business`, dan `Enterprise`.
- **FR-BIL-002:** Siklus penagihan bulanan (*Monthly*) dan tahunan (*Yearly*) dengan perhitungan diskon prorata.
- **FR-BIL-003:** Integrasi Payment Gateway (Midtrans/Xendit/Stripe) dengan pemrosesan webhook asynchronous dan verifikasi signature kriptografis.
- **FR-BIL-004:** Pembuatan faktur digital (*Invoice PDF*) otomatis untuk setiap transaksi pembayaran yang berhasil.
- **FR-BIL-005:** *Feature Gating Middleware*: pembatasan akses fitur dan kuota (jumlah brand, kuota akun media sosial, kapasitas upload, kuota publikasi bulanan, dan kredit AI) yang diatur dinamis dari konfigurasi paket di Super Admin.

### 4.15 Modul 15 — Helpdesk & Pusat Bantuan
- **FR-HLP-001:** Basis pengetahuan (*Knowledge Base*) publik & internal dengan dokumentasi fitur, panduan integrasi API media sosial, dan FAQ.
- **FR-HLP-002:** Sistem Tiket Bantuan (*Support Ticket*) terintegrasi dengan penomoran unik, prioritas (`Low`, `Medium`, `High`, `Urgent`), dan status tiket (`Open`, `In Progress`, `Waiting for Customer`, `Resolved`, `Closed`).
- **FR-HLP-003:** Lampiran file bukti tangkapan layar atau log error pada tiket bantuan.

### 4.16 Modul 16 — Super Admin Control Plane
- **FR-ADM-001:** Dashboard KPI Global: Total Tenant Aktif, Monthly Recurring Revenue (MRR), Total Postingan Terpublikasi, dan Konsumsi Total Token AI.
- **FR-ADM-002:** Manajemen Tenant Perusahaan: Pengaktifan, penangguhan (*suspend*), dan penyesuaian kuota kustom.
- **FR-ADM-003:** Pengelolaan Master Kredensial OAuth Media Sosial global dan Konfigurasi AI Model & Default System Prompts.
- **FR-ADM-004:** Manajemen *Feature Flags* global maupun per tenant (aktif/nonaktifkan fitur tanpa release kode baru).
- **FR-ADM-005:** Pemantauan antrean sistem (Laravel Horizon metrics), Log Error API, Audit Trail Keamanan, dan pengaktifan *Maintenance Mode*.
- **FR-ADM-006:** CMS Admin untuk mengontrol konten landing page publik secara dinamis.

---

## 5. KEBUTUHAN NON-FUNGSIONAL (NON-FUNCTIONAL REQUIREMENTS)

### 5.1 NFR-SEC: Keamanan (Security & Compliance)
- **NFR-SEC-001:** Seluruh kredensial sensitif (`access_token`, `refresh_token`, `client_secret`, API Keys) wajib dienkripsi saat istirahat (*at rest*) menggunakan algoritma simetris `AES-256-CBC` melalui Laravel Crypt.
- **NFR-SEC-002:** Token autentikasi menggunakan Laravel Sanctum Bearer Token dengan hashing SHA-256 pada database.
- **NFR-SEC-003:** Perlindungan komprehensif terhadap kerentanan OWASP Top 10: SQL Injection (Eloquent ORM & parameterized queries), XSS (output escaping di React), CSRF (Sanctum/CORS header validation), dan Mass Assignment (strict FormRequest validation).
- **NFR-SEC-004:** Isolasi data tenant mutlak (*Zero Data Leakage*): Setiap query tenant secara otomatis difilter oleh `CompanyScope`. Percobaan akses lintas ID perusahaan menghasilkan HTTP 403 / 404 tanpa mengekspos eksistensi data.
- **NFR-SEC-005:** Pembatasan laju (*Rate Limiting*) bertingkat:
  - Auth Endpoints: Maksimal 5 percobaan gagal per menit per IP (mencegah *brute-force*).
  - AI Generation: Maksimal 20 request per menit per tenant.
  - Public REST API: 120 request per menit per token.

### 5.2 NFR-PERF: Performa & Efisiensi
- **NFR-PERF-001:** Waktu respons REST API (P95) di bawah 250 milidetik untuk operasi pembacaan data standar (*read operations*).
- **NFR-PERF-002:** Operasi pemrosesan berat (transcoding video, publish media sosial, inferensi AI, pembuatan laporan PDF/Excel) wajib diproses secara asinkron melalui antrean Redis Queue.
- **NFR-PERF-003:** Pemanfaatan caching Redis untuk query yang sering diakses (profil perusahaan, hak akses RBAC, feature flags) dengan *cache invalidation* berbasis model event.

### 5.3 NFR-REL: Keandalan & Ketahanan (Reliability & Fault Tolerance)
- **NFR-REL-001:** Target ketersediaan layanan (*uptime*) 99.9%.
- **NFR-REL-002:** Pekerjaan publikasi yang gagal akibat gangguan jaringan atau rate limit platform wajib dieksekusi ulang secara otomatis melalui pola *Exponential Backoff with Jitter* (maksimal 3 kali percobaan sebelum ditandai status `Failed`).
- **NFR-REL-003:** Penanganan idempotensi mutlak pada publikasi untuk menjamin tidak ada konten yang terbit dua kali (*zero double-posting*).

### 5.4 NFR-SCL: Skalabilitas (Scalability)
- **NFR-SCL-001:** Arsitektur backend bersifat stateless, memungkinkan horizontal scaling pada container PHP-FPM di balik Nginx load balancer.
- **NFR-SCL-002:** Antrean antarmuka terdistribusi ke worker independen per platform media sosial sehingga kemacetan di satu platform (misal: antrean video YouTube) tidak memengaruhi platform teks/gambar (misal: Telegram atau LinkedIn).

### 5.5 NFR-MAINT: Keterpeliharaan & Kualitas Kode (Maintainability)
- **NFR-MAINT-001:** Arsitektur Modular Monolith dengan pemisahan domain yang bersih di `app/Modules/`.
- **NFR-MAINT-002:** Penegakan kontrak antarmuka (*Interface Segregation*) pada setiap integrasi eksternal (`SocialPublisherInterface`, `AIProviderInterface`, `PaymentGatewayInterface`).
- **NFR-MAINT-003:** Cakupan automated testing (*Pest/PHPUnit*) minimal 80% pada alur kritis: Tenant Isolation, RBAC Authorization, Publishing Lifecycle, dan AI Credit Metering.

---

## 6. ASUMSI, KETERGANTUNGAN & BATASAN TEKNIS

1. **Kepatuhan API Resmi:** Sistem bergantung penuh pada ketersediaan dan kebijakan API resmi masing-masing platform (Meta, Google, TikTok, LinkedIn, Telegram). Perubahan skema atau kebijakan API pihak ketiga ditangani melalui pembaruan pada layer Adapter tanpa merusak logika domain internal.
2. **Lingkungan OAuth:** Pengujian OAuth di lingkungan pengembangan lokal memerlukan tunnel HTTPS publik yang stabil (misal: Ngrok atau Cloudflare Tunnel) dengan domain yang terdaftar di Developer Console masing-masing platform.
3. **Penyimpanan Objek:** Sistem mengasumsikan ketersediaan driver S3 yang kompatibel (MinIO untuk development lokal dan AWS S3/Cloudflare R2 untuk staging/production).
4. **Dependensi Binary Sistem:** Container worker backend memerlukan binary sistem **FFmpeg** yang terinstal untuk pemrosesan transcoding video.
