# ENTITY RELATIONSHIP DIAGRAM (ERD)
## Proyek: AwakAi — AI-Powered Multi-Tenant Social Media Management SaaS
**Versi Dokumen:** 1.0.0  
**Status:** Phase 0A Blueprint  
**Format:** Mermaid.js ERD Standard  
**Tanggal:** 2026-11-19  

---

## 1. IKHTISAR MODEL DATA RELASIONAL

Arsitektur database AwakAi menggunakan skema **PostgreSQL 15+** ternormalisasi tinggi (minimal 3NF) dengan partisi logis berbasis tenant (`company_id`). Model data terbagi ke dalam 8 domain fungsional:
1. **Auth & Multi-Tenant Core:** Manajemen pengguna, entitas perusahaan, sesi, riwayat login, dan undangan tim.
2. **RBAC & Granular Permissions:** Peran, izin per modul, dan penugasan peran per perusahaan.
3. **Brand & Social Media Integration:** Identitas brand, panduan tone/voice, kredensial integrasi terenkripsi, akun platform, dan token.
4. **Media Asset Management:** Folder aset, metadata media master & olahan, deteksi hash duplikasi.
5. **Content & Workflow Approvals:** Postingan master, varian spesifik platform, tahapan alur persetujuan, dan catatan revisi.
6. **Publishing Engine:** Antrean penerbitan mandiri per platform, log API mentah, dan pencatatan hasil akhir posting.
7. **AI Content Studio:** Model/provider AI, prompt template, pencatatan konsumsi token, dan saldo kredit atomik.
8. **Subscription, Billing & System:** Paket harga, langganan aktif, invoice, kuota penggunaan, notifikasi, support ticket, dan CMS.

---

## 2. DIAGRAM ERD UTAMA (MERMAID.JS)

