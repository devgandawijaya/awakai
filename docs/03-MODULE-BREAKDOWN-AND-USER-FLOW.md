# MODULE BREAKDOWN & USER FLOWS
## Proyek: AwakAi — AI-Powered Multi-Tenant Social Media Management SaaS
**Versi Dokumen:** 1.0.0  
**Status:** Phase 0A Blueprint  
**Tanggal:** 2026-11-19  

---

## 1. RINCIAN MODUL SISTEM (DEEP MODULE BREAKDOWN)

AwakAi memiliki 16 modul bisnis yang terintegrasi secara modular. Di bawah ini adalah rincian teknis setiap modul yang mencakup komponen frontend, backend, model data, serta aturan bisnis kuncinya.

---

### MODUL 1 — LANDING PAGE & CMS
- **Tujuan:** Menyediakan etalase pemasaran publik, presentasi produk, dan artikel edukatif/blog yang dapat dikelola secara dinamis oleh Super Admin.
- **Komponen Frontend:**
  - `PublicLayout`, `HeroSection`, `FeatureGrid`, `IntegrationShowcase`, `PricingTable`, `TestimonialSlider`, `FaqAccordion`, `BlogIndexView`, `BlogDetailView`, `ContactView`.
- **Komponen Backend:**
  - `CmsPublicController`, `AdminCmsController`, `CmsPageService`, `BlogService`.
- **Model Terkait:**
  - `CmsPage`, `CmsSection`, `BlogPost`, `CmsSetting`.
- **Aturan Bisnis:**
  - Seluruh konten statis di beranda disimpan dalam skema JSON terstruktur sehingga Super Admin dapat mengubah teks headline, tautan CTA, dan featured pricing tanpa deployment.
  - Setiap artikel blog memiliki slug unik, tag, estimasi waktu baca, serta meta tag SEO otomatis.

---

### MODUL 2 — AUTHENTICATION & SECURITY SESSION
- **Tujuan:** Mengelola gerbang masuk pengguna, penerbitan token stateless Sanctum, keamanan perangkat aktif, dan pergantian konteks workspace.
- **Komponen Frontend:**
  - `AuthLayout`, `LoginView`, `RegisterView`, `VerifyEmailView`, `ForgotPasswordView`, `ResetPasswordView`, `ActiveSessionsModal`, `WorkspaceSwitcherDropdown`.
- **Komponen Backend:**
  - `AuthController`, `SessionController`, `AuthService`, `TokenService`, `LoginHistoryService`.
- **Model Terkait:**
  - `User`, `UserSession`, `LoginHistory`, `PersonalAccessToken`.
- **Aturan Bisnis:**
  - Password di-hash menggunakan algoritma `bcrypt` dengan cost factor 12.
  - Login berhasil mencatat IP, user-agent, dan geolocation perkiraan ke tabel `login_histories`.
  - Endpoint `POST /auth/switch-workspace` memvalidasi keanggotaan pengguna di `company_users` dan mengembalikan token konteks baru beserta profil perusahaan aktif.

---

### MODUL 3 — COMPANY & MULTI-TENANT WORKSPACE
- **Tujuan:** Mengelola entitas perusahaan (*tenant*), konfigurasi umum, pelacakan kuota real-time, dan audit aktivitas.
- **Komponen Frontend:**
  - `CompanyProfileView`, `WorkspaceSettingsView`, `UsageQuotaMeter`, `AuditLogTable`.
- **Komponen Backend:**
  - `CompanyController`, `CompanyQuotaController`, `CompanyService`, `AuditLogService`.
- **Model Terkait:**
  - `Company`, `CompanyUser`, `UsageQuota`, `AuditLog`.
- **Aturan Bisnis:**
  - Setiap perusahaan memiliki `company_id` (UUID) yang diwajibkan pada header request `X-Company-ID`.
  - Pelacakan kuota mencakup: slot akun sosial, kredit token AI, batas upload media (GB), dan jumlah user.
  - Audit log mencatat setiap perubahan konfigurasi perusahaan dengan snapshot data *before* dan *after*.

---

### MODUL 4 — USER, ROLE & GRANULAR RBAC
- **Tujuan:** Mengatur hak akses pengguna berdasarkan peran di dalam perusahaan dengan kontrol izin granular.
- **Komponen Frontend:**
  - `TeamMemberList`, `InviteMemberModal`, `RolePermissionMatrixView`, `UserRoleBadge`.
- **Komponen Backend:**
  - `TeamController`, `RolePermissionController`, `TeamInvitationService`, `RbacService`.
- **Model Terkait:**
  - `User`, `Role`, `Permission`, `RolePermission`, `UserRole`, `TeamInvitation`.
- **Aturan Bisnis:**
  - Tersedia 9 peran bawaan: Super Admin, Company Owner, Company Admin, Manager, Editor, Content Creator, Publisher, Analyst, Viewer.
  - Undangan anggota dikirim via email dengan token bertanda tangan digital berdurasi aktif 7 hari.
  - Evaluasi izin (*authorization check*) dilakukan di FormRequest dan Policy Laravel sebelum controller diakses.

---

### MODUL 5 — BRAND MANAGEMENT
- **Tujuan:** Mengelola multi-identitas brand di bawah satu perusahaan untuk memandu konten dan parameter AI.
- **Komponen Frontend:**
  - `BrandListView`, `BrandFormModal`, `BrandVoiceEditor`, `BrandGuidelinesCard`, `BrandColorPicker`.
- **Komponen Backend:**
  - `BrandController`, `BrandService`, `BrandAssetService`.
- **Model Terkait:**
  - `Brand`, `BrandAsset`, `BrandGuideline`.
- **Aturan Bisnis:**
  - Jumlah brand yang dapat dibuat dibatasi oleh kuota paket langganan aktif perusahaan.
  - Brand voice (tone, gaya penulisan, target audiens, kata terlarang) menjadi input otomatis bagi prompt AI Content Studio.
  - Akun media sosial dipetakan secara eksklusif ke satu brand untuk menjaga segmentasi audiens.

---

### MODUL 6 — MEDIA ASSET MANAGEMENT & PIPELINE
- **Tujuan:** Menyimpan, mengorganisir, memvalidasi, dan mengoptimalkan aset media (gambar dan video) sesuai spesifikasi platform.
- **Komponen Frontend:**
  - `MediaLibraryGrid`, `MediaFolderTree`, `MediaUploaderDropzone`, `MediaPreviewModal`, `PlatformSpecCheckBadge`.
- **Komponen Backend:**
  - `MediaController`, `MediaUploadService`, `MediaProcessingService`, `ProcessVideoJob` (FFmpeg Worker).
- **Model Terkait:**
  - `MediaFolder`, `MediaAsset`.
- **Aturan Bisnis:**
  - File diunggah ke storage MinIO/S3 dengan nama terenkripsi UUID.
  - Hash SHA-256 diperiksa untuk mencegah upload ganda (*deduplication*).
  - FFmpeg secara otomatis melakukan transcoding video ke H.264 MP4 dan mengekstrak thumbnail pada frame ke-1.
  - Validasi ketat memeriksa apakah rasio dan durasi video memenuhi standar platform tujuan sebelum dapat dilampirkan ke postingan.

---

### MODUL 7 — CONTENT MANAGEMENT & WORKFLOW APPROVAL
- **Tujuan:** Menulis postingan, menyesuaikan varian per platform, melihat preview live, dan menjalankan alur persetujuan.
- **Komponen Frontend:**
  - `ContentComposerView`, `PlatformVariantTabs`, `LiveSocialPreviewCard`, `ApprovalTimelineView`, `RevisionCommentModal`.
- **Komponen Backend:**
  - `ContentPostController`, `ContentVariantController`, `ContentApprovalController`, `ContentWorkflowService`.
- **Model Terkait:**
  - `ContentPost`, `ContentVariant`, `ContentPostMedia`, `ContentApproval`, `ApprovalWorkflow`, `ApprovalStep`, `ApprovalHistory`.