```mermaid
erDiagram
    %% ==========================================
    %% DOMAIN 1: AUTH & MULTI-TENANT WORKSPACE
    %% ==========================================
    COMPANIES ||--o{ COMPANY_USERS : has
    COMPANIES ||--o{ BRANDS : owns
    COMPANIES ||--o{ MEDIA_FOLDERS : organizes
    COMPANIES ||--o{ MEDIA_ASSETS : stores
    COMPANIES ||--o{ CONTENT_POSTS : creates
    COMPANIES ||--o{ PUBLISHING_JOBS : executes
    COMPANIES ||--o{ AI_CREDITS : balances
    COMPANIES ||--o{ SUBSCRIPTIONS : subscribes
    COMPANIES ||--o{ INVOICES : billed_to
    COMPANIES ||--o{ USAGE_QUOTAS : constrained_by
    COMPANIES ||--o{ AUDIT_LOGS : tracked_in

    USERS ||--o{ COMPANY_USERS : member_of
    USERS ||--o{ USER_ROLES : assigned
    USERS ||--o{ USER_SESSIONS : establishes
    USERS ||--o{ LOGIN_HISTORIES : logs
    USERS ||--o{ TEAM_INVITATIONS : invites
    USERS ||--o{ CONTENT_POSTS : authors
    USERS ||--o{ CONTENT_APPROVALS : reviews
    USERS ||--o{ NOTIFICATIONS : receives

    COMPANIES {
        uuid id PK
        string name
        string slug UK
        string logo_url
        string timezone
        string default_language
        string status
        timestamp created_at
        timestamp updated_at
    }

    USERS {
        uuid id PK
        string name
        string email UK
        string password_hash
        string avatar_url
        string phone_number
        timestamp email_verified_at
        string status
        timestamp created_at
        timestamp updated_at
    }

    COMPANY_USERS {
        uuid id PK
        uuid company_id FK
        uuid user_id FK
        string status
        timestamp joined_at
    }

    ROLES {
        uuid id PK
        string name UK
        string display_name
        string description
        boolean is_system_built_in
        timestamp created_at
    }

    PERMISSIONS {
        uuid id PK
        string name UK
        string module
        string description
        timestamp created_at
    }

    ROLE_PERMISSIONS {
        uuid id PK
        uuid role_id FK
        uuid permission_id FK
    }

    USER_ROLES {
        uuid id PK
        uuid user_id FK
        uuid role_id FK
        uuid company_id FK
    }

    USER_SESSIONS {
        uuid id PK
        uuid user_id FK
        string token_hash UK
        string ip_address
        text user_agent
        timestamp last_activity_at
        timestamp expires_at
    }

    LOGIN_HISTORIES {
        uuid id PK
        uuid user_id FK
        string ip_address
        text user_agent
        string status
        string failure_reason
        timestamp attempted_at
    }

    TEAM_INVITATIONS {
        uuid id PK
        uuid company_id FK
        uuid inviter_user_id FK
        uuid role_id FK
        string email
        string invitation_token UK
        timestamp expires_at
        string status
        timestamp created_at
    }

    %% ==========================================
    %% DOMAIN 2: BRAND & SOCIAL MEDIA INTEGRATION
    %% ==========================================
    BRANDS ||--o{ BRAND_ASSETS : contains
    BRANDS ||--o{ BRAND_GUIDELINES : defines
    BRANDS ||--o{ SOCIAL_ACCOUNTS : binds
    BRANDS ||--o{ CONTENT_POSTS : publishes_for
    BRANDS ||--o{ APPROVAL_WORKFLOWS : configures

    SOCIAL_PLATFORMS ||--o{ SOCIAL_ACCOUNTS : categorizes
    SOCIAL_PLATFORMS ||--o{ INTEGRATION_CREDENTIALS : configured_by
    SOCIAL_ACCOUNTS ||--o{ SOCIAL_TOKENS : secures
    SOCIAL_ACCOUNTS ||--o{ PUBLISHING_JOBS : targeted_by

    BRANDS {
        uuid id PK
        uuid company_id FK
        string name
        string slug
        string logo_url
        jsonb brand_colors
        text brand_voice
        jsonb default_hashtags
        timestamp created_at
        timestamp updated_at
    }

    BRAND_ASSETS {
        uuid id PK
        uuid brand_id FK
        string asset_type
        string file_url
        timestamp created_at
    }

    BRAND_GUIDELINES {
        uuid id PK
        uuid brand_id FK
        text tone_of_voice
        text target_audience
        text writing_rules
        jsonb prohibited_words
        timestamp updated_at
    }

    SOCIAL_PLATFORMS {
        uuid id PK
        string code UK
        string name
        string logo_icon
        boolean is_active
    }

    SOCIAL_ACCOUNTS {
        uuid id PK
        uuid company_id FK
        uuid brand_id FK
        uuid platform_id FK
        string platform_account_id
        string account_name
        string username
        string profile_picture_url
        string account_type
        string connection_status
        timestamp connected_at
    }

    SOCIAL_TOKENS {
        uuid id PK
        uuid social_account_id FK
        text encrypted_access_token
        text encrypted_refresh_token
        timestamp token_expires_at
        jsonb scopes
        timestamp last_refreshed_at
    }

    INTEGRATION_CREDENTIALS {
        uuid id PK
        uuid platform_id FK
        string client_id
        text encrypted_client_secret
        string app_id
        jsonb default_scopes
        string redirect_url
        string environment
        timestamp updated_at
    }

    INTEGRATION_LOGS {
        uuid id PK
        uuid social_account_id FK
        string action
        integer http_status_code
        text request_uri
        jsonb error_payload
        timestamp created_at
    }

    %% ==========================================
    %% DOMAIN 3: MEDIA ASSET MANAGEMENT
    %% ==========================================
    MEDIA_FOLDERS ||--o{ MEDIA_ASSETS : groups
    MEDIA_ASSETS ||--o{ CONTENT_POST_MEDIA : referenced_in

    MEDIA_FOLDERS {
        uuid id PK
        uuid company_id FK
        uuid parent_folder_id FK
        string name
        timestamp created_at
    }

    MEDIA_ASSETS {
        uuid id PK
        uuid company_id FK
        uuid folder_id FK
        string original_filename
        string file_hash_sha256
        string mime_type
        bigint file_size_bytes
        string original_file_url
        string processed_file_url
        string thumbnail_url
        integer duration_seconds
        integer width_px
        integer height_px
        string processing_status
        timestamp created_at
    }

    %% ==========================================
    %% DOMAIN 4: CONTENT MANAGEMENT & APPROVALS
    %% ==========================================
    CONTENT_POSTS ||--o{ CONTENT_VARIANTS : contains
    CONTENT_POSTS ||--o{ CONTENT_POST_MEDIA : attaches
    CONTENT_POSTS ||--o{ CONTENT_APPROVALS : undergoes
    CONTENT_POSTS ||--o{ PUBLISHING_JOBS : triggers
    
    APPROVAL_WORKFLOWS ||--o{ APPROVAL_STEPS : defines
    CONTENT_APPROVALS ||--o{ APPROVAL_HISTORIES : tracks

    CONTENT_POSTS {
        uuid id PK
        uuid company_id FK
        uuid brand_id FK
        uuid author_user_id FK
        string title
        text master_caption
        jsonb master_hashtags
        string status
        timestamp scheduled_at
        timestamp published_at
        timestamp created_at
        timestamp updated_at
    }

    CONTENT_VARIANTS {
        uuid id PK
        uuid post_id FK
        uuid platform_id FK
        text platform_caption
        jsonb platform_hashtags
        jsonb platform_specific_metadata
        timestamp updated_at
    }

    CONTENT_POST_MEDIA {
        uuid id PK
        uuid post_id FK
        uuid media_asset_id FK
        integer display_order
    }

    APPROVAL_WORKFLOWS {
        uuid id PK
        uuid company_id FK
        uuid brand_id FK
        string name
        boolean is_active
        timestamp created_at
    }

    APPROVAL_STEPS {
        uuid id PK
        uuid workflow_id FK
        integer step_order
        uuid required_role_id FK
        string step_name
    }

    CONTENT_APPROVALS {
        uuid id PK
        uuid post_id FK
        uuid current_step_id FK
        uuid reviewer_user_id FK
        string approval_status
        text revision_notes
        timestamp reviewed_at
    }

    APPROVAL_HISTORIES {
        uuid id PK
        uuid content_approval_id FK
        uuid actor_user_id FK
        string action
        text comments
        timestamp created_at
    }

    %% ==========================================
    %% DOMAIN 5: PUBLISHING ENGINE
    %% ==========================================
    PUBLISHING_JOBS ||--o{ PUBLISHING_LOGS : records
    PUBLISHING_JOBS ||--o{ PUBLISHING_RESULTS : outputs

    PUBLISHING_JOBS {
        uuid id PK
        uuid company_id FK
        uuid post_id FK
        uuid social_account_id FK
        string queue_name
        string idempotency_key UK
        integer attempt_count
        timestamp scheduled_at
        timestamp started_at
        timestamp completed_at
        string status
    }

    PUBLISHING_LOGS {
        uuid id PK
        uuid publishing_job_id FK
        string level
        text message
        jsonb raw_request_payload
        jsonb raw_response_payload
        timestamp created_at
    }

    PUBLISHING_RESULTS {
        uuid id PK
        uuid publishing_job_id FK
        string platform_post_id
        string external_post_url
        jsonb performance_metrics
        timestamp published_at
    }

    %% ==========================================
    %% DOMAIN 6: AI CONTENT STUDIO
    %% ==========================================
    AI_PROVIDERS ||--o{ AI_MODELS : offers
    AI_MODELS ||--o{ AI_USAGE_LOGS : tracked_by
    AI_PROMPTS ||--o{ AI_USAGE_LOGS : utilized_in

    AI_PROVIDERS {
        uuid id PK
        string name UK
        string api_base_url
        boolean is_active
        timestamp created_at
    }

    AI_MODELS {
        uuid id PK
        uuid provider_id FK
        string model_code UK
        string display_name
        integer token_credit_ratio
        boolean is_active
    }

    AI_PROMPTS {
        uuid id PK
        string feature_key UK
        string title
        text system_prompt_template
        text user_prompt_template
        timestamp updated_at
    }

    AI_CREDITS {
        uuid id PK
        uuid company_id FK
        bigint credit_balance
        bigint total_used_credits
        timestamp updated_at
    }

    AI_USAGE_LOGS {
        uuid id PK
        uuid company_id FK
        uuid user_id FK
        uuid model_id FK
        uuid prompt_id FK
        integer prompt_tokens
        integer completion_tokens
        integer credits_deducted
        timestamp created_at
    }

    %% ==========================================
    %% DOMAIN 7: SUBSCRIPTION & BILLING
    %% ==========================================
    PLANS ||--o{ PLAN_FEATURES : includes
    PLANS ||--o{ SUBSCRIPTIONS : applies_to
    SUBSCRIPTIONS ||--o{ INVOICES : generates
    INVOICES ||--o{ PAYMENTS : fulfilled_by

    PLANS {
        uuid id PK
        string code UK
        string name
        decimal price_monthly
        decimal price_yearly
        integer max_brands
        integer max_social_accounts
        integer max_team_members
        bigint storage_limit_bytes
        integer monthly_ai_credits
        boolean is_active
    }

    PLAN_FEATURES {
        uuid id PK
        uuid plan_id FK
        string feature_key
        string feature_value
    }

    SUBSCRIPTIONS {
        uuid id PK
        uuid company_id FK
        uuid plan_id FK
        string billing_cycle
        string status
        timestamp current_period_starts_at
        timestamp current_period_ends_at
        timestamp cancelled_at
    }

    INVOICES {
        uuid id PK
        uuid company_id FK
        uuid subscription_id FK
        string invoice_number UK
        decimal amount
        decimal tax_amount
        string currency
        string status
        timestamp due_date
        timestamp paid_at
        string pdf_url
    }

    PAYMENTS {
        uuid id PK
        uuid invoice_id FK
        string gateway_name
        string payment_method
        string external_transaction_id UK
        decimal amount
        string status
        jsonb raw_gateway_response
        timestamp completed_at
    }

    USAGE_QUOTAS {
        uuid id PK
        uuid company_id FK
        integer used_brands
        integer used_social_accounts
        integer used_team_members
        bigint used_storage_bytes
        integer used_monthly_posts
        timestamp reset_at
    }

    %% ==========================================
    %% DOMAIN 8: NOTIFICATION, SUPPORT & CMS
    %% ==========================================
    SUPPORT_TICKETS ||--o{ SUPPORT_REPLIES : converses

    NOTIFICATIONS {
        uuid id PK
        uuid user_id FK
        string type
        string title
        text message
        jsonb action_data
        timestamp read_at
        timestamp created_at
    }

    NOTIFICATION_PREFERENCES {
        uuid id PK
        uuid user_id FK
        string event_key
        boolean in_app_enabled
        boolean email_enabled
        boolean telegram_enabled
    }

    SUPPORT_TICKETS {
        uuid id PK
        uuid company_id FK
        uuid user_id FK
        string ticket_number UK
        string subject
        string priority
        string status
        timestamp created_at
        timestamp resolved_at
    }

    SUPPORT_REPLIES {
        uuid id PK
        uuid ticket_id FK
        uuid author_user_id FK
        boolean is_staff_reply
        text message
        jsonb attachment_urls
        timestamp created_at
    }

    KNOWLEDGE_ARTICLES {
        uuid id PK
        string title
        string slug UK
        string category
        text content
        boolean is_published
        timestamp updated_at
    }

    CMS_PAGES {
        uuid id PK
        string title
        string slug UK
        jsonb seo_metadata
        boolean is_published
    }

    CMS_SECTIONS {
        uuid id PK
        uuid page_id FK
        string section_key
        jsonb content_payload
        integer display_order
    }

    AUDIT_LOGS {
        uuid id PK
        uuid company_id FK
        uuid actor_user_id FK
        string action
        string target_entity
        uuid target_id
        jsonb old_values
        jsonb new_values
        string ip_address
        timestamp created_at
    }
```