- **Aturan Bisnis:**
  - Postingan induk (`content_posts`) dapat memiliki banyak varian (`content_variants`) untuk Instagram, LinkedIn, TikTok, dll.
  - Siklus status: `Draft` → `Pending Approval` → `Revision Required` → `Approved` → `Scheduled` → `Publishing` → `Published` / `Failed` / `Cancelled`.
  - Konten yang belum `Approved` dilarang masuk ke tahap penjadwalan eksekusi publikasi.

---

### MODUL 8 — CONTENT CALENDAR
- **Tujuan:** Memberikan visualisasi jadwal konten serta kemudahan reschedule melalui drag-and-drop.
- **Komponen Frontend:**
  - `CalendarView` (Month/Week/Day), `CalendarFilterBar`, `PostScheduleCard`, `BestTimeToPostIndicator`.
- **Komponen Backend:**
  - `CalendarController`, `CalendarService`, `BestTimeAnalyticsService`.
- **Model Terkait:**
  - `ContentPost`, `PublishingJob`.
- **Aturan Bisnis:**
  - Drag-and-drop memicu update waktu publikasi pada postingan berstatus `Draft`, `Approved`, atau `Scheduled`.
  - Jika konten berstatus `Scheduled` digeser, background job lama dibatalkan dan dijadwalkan ulang di Redis.

---

### MODUL 9 — SOCIAL MEDIA INTEGRATION MANAGEMENT
- **Tujuan:** Menghubungkan akun media sosial melalui OAuth 2.0 resmi dan memantau status kesehatan token.
- **Komponen Frontend:**
  - `IntegrationListView`, `SocialAccountCard`, `OAuthRedirectHandler`, `ConnectionHealthBadge`, `DisconnectDialog`.
- **Komponen Backend:**
  - `SocialOAuthController`, `SocialAccountController`, `OAuthManagerService`, 6 Platform Adapters (`InstagramAdapter`, `FacebookAdapter`, `YouTubeAdapter`, `TikTokAdapter`, `LinkedInAdapter`, `TelegramAdapter`).
- **Model Terkait:**
  - `SocialPlatform`, `SocialAccount`, `SocialToken`, `IntegrationCredential`, `IntegrationLog`.
- **Aturan Bisnis:**
  - Kredensial client secret dienkripsi menggunakan `AES-256-CBC`.
  - Cron job otomatis merefresh token OAuth yang akan habis dalam waktu kurang dari 72 jam.
  - Kegagalan refresh token mengubah status akun menjadi `Expired` dan mengirim notifikasi darurat ke admin workspace.

---

### MODUL 10 — SOCIAL MEDIA PUBLISHER
- **Tujuan:** Menjalankan publikasi seketika atau terjadwal dengan antrean independen per platform dan isolasi kegagalan.
- **Komponen Frontend:**
  - `PublishingQueueTable`, `PublishingLogDrawer`, `RetryJobButton`, `PublishStatusBadge`.
- **Komponen Backend:**
  - `PublishingController`, `PublishingService`, `PublishPostJob`, 6 Dedicated Workers via Laravel Horizon.
- **Model Terkait:**
  - `PublishingJob`, `PublishingLog`, `PublishingResult`.
- **Aturan Bisnis:**
  - Menggunakan Redis atomic lock untuk pencegahan duplikasi posting (*idempotency key*).
  - Kegagalan di satu platform tidak memengaruhi platform lain dalam pos yang sama.
  - Retry otomatis dengan backoff eksponensial (maksimal 3 kali retry jika error jaringan atau HTTP 429).
  - Menyimpan raw request dan raw response JSON dari API media sosial untuk audit dan debugging.

---

### MODUL 11 — AI CONTENT STUDIO
- **Tujuan:** Membantu pembuatan konten teks (caption, hashtag, ide, naskah video) dan gambar berbasis AI terkontekstualisasi.
- **Komponen Frontend:**
  - `AICaptionGeneratorModal`, `AIHashtagPicker`, `AIIdeaBoard`, `AIScriptEditor`, `AICreditBadge`.
- **Komponen Backend:**
  - `AIStudioController`, `AIGenerationService`, `AIProviderInterface`, `GeminiAIAdapter`, `OpenAIAdapter`, `AICreditService`.
- **Model Terkait:**
  - `AiProvider`, `AiModel`, `AiPrompt`, `AiUsageLog`, `AiCredit`.
- **Aturan Bisnis:**
  - Setiap pemanggilan menyuntikkan brand guidelines dan tone of voice aktif.
  - Kredit AI dipotong secara atomik dengan row lock database. Jika kuota kredit habis, permintaan ditolak dengan kode HTTP 402.
  - Super Admin dapat mengubah provider aktif atau model default (Gemini 1.5/2.0 Flash/Pro atau GPT-4o) sewaktu-waktu.

---

### MODUL 12 — DASHBOARD, ANALYTICS & REPORTING
- **Tujuan:** Menyajikan metrik performa postingan dan menyediakan ekspor laporan resmi.
- **Komponen Frontend:**
  - `DashboardOverviewView`, `EngagementMetricCards`, `PlatformPerformanceChart`, `ExportReportModal`.
- **Komponen Backend:**
  - `AnalyticsController`, `MetricsSyncService`, `ReportExportService` (PDF/Excel generator).
- **Model Terkait:**
  - `SocialAccount`, `PublishingResult`, `ContentPost`.
- **Aturan Bisnis:**
  - Hanya menampilkan metrik resmi yang disediakan API platform (Reach, Impressions, Likes, Comments, Shares, Views).
  - Sinkronisasi metrik dijalankan berkala via cron job setiap 6 jam untuk postingan yang berusia kurang dari 30 hari.
  - Laporan dapat diunduh dalam format PDF grafis atau lembar kerja Excel (.xlsx).

---

### MODUL 13 — NOTIFICATION SERVICE
- **Tujuan:** Mengirimkan peringatan dan pembaruan penting melalui In-App, Email, dan Telegram Bot.
- **Komponen Frontend:**
  - `NotificationBellDropdown`, `NotificationListView`, `NotificationSettingsView`.
- **Komponen Backend:**
  - `NotificationController`, `NotificationDispatcherService`, Laravel Notifications (Database, Mail, Telegram Channels).
- **Model Terkait:**
  - `Notification`, `NotificationPreference`.
- **Aturan Bisnis:**
  - Pengguna dapat mengaktifkan/menonaktifkan channel tertentu untuk event tertentu.
  - Notifikasi penting (kuota 100%, token putus, approval ditolak) tidak dapat dinonaktifkan.

---

### MODUL 14 — SUBSCRIPTION & BILLING
- **Tujuan:** Mengelola paket langganan SaaS, penagihan, invoice, dan integrasi payment gateway.
- **Komponen Frontend:**
  - `PricingView`, `SubscriptionManagementView`, `InvoiceHistoryTable`, `PaymentCheckoutModal`.
- **Komponen Backend:**
  - `SubscriptionController`, `BillingWebhookController`, `SubscriptionService`, `PaymentGatewayInterface` (`MidtransAdapter` / `XenditAdapter` / `StripeAdapter`).
- **Model Terkait:**
  - `Plan`, `PlanFeature`, `Subscription`, `Invoice`, `Payment`.
- **Aturan Bisnis:**
  - Paket mendukung siklus bulanan dan tahunan.
  - Webhook gateway pembayaran diverifikasi menggunakan hashing signature kriptografis sebelum memperbarui status invoice dan langganan.
  - Batasan kuota (jumlah brand, akun, user, kredit AI) langsung disinkronkan ke tabel `usage_quotas` saat paket aktif.

---

### MODUL 15 — HELPDESK & KNOWLEDGE BASE
- **Tujuan:** Memberikan sarana bantuan mandiri melalui artikel panduan dan sistem tiket support untuk kendala teknis.
- **Komponen Frontend:**
  - `KnowledgeBaseView`, `ArticleDetailView`, `SupportTicketListView`, `CreateTicketModal`, `TicketChatThread`.
- **Komponen Backend:**
  - `HelpdeskPublicController`, `SupportTicketController`, `TicketService`.
- **Model Terkait:**
  - `KnowledgeArticle`, `SupportTicket`, `SupportReply`.
- **Aturan Bisnis:**
  - Tiket memiliki status: `Open`, `In Progress`, `Waiting for Customer`, `Resolved`, `Closed`.
  - Pengguna menerima notifikasi email saat tim support membalas tiket.