---

## 3. KARDINALITAS DAN RELASI INTI

1. **Company ke Entitas Tenant (`1 : N`):**
   - Satu `Company` memiliki banyak `Brand`, `MediaAsset`, `ContentPost`, `PublishingJob`, dan `Invoice`.
   - Hubungan ini ditegakkan dengan *Foreign Key* `company_id` yang memiliki referensi ke `companies(id)` dengan aksi `ON DELETE CASCADE` untuk data operasional spesifik atau `ON DELETE RESTRICT` untuk data finansial/faktur.
2. **User ke Company (`N : M` via `company_users`):**
   - Seorang pengguna dapat tergabung dalam beberapa workspace perusahaan yang berbeda.
   - Peran pengguna ditetapkan per perusahaan melalui entitas perantara `user_roles` (`user_id`, `role_id`, `company_id`).
3. **Content Post ke Content Variants (`1 : N`):**
   - Satu pos utama (*master content*) memiliki varian yang disesuaikan secara khusus untuk setiap platform sosial tujuan (`post_id`, `platform_id`).
4. **Content Post ke Publishing Jobs (`1 : N`):**
   - Setiap platform target pos dieksekusi secara independen melalui record pekerjaan publikasi terpisah dalam tabel `publishing_jobs`.
5. **Brand ke Social Accounts (`1 : N`):**
   - Setiap akun media sosial terhubung secara eksklusif ke satu brand di dalam perusahaan pemilik.