---

### MODUL 16 — SUPER ADMIN CONTROL PLANE
- **Tujuan:** Pusat komando operasional seluruh instalasi SaaS AwakAi.
- **Komponen Frontend:**
  - `AdminDashboardView`, `AdminCompanyListView`, `AdminPlanEditor`, `AdminOAuthCredentialsView`, `AdminSystemLogsView`, `AdminHorizonFrame`.
- **Komponen Backend:**
  - `AdminCompanyController`, `AdminPlanController`, `AdminIntegrationController`, `AdminMonitoringController`, `AdminSystemSettingController`.
- **Model Terkait:**
  - Seluruh model dengan *bypass* `CompanyScope`, `SystemSetting`, `FeatureFlag`.
- **Aturan Bisnis:**
  - Hanya dapat diakses oleh user dengan peran `ROLE_SUPER_ADMIN`.
  - Mengelola master OAuth app credentials, default AI providers, global feature flags, dan pemeliharaan sistem (*maintenance mode*).

---

## 2. DIAGRAM ALUR PENGGUNA (USER FLOWS)

---

### ALUR 1: REGISTRASI TENANT, ONBOARDING & WORKSPACE SWITCHING
```mermaid
flowchart TD
    Start([User Datang ke Landing Page]) --> ClickReg[Klik 'Mulai Uji Coba Gratis']
    ClickReg --> FillForm[Isi Form: Nama, Email, Password, Nama Perusahaan]
    FillForm --> SubmitReg[Submit Registrasi]
    
    SubmitReg --> CreateDB[Backend: Buat User, Company, Assign ROLE_COMPANY_OWNER]
    CreateDB --> AssignFreePlan[Assign Paket Free Trial & Inisialisasi Kuota Default]
    AssignFreePlan --> SendVerify[Kirim Email Verifikasi]
    SendVerify --> RedirectOnboard[Redirect ke Setup Wizard]
    
    RedirectOnboard --> StepBrand[Step 1: Buat Brand Pertama & Tentukan Brand Voice]
    StepBrand --> StepSocial[Step 2: Hubungkan Akun Media Sosial Pertama]
    StepSocial --> FinishOnboard[Onboarding Selesai -> Masuk Dashboard Utama]

    subgraph SwitchWorkspace["Alur Pergantian Workspace (Workspace Switching)"]
        UserInApp[User di Dashboard] --> ClickSwitcher[Klik Dropdown Workspace]
        ClickSwitcher --> SelectCo[Pilih Perusahaan B]
        SelectCo --> ReqSwitch[POST /api/v1/auth/switch-workspace]
        ReqSwitch --> VerifyMember{Apakah User Terdaftar di Company B?}
        VerifyMember -->|Tidak| DenySwitch[Tolak 403 Forbidden]
        VerifyMember -->|Ya| IssueContext[Terbitkan Token Konteks Baru & Bind Company B]
        IssueContext --> ReloadState[Zustand & TanStack Query Reset Data ke Company B]
    end
```

---

### ALUR 2: KONEKSI OAUTH MEDIA SOSIAL & MANAJEMEN TOKEN
```mermaid
flowchart TD
    AdminUser[User Admin/Owner] --> NavIntegrations[Menu: Integrasi Media Sosial]
    NavIntegrations --> PickPlatform[Pilih Platform: Instagram / YouTube / dll.]
    PickPlatform --> ClickConnect[Klik 'Hubungkan Akun']
    
    ClickConnect --> GenAuthURL[Backend: Generate OAuth URL dengan Scopes Resmi & State Token Terenkripsi]
    GenAuthURL --> RedirectExt[Redirect Browser ke Halaman Login Platform Pihak Ketiga]
    
    RedirectExt --> ConsentScreen[User Memberikan Izin Akses Akun]
    ConsentScreen --> PlatformRedirect[Platform Redirect ke Callback URL AwakAi dengan Code & State]
    
    PlatformRedirect --> VerifyState{Validasi State Token?}
    VerifyState -->|Invalid| ShowError[Tampilkan Error CSRF / Timeout]
    VerifyState -->|Valid| ExchangeCode[Backend: Tukar Code dengan Access & Refresh Token]
    
    ExchangeCode --> FetchProfile[Ambil Data Akun: Akun ID, Nama, Avatar, Kuota API]
    FetchProfile --> EncryptTokens[Enkripsi Token menggunakan AES-256-CBC]
    EncryptTokens --> SaveDB[Simpan ke social_accounts & social_tokens]
    SaveDB --> SuccessNotif[Akun Terhubung & Muncul Status Connected di Dashboard]
```

---

### ALUR 3: PENGUNGGAHAN MEDIA, TRANSCODING FFmpeg & VALIDASI SPESIFIKASI
```mermaid
flowchart TD
    Creator[Content Creator] --> OpenUploader[Buka Media Library -> Klik Upload]
    OpenUploader --> DropFile[Drop File Gambar/Video]
    DropFile --> ClientCheck[Frontend: Cek Ukuran File Awal]
    
    ClientCheck --> PostUpload[POST /api/v1/media/upload Multipart]
    PostUpload --> ServerValidate[Backend: Cek Magic Bytes MIME Type & Storage Quota]
    ServerValidate -->|Melebihi Kuota| RejectQuota[Tolak: Storage Quota Exceeded 422]
    
    ServerValidate --> ComputeHash[Hitung SHA-256 File Hash]
    ComputeHash --> CheckDupl{Hash Sudah Ada di Tenant?}
    CheckDupl -->|Ya| ReturnExisting[Gunakan Aset yang Sudah Ada - Hemat Ruang]
    
    CheckDupl -->|Tidak| SaveMinIO[Simpan Original File ke MinIO/S3 Bucket: originals/]
    SaveMinIO --> CreateRecord[Buat Record media_assets status: processing]
    CreateRecord --> DispatchTranscode[Dispatch ProcessMediaJob ke Redis Queue]
    
    subgraph BackgroundWorker["FFmpeg Background Worker"]
        DispatchTranscode --> WorkerPulls[Worker Mengambil Job]
        WorkerPulls --> IsVideo{Tipe File Video?}
        IsVideo -->|Ya| RunFFmpeg[Transcode ke H.264 MP4 + Ekstrak Thumbnail Detik 1]
        IsVideo -->|Bukan Video| OptimizeImg[Kompres Gambar WebP/JPG 2048px]
        RunFFmpeg --> UploadProcessed[Upload Processed File & Thumbnail ke S3]
        OptimizeImg --> UploadProcessed
        UploadProcessed --> UpdateAsset[Update media_assets status: ready, simpan dimensi & durasi]
    end
    
    UpdateAsset --> NotifyReady[Trigger In-App Notification: Media Siap Digunakan]
```

---

### ALUR 4: PEMBUATAN KONTEN DENGAN KONTEKSTUALISASI AI (AI CONTENT STUDIO)
```mermaid
flowchart TD
    Creator[Creator] --> OpenAIStudio[Buka AI Content Studio di Composer]
    OpenAIStudio --> SelectTool[Pilih Fitur: Caption / Hashtag / Script / Repurpose]
    SelectTool --> InputBrief[Input Topik Utama & Tone Tambahan]
    
    InputBrief --> ClickGen[Klik 'Generate Konten']
    ClickGen --> ReqAPI[POST /api/v1/ai/generate]
    
    ReqAPI --> CheckCredits{Cek Saldo ai_credits Perusahaan}
    CheckCredits -->|Saldo 0 / Kurang| RejectCredit[Error 402: Kredit AI Habis, Silakan Top-Up]
    
    CheckCredits -->|Saldo Cukup| FetchBrand[Ambil Data Brand Guidelines & Voice]
    FetchBrand --> BuildPrompt[Rakit System Prompt + Brand Voice Injection]
    BuildPrompt --> CallLLM[Kirim Request ke Provider AI Aktif: Gemini / OpenAI]
    
    CallLLM --> ReceiveOutput[Terima Respons Teks Terstruktur dari LLM]
    ReceiveOutput --> AtomicDeduct[Atomic DB Deduction: Potong Saldo ai_credits Sesuai Token]
    AtomicDeduct --> LogUsage[Catat Log ke ai_usage_logs]
    LogUsage --> DisplayResult[Tampilkan Hasil di Editor Composer]
    DisplayResult --> InsertPost[Creator Klik 'Gunakan Konten' -> Masuk ke Field Caption]
```

---

### ALUR 5: PENULISAN KONTEN, VARIASI PLATFORM & LIVE PREVIEW
```mermaid
flowchart TD
    User[Editor / Creator] --> OpenComposer[Buka Content Composer]
    OpenComposer --> SelectBrand[Pilih Brand]
    SelectBrand --> SelectTargets[Pilih Target Platform: Instagram, TikTok, LinkedIn]
    
    SelectTargets --> WriteMaster[Tulis Konten Master: Teks, Hashtag, Lampirkan Media]
    WriteMaster --> ToggleVariant[Buka Tab Varian Spesifik Platform]
    
    ToggleVariant --> CustomizeIG[Sesuaikan Varian Instagram: Hashtag di first-comment, rasio 4:5 / 9:16]
    ToggleVariant --> CustomizeLI[Sesuaikan Varian LinkedIn: Format profesional, tautan artikel]
    ToggleVariant --> CustomizeTK[Sesuaikan Varian TikTok: Video 9:16, tag musik/suara]
    
    CustomizeIG --> LivePreview[Pratinjau Live Preview Sesuai UI Masing-Masing Platform]
    CustomizeLI --> LivePreview
    CustomizeTK --> LivePreview
    
    LivePreview --> SpecVerify{Semua Spesifikasi Valid?}
    SpecVerify -->|Tidak| FixErrors[Perbaiki Kesalahan: Durasi/Karakter Melebihi Batas]
    SpecVerify -->|Ya| SubmitPost[Pilih: Simpan Draft / Kirim untuk Approval / Jadwalkan]
```

---

### ALUR 6: WORKFLOW & APPROVAL BERJENJANG
```mermaid
flowchart TD
    Creator[Content Creator] --> CreateDraft[Selesai Menulis Konten]
    CreateDraft --> SubmitApprove[Klik 'Ajukan Persetujuan']
    SubmitApprove --> SetPending[Status Berubah: Pending Approval]
    
    SetPending --> SendNotif[Kirim Notifikasi ke Manager / Approver]
    SendNotif --> ManagerReview[Manager Membuka Menu 'Content Approvals']
    
    ManagerReview --> CheckContent[Manager Memeriksa Konten, Varian & Media]
    CheckContent --> Decision{Keputusan Manager?}
    
    Decision -->|Perlu Revisi| AddRevision[Isi Catatan Revisi & Klik 'Minta Revisi']
    AddRevision --> SetRevision[Status: Revision Required]
    SetRevision --> NotifCreator[Kirim Notifikasi Revisi ke Creator]
    NotifCreator --> CreatorEdits[Creator Memperbaiki Konten & Mengajukan Ulang]
    CreatorEdits --> SetPending
    
    Decision -->|Tolak Mutlak| RejectPost[Klik 'Tolak Konten' -> Status: Cancelled]
    
    Decision -->|Setujui| ApproveAction[Klik 'Setujui Konten']
    ApproveAction --> IsMultiLevel{Apakah Brand Menerapkan Multi-Level Approval?}
    IsMultiLevel -->|Ya, Level Berikutnya| PassNextLevel[Lanjut ke Approver Level 2: misal Client Owner]
    PassNextLevel --> CheckContent
    
    IsMultiLevel -->|Tidak / Final Level| SetApproved[Status Berubah: Approved]
    SetApproved --> ReadyToPublish[Konten Siap Dijadwalkan atau Diterbitkan Langsung]
```

---

### ALUR 7: PIPELINE PENERBITAN KONTEN ASINKRON & PENANGANAN GAGAL
```mermaid
flowchart TD
    TriggerPub[Waktu Publikasi Tiba / Klik 'Publish Now'] --> FetchApproved[Ambil Konten Berstatus Approved / Scheduled]
    FetchApproved --> SetPublishing[Update Status: Publishing]
    
    FetchApproved --> SplitJobs[Pecah Menjadi PublishingJob Mandiri per Platform]
    SplitJobs --> JobA[Job Platform 1: Instagram]
    SplitJobs --> JobB[Job Platform 2: TikTok]
    SplitJobs --> JobC[Job Platform 3: LinkedIn]
    
    subgraph SingleJobExecution["Eksekusi Independen Setiap Job di Worker Horizon"]
        JobA --> AcquireLock[Ambil Redis Idempotency Lock]
        AcquireLock -->|Lock Gagal| IgnoreJob[Abaikan - Menghindari Double Post]
        AcquireLock -->|Lock Berhasil| CheckTokenValid{Token Akun Valid?}
        
        CheckTokenValid -->|Mendekati Expired| RefreshToken[Jalankan Adapter refreshToken]
        RefreshToken --> CallPublishAPI[Panggil Adapter publish: Upload Media & Caption ke API]
        CheckTokenValid -->|Valid| CallPublishAPI
        
        CallPublishAPI --> APIResponse{Hasil Respons API?}
        
        APIResponse -->|200 / 201 Sukses| RecordSuccess[Catat ke publishing_results: Sukses, simpan platform_post_id & URL]
        RecordSuccess --> ReleaseLock[Lepas Lock & Update Status Job: Completed]
        
        APIResponse -->|429 Rate Limit / 5xx Network| HandleRetry{Percobaan < 3 Kali?}
        HandleRetry -->|Ya| DelayBackoff[Hitung Exponential Backoff + Jitter]
        DelayBackoff --> ReleaseLockRetry[Lepas Lock Sementara & Jadwalkan Ulang Job]
        
        HandleRetry -->|Tidak| RecordFailure[Catat Status Job: Failed & Simpan Log Error API]
        RecordFailure --> NotifFailure[Kirim Notifikasi Darurat ke User: Publikasi Gagal]
    end

    RecordSuccess --> CheckAllCompleted{Semua Platform Pos Ini Sudah Selesai?}
    RecordFailure --> CheckAllCompleted
    CheckAllCompleted -->|Ya| FinalizePost[Update Status content_posts: Published / Partially Published / Failed]
```

---

### ALUR 8: SUBSCRIPTION UPGRADE, QUOTA ENFORCEMENT & BILLING
```mermaid
flowchart TD
    User[Company Owner] --> OpenBilling[Buka Menu Subscription & Billing]
    OpenBilling --> ViewPlans[Lihat Perbandingan Paket: Starter vs Pro vs Business]
    ViewPlans --> SelectPlan[Pilih Paket Pro - Pembayaran Tahunan]
    
    SelectPlan --> CheckoutReq[POST /api/v1/billing/checkout]
    CheckoutReq --> CreateInvoice[Backend: Buat Draft Invoice & Snap Token Payment Gateway]
    CreateInvoice --> OpenSnap[Tampilkan Widget Checkout Payment Gateway di Frontend]
    
    OpenSnap --> MakePayment[User Melakukan Pembayaran: Kartu Kredit / QRIS / VA]
    MakePayment --> GatewayProcessing[Gateway Memproses Transaksi]
    
    GatewayProcessing --> WebhookCall[Gateway Mengirim HTTP Webhook ke Backend AwakAi]
    WebhookCall --> VerifySignature{Validasi Signature Webhook Gateway?}
    VerifySignature -->|Invalid| DropWebhook[Tolak HTTP 400]
    
    VerifySignature -->|Valid| CheckStatus{Status Pembayaran?}
    CheckStatus -->|Settlement / Success| UpdateInvoice[Tandai Invoice: Paid]
    UpdateInvoice --> UpdateSubscription[Perbarui subscriptions: Paket Pro Aktif, Tanggal Expired Diperpanjang]
    UpdateSubscription --> SyncQuotas[Perbarui Nilai di usage_quotas: Akun Sosial, Kuota Storage, Kuota AI]
    SyncQuotas --> GenPDFInvoice[Generate Dokumen Invoice PDF Resmi]
    GenPDFInvoice --> SendInvoiceEmail[Kirim Email Konfirmasi & Bukti Pembayaran ke Owner]
```
