# DETAILED POSTGRESQL DATABASE SCHEMA
## Proyek: AwakAi — AI-Powered Multi-Tenant Social Media Management SaaS
**Versi Dokumen:** 1.0.0  
**Status:** Phase 0A Blueprint  
**Database Engine:** PostgreSQL 15+  
**Primary Key Convention:** UUID v4 (`gen_random_uuid()`)  
**Tanggal:** 2026-11-19  

---

## 1. KONVENSI & PRINSIP DESAIN DATABASE

1. **UUID sebagai Primary Key:** Seluruh entitas bisnis menggunakan tipe data `UUID` dengan nilai default `gen_random_uuid()` untuk mencegah eksploitasi enumerasi ID dan mempermudah migrasi data terdistribusi.
2. **Leading Column Indexing Multi-Tenant:** Setiap tabel yang dimiliki tenant wajib memiliki kolom `company_id`. Setiap composite index yang dibuat pada tabel tenant wajib menempatkan `company_id` sebagai kolom pertama (*leading column*) untuk memastikan efisiensi pencarian per tenant:
   - Contoh: `CREATE INDEX idx_content_posts_tenant_status ON content_posts (company_id, status, scheduled_at);`
3. **Format Waktu Standard:** Seluruh kolom waktu menggunakan `TIMESTAMPTZ` (Timestamp with Time Zone) berstandar UTC. Konversi ke zona waktu lokal pengguna/perusahaan dilakukan di tingkat aplikasi/presentasi.
4. **Data Terstruktur Fleksibel:** Atribut yang dinamis atau bervariasi per platform media sosial disimpan menggunakan tipe data `JSONB` yang mendukung indexing binary (*GIN Index*).
5. **Integritas Referensial Kriptografis:** Token dan kredensial eksternal disimpan dalam tipe `TEXT` terenkripsi (`AES-256-CBC`).

---

## 2. SPESIFIKASI SKEMA TABEL TERPERINCI

---

### DOMAIN 1: AUTHENTICATION & MULTI-TENANT WORKSPACE

#### 1. `companies` (Entitas Tenant Perusahaan)
| Kolom | Tipe Data | Nullable | Default | Keterangan / Constraint |
|---|---|---|---|---|
| `id` | `UUID` | No | `gen_random_uuid()` | Primary Key |
| `name` | `VARCHAR(255)` | No | - | Nama legal atau nama dagang perusahaan |
| `slug` | `VARCHAR(255)` | No | - | Slug unik untuk identifikasi URL |
| `logo_url` | `VARCHAR(1024)` | Yes | `NULL` | Tautan file logo di S3/MinIO |
| `timezone` | `VARCHAR(64)` | No | `'Asia/Jakarta'` | Zona waktu default operasi tenant |
| `default_language` | `VARCHAR(10)` | No | `'id'` | Kode bahasa default (id / en) |
| `status` | `VARCHAR(32)` | No | `'active'` | Status tenant: `active`, `suspended`, `cancelled` |
| `created_at` | `TIMESTAMPTZ` | No | `NOW()` | Waktu pembuatan |
| `updated_at` | `TIMESTAMPTZ` | No | `NOW()` | Waktu pembaruan |

- **Indexes & Constraints:**
  - `PRIMARY KEY (id)`
  - `UNIQUE (slug)`
  - `INDEX idx_companies_status (status)`

---

#### 2. `users` (Pengguna Sistem Global)
| Kolom | Tipe Data | Nullable | Default | Keterangan / Constraint |
|---|---|---|---|---|
| `id` | `UUID` | No | `gen_random_uuid()` | Primary Key |
| `name` | `VARCHAR(255)` | No | - | Nama lengkap pengguna |
| `email` | `VARCHAR(255)` | No | - | Alamat email unik |
| `password_hash` | `VARCHAR(255)` | No | - | Hash kata sandi bcrypt |
| `avatar_url` | `VARCHAR(1024)` | Yes | `NULL` | Tautan foto profil |
| `phone_number` | `VARCHAR(32)` | Yes | `NULL` | Nomor telepon / WhatsApp |
| `email_verified_at` | `TIMESTAMPTZ` | Yes | `NULL` | Waktu konfirmasi email |
| `status` | `VARCHAR(32)` | No | `'active'` | `active`, `suspended`, `pending_verification` |
| `created_at` | `TIMESTAMPTZ` | No | `NOW()` | Waktu pendaftaran |
| `updated_at` | `TIMESTAMPTZ` | No | `NOW()` | Waktu pembaruan profil |

- **Indexes & Constraints:**
  - `PRIMARY KEY (id)`
  - `UNIQUE (email)`
  - `INDEX idx_users_status (status)`

---

#### 3. `company_users` (Relasi Keanggotaan User di Perusahaan)
| Kolom | Tipe Data | Nullable | Default | Keterangan / Constraint |
|---|---|---|---|---|
| `id` | `UUID` | No | `gen_random_uuid()` | Primary Key |
| `company_id` | `UUID` | No | - | FK -> `companies(id)` ON DELETE CASCADE |
| `user_id` | `UUID` | No | - | FK -> `users(id)` ON DELETE CASCADE |
| `status` | `VARCHAR(32)` | No | `'active'` | `active`, `inactive`, `invited` |
| `joined_at` | `TIMESTAMPTZ` | No | `NOW()` | Tanggal bergabung |

- **Indexes & Constraints:**
  - `PRIMARY KEY (id)`
  - `UNIQUE (company_id, user_id)`
  - `INDEX idx_company_users_user (user_id)`

---

#### 4. `roles` & `permissions` (Definisi RBAC)
##### `roles`:
| Kolom | Tipe Data | Nullable | Default | Keterangan |
|---|---|---|---|---|
| `id` | `UUID` | No | `gen_random_uuid()` | Primary Key |
| `name` | `VARCHAR(64)` | No | - | Kode unik (misal: `super_admin`, `company_owner`) |
| `display_name` | `VARCHAR(128)` | No | - | Nama label peran untuk antarmuka |
| `description` | `TEXT` | Yes | `NULL` | Deskripsi cakupan wewenang peran |
| `is_system_built_in`| `BOOLEAN` | No | `true` | Penanda peran bawaan sistem |
| `created_at` | `TIMESTAMPTZ` | No | `NOW()` | Timestamp |

##### `permissions`:
| Kolom | Tipe Data | Nullable | Default | Keterangan |
|---|---|---|---|---|
| `id` | `UUID` | No | `gen_random_uuid()` | Primary Key |
| `name` | `VARCHAR(128)` | No | - | Format: `domain.action` (contoh: `content.create`) |
| `module` | `VARCHAR(64)` | No | - | Nama modul pemilik izin |
| `description` | `TEXT` | Yes | `NULL` | Penjelasan fungsi izin |

##### `role_permissions`:
- `id` (`UUID` PK), `role_id` (`UUID` FK -> `roles.id`), `permission_id` (`UUID` FK -> `permissions.id`), `UNIQUE (role_id, permission_id)`.

##### `user_roles`:
- `id` (`UUID` PK), `user_id` (`UUID` FK -> `users.id`), `role_id` (`UUID` FK -> `roles.id`), `company_id` (`UUID` NULLable untuk super_admin, FK -> `companies.id`), `UNIQUE (user_id, role_id, company_id)`.

---

#### 5. `user_sessions` & `login_histories`
##### `user_sessions`:
| Kolom | Tipe Data | Nullable | Default | Keterangan |
|---|---|---|---|---|
| `id` | `UUID` | No | `gen_random_uuid()` | Primary Key |
| `user_id` | `UUID` | No | - | FK -> `users.id` ON DELETE CASCADE |
| `token_hash` | `VARCHAR(64)` | No | - | Hash SHA-256 dari Sanctum bearer token |
| `ip_address` | `VARCHAR(45)` | Yes | `NULL` | IP address klien |
| `user_agent` | `TEXT` | Yes | `NULL` | Browser dan informasi OS |
| `last_activity_at` | `TIMESTAMPTZ` | No | `NOW()` | Timestamp aktivitas terakhir |
| `expires_at` | `TIMESTAMPTZ` | No | - | Batas kedaluwarsa sesi |

##### `login_histories`:
- `id` (`UUID` PK), `user_id` (`UUID` FK), `ip_address`, `user_agent`, `status` (`success`/`failed`), `failure_reason`, `attempted_at` (`TIMESTAMPTZ`).

---

#### 6. `team_invitations` (Undangan Anggota Tim)
| Kolom | Tipe Data | Nullable | Default | Keterangan |
|---|---|---|---|---|
| `id` | `UUID` | No | `gen_random_uuid()` | Primary Key |
| `company_id` | `UUID` | No | - | FK -> `companies.id` ON DELETE CASCADE |
| `inviter_user_id` | `UUID` | No | - | FK -> `users.id` |
| `role_id` | `UUID` | No | - | FK -> `roles.id` |
| `email` | `VARCHAR(255)` | No | - | Alamat email calon anggota |
| `invitation_token` | `VARCHAR(128)` | No | - | Token acak kriptografis bertanda tangan |
| `status` | `VARCHAR(32)` | No | `'pending'` | `pending`, `accepted`, `expired`, `cancelled` |
| `expires_at` | `TIMESTAMPTZ` | No | - | Batas waktu klaim undangan (7 hari) |
| `created_at` | `TIMESTAMPTZ` | No | `NOW()` | Timestamp |

- **Indexes:** `UNIQUE (invitation_token)`, `INDEX idx_team_inv_co_email (company_id, email)`

---

### DOMAIN 2: BRAND & SOCIAL MEDIA INTEGRATION

#### 7. `brands` (Brand di Bawah Perusahaan)
| Kolom | Tipe Data | Nullable | Default | Keterangan |
|---|---|---|---|---|
| `id` | `UUID` | No | `gen_random_uuid()` | Primary Key |
| `company_id` | `UUID` | No | - | FK -> `companies.id` ON DELETE CASCADE |
| `name` | `VARCHAR(255)` | No | - | Nama brand |
| `slug` | `VARCHAR(255)` | No | - | Slug brand |
| `logo_url` | `VARCHAR(1024)` | Yes | `NULL` | URL logo brand |
| `brand_colors` | `JSONB` | Yes | `'[]'` | Palet warna: `[{"name": "primary", "hex": "#4F46E5"}]` |
| `brand_voice` | `TEXT` | Yes | `NULL` | Panduan kepribadian komunikasi |
| `default_hashtags`| `JSONB` | Yes | `'[]'` | Tagar default yang sering dipakai |
| `created_at` | `TIMESTAMPTZ` | No | `NOW()` | Timestamp |
| `updated_at` | `TIMESTAMPTZ` | No | `NOW()` | Timestamp |

- **Indexes:** `INDEX idx_brands_company (company_id)`, `UNIQUE (company_id, slug)`

---

#### 8. `brand_assets` & `brand_guidelines`
##### `brand_assets`:
- `id` (`UUID` PK), `brand_id` (`UUID` FK), `asset_type` (`logo`, `watermark`, `font`, `document`), `file_url`, `created_at`.
##### `brand_guidelines`:
- `id` (`UUID` PK), `brand_id` (`UUID` FK UNIQUE), `tone_of_voice` (`TEXT`), `target_audience` (`TEXT`), `writing_rules` (`TEXT`), `prohibited_words` (`JSONB`), `updated_at`.

---

#### 9. `social_platforms` (Master Platform Media Sosial)
| Kolom | Tipe Data | Nullable | Default | Keterangan |
|---|---|---|---|---|
| `id` | `UUID` | No | `gen_random_uuid()` | Primary Key |
| `code` | `VARCHAR(32)` | No | - | `instagram`, `facebook`, `youtube`, `tiktok`, `linkedin`, `telegram` |
| `name` | `VARCHAR(64)` | No | - | Label nama tampilan resmi |
| `logo_icon` | `VARCHAR(255)` | No | - | Nama icon SVG / asset |
| `is_active` | `BOOLEAN` | No | `true` | Status aktivasi sistem |

- **Indexes:** `UNIQUE (code)`

---

#### 10. `social_accounts` (Akun Media Sosial Tenant)
| Kolom | Tipe Data | Nullable | Default | Keterangan |
|---|---|---|---|---|
| `id` | `UUID` | No | `gen_random_uuid()` | Primary Key |
| `company_id` | `UUID` | No | - | FK -> `companies.id` ON DELETE CASCADE |
| `brand_id` | `UUID` | No | - | FK -> `brands.id` ON DELETE CASCADE |
| `platform_id` | `UUID` | No | - | FK -> `social_platforms.id` |
| `platform_account_id` | `VARCHAR(255)`| No | - | ID resmi dari platform (misal: IG Business ID) |
| `account_name` | `VARCHAR(255)` | No | - | Nama tampilan akun di media sosial |
| `username` | `VARCHAR(255)` | Yes | `NULL` | Username handle (@handle) |
| `profile_picture_url` | `VARCHAR(1024)`| Yes | `NULL` | Foto profil media sosial |
| `account_type` | `VARCHAR(64)` | Yes | `NULL` | `business`, `creator`, `page`, `channel` |
| `connection_status` | `VARCHAR(32)` | No | `'connected'`| `connected`, `expired`, `revoked`, `error` |
| `connected_at` | `TIMESTAMPTZ` | No | `NOW()` | Waktu koneksi akun |

- **Indexes:**
  - `INDEX idx_social_accounts_co_brand (company_id, brand_id)`
  - `UNIQUE (brand_id, platform_id, platform_account_id)`

---

#### 11. `social_tokens` (Penyimpanan Token Kriptografis Terenkripsi)
| Kolom | Tipe Data | Nullable | Default | Keterangan |
|---|---|---|---|---|
| `id` | `UUID` | No | `gen_random_uuid()` | Primary Key |
| `social_account_id` | `UUID` | No | - | FK -> `social_accounts.id` ON DELETE CASCADE |
| `encrypted_access_token`| `TEXT` | No | - | Access Token (AES-256-CBC) |
| `encrypted_refresh_token`| `TEXT` | Yes | `NULL` | Refresh Token (AES-256-CBC) |
| `token_expires_at` | `TIMESTAMPTZ` | Yes | `NULL` | Waktu kedaluwarsa access token |
| `scopes` | `JSONB` | Yes | `'[]'` | Daftar scopes resmi yang diizinkan pengguna |
| `last_refreshed_at`| `TIMESTAMPTZ` | Yes | `NULL` | Timestamp pembaruan token terakhir |

- **Indexes:** `UNIQUE (social_account_id)`, `INDEX idx_tokens_expiry (token_expires_at)`

---

#### 12. `integration_credentials` & `integration_logs`
##### `integration_credentials` (Master Global diatur Super Admin):
- `id` (`UUID` PK), `platform_id` (`UUID` FK), `client_id` (`VARCHAR`), `encrypted_client_secret` (`TEXT`), `app_id` (`VARCHAR`), `default_scopes` (`JSONB`), `redirect_url` (`VARCHAR`), `environment` (`production`/`sandbox`), `updated_at`.
##### `integration_logs`:
- `id` (`UUID` PK), `social_account_id` (`UUID` FK), `action` (`VARCHAR`), `http_status_code` (`INT`), `request_uri` (`TEXT`), `error_payload` (`JSONB`), `created_at`.
##### `integration_guides`:
- `id` (`UUID` PK), `platform_id` (`UUID` FK), `title`, `step_instructions` (`JSONB`), `troubleshooting_notes` (`TEXT`).

---

### DOMAIN 3: MEDIA ASSET MANAGEMENT

#### 13. `media_folders` (Struktur Folder Media)
| Kolom | Tipe Data | Nullable | Default | Keterangan |
|---|---|---|---|---|
| `id` | `UUID` | No | `gen_random_uuid()` | Primary Key |
| `company_id` | `UUID` | No | - | FK -> `companies.id` ON DELETE CASCADE |
| `parent_folder_id` | `UUID` | Yes | `NULL` | FK self-reference -> `media_folders.id` |
| `name` | `VARCHAR(255)` | No | - | Nama folder |
| `created_at` | `TIMESTAMPTZ` | No | `NOW()` | Timestamp |

- **Indexes:** `INDEX idx_media_folders_company (company_id, parent_folder_id)`

---

#### 14. `media_assets` (Metadata Aset File)
| Kolom | Tipe Data | Nullable | Default | Keterangan |
|---|---|---|---|---|
| `id` | `UUID` | No | `gen_random_uuid()` | Primary Key |
| `company_id` | `UUID` | No | - | FK -> `companies.id` ON DELETE CASCADE |
| `folder_id` | `UUID` | Yes | `NULL` | FK -> `media_folders.id` ON DELETE SET NULL |
| `original_filename`| `VARCHAR(255)` | No | - | Nama asli file saat diunggah |
| `file_hash_sha256` | `VARCHAR(64)` | No | - | Hash SHA-256 untuk deduplikasi |
| `mime_type` | `VARCHAR(128)` | No | - | MIME type resmi terverifikasi magic bytes |
| `file_size_bytes` | `BIGINT` | No | - | Ukuran file dalam bytes |
| `original_file_url`| `VARCHAR(1024)`| No | - | Path file master asli di S3/MinIO |
| `processed_file_url`| `VARCHAR(1024)`| Yes | `NULL` | Path file hasil kompresi/transcoding |
| `thumbnail_url` | `VARCHAR(1024)`| Yes | `NULL` | Path thumbnail gambar/video di S3 |
| `duration_seconds` | `INTEGER` | Yes | `NULL` | Durasi video dalam detik |
| `width_px` | `INTEGER` | Yes | `NULL` | Lebar resolusi |
| `height_px` | `INTEGER` | Yes | `NULL` | Tinggi resolusi |
| `processing_status`| `VARCHAR(32)` | No | `'pending'`| `pending`, `processing`, `ready`, `failed` |
| `created_at` | `TIMESTAMPTZ` | No | `NOW()` | Timestamp pembuatan |

- **Indexes:**
  - `INDEX idx_media_assets_company (company_id, created_at DESC)`
  - `INDEX idx_media_assets_hash (company_id, file_hash_sha256)`
  - `INDEX idx_media_assets_status (processing_status)`

---

### DOMAIN 4: CONTENT MANAGEMENT & WORKFLOW APPROVAL

#### 15. `content_posts` (Postingan Master)
| Kolom | Tipe Data | Nullable | Default | Keterangan |
|---|---|---|---|---|
| `id` | `UUID` | No | `gen_random_uuid()` | Primary Key |
| `company_id` | `UUID` | No | - | FK -> `companies.id` ON DELETE CASCADE |
| `brand_id` | `UUID` | No | - | FK -> `brands.id` ON DELETE CASCADE |
| `author_user_id` | `UUID` | No | - | FK -> `users.id` |
| `title` | `VARCHAR(255)` | Yes | `NULL` | Judul internal kampanye postingan |
| `master_caption` | `TEXT` | Yes | `NULL` | Teks pesan utama |
| `master_hashtags` | `JSONB` | Yes | `'[]'` | Daftar tagar global pos |
| `status` | `VARCHAR(32)` | No | `'draft'` | `draft`, `pending_approval`, `revision_required`, `approved`, `scheduled`, `publishing`, `published`, `failed`, `cancelled` |
| `scheduled_at` | `TIMESTAMPTZ` | Yes | `NULL` | Jadwal target penerbitan |
| `published_at` | `TIMESTAMPTZ` | Yes | `NULL` | Waktu riil saat status terbit final |
| `created_at` | `TIMESTAMPTZ` | No | `NOW()` | Timestamp |
| `updated_at` | `TIMESTAMPTZ` | No | `NOW()` | Timestamp |

- **Indexes:**
  - `INDEX idx_posts_co_brand_status (company_id, brand_id, status)`
  - `INDEX idx_posts_co_scheduled (company_id, scheduled_at)`
  - `INDEX idx_posts_status_scheduled (status, scheduled_at)`

---

#### 16. `content_variants` (Variasi Konten per Platform)
| Kolom | Tipe Data | Nullable | Default | Keterangan |
|---|---|---|---|---|
| `id` | `UUID` | No | `gen_random_uuid()` | Primary Key |
| `post_id` | `UUID` | No | - | FK -> `content_posts.id` ON DELETE CASCADE |
| `platform_id` | `UUID` | No | - | FK -> `social_platforms.id` |
| `platform_caption` | `TEXT` | Yes | `NULL` | Caption khusus platform ini |
| `platform_hashtags`| `JSONB` | Yes | `'[]'` | Tagar khusus platform ini |
| `platform_specific_metadata`| `JSONB` | Yes | `'{}'` | Pengaturan khusus (misal: first comment IG, title YouTube, sound TikTok) |
| `updated_at` | `TIMESTAMPTZ` | No | `NOW()` | Timestamp |

- **Indexes:** `UNIQUE (post_id, platform_id)`

---

#### 17. `content_post_media` (Relasi Many-to-Many Post & Media)
| Kolom | Tipe Data | Nullable | Default | Keterangan |
|---|---|---|---|---|
| `id` | `UUID` | No | `gen_random_uuid()` | Primary Key |
| `post_id` | `UUID` | No | - | FK -> `content_posts.id` ON DELETE CASCADE |
| `media_asset_id` | `UUID` | No | - | FK -> `media_assets.id` ON DELETE RESTRICT |
| `display_order` | `INTEGER` | No | `0` | Urutan penataan gambar (carousel) |

- **Indexes:** `INDEX idx_post_media_order (post_id, display_order)`

---

#### 18. `content_templates`, `content_categories` & `content_tags`
- `content_templates`: `id` (`UUID` PK), `company_id` (`UUID` FK), `brand_id` (`UUID` FK), `title`, `template_body` (`TEXT`), `category_id` (`UUID` FK).
- `content_categories`: `id` (`UUID` PK), `company_id` (`UUID` FK), `name`, `slug`.
- `content_tags`: `id` (`UUID` PK), `company_id` (`UUID` FK), `name`, `slug`.

---

#### 19. `approval_workflows`, `approval_steps`, `content_approvals`, `approval_histories`
##### `approval_workflows`:
- `id` (`UUID` PK), `company_id` (`UUID` FK), `brand_id` (`UUID` FK), `name`, `is_active` (`BOOLEAN`).
##### `approval_steps`:
- `id` (`UUID` PK), `workflow_id` (`UUID` FK), `step_order` (`INT`), `required_role_id` (`UUID` FK), `step_name` (`VARCHAR`).
##### `content_approvals`:
- `id` (`UUID` PK), `post_id` (`UUID` FK UNIQUE), `current_step_id` (`UUID` FK), `reviewer_user_id` (`UUID` FK), `approval_status` (`pending`, `approved`, `revision_requested`, `rejected`), `revision_notes` (`TEXT`), `reviewed_at`.
##### `approval_histories`:
- `id` (`UUID` PK), `content_approval_id` (`UUID` FK), `actor_user_id` (`UUID` FK), `action` (`submitted`, `approved`, `revision_requested`, `rejected`), `comments` (`TEXT`), `created_at`.

---

### DOMAIN 5: PUBLISHING ENGINE

#### 20. `publishing_jobs` (Eksekusi Antrean Per-Platform)
| Kolom | Tipe Data | Nullable | Default | Keterangan |
|---|---|---|---|---|
| `id` | `UUID` | No | `gen_random_uuid()` | Primary Key |
| `company_id` | `UUID` | No | - | FK -> `companies.id` ON DELETE CASCADE |
| `post_id` | `UUID` | No | - | FK -> `content_posts.id` ON DELETE CASCADE |
| `social_account_id` | `UUID` | No | - | FK -> `social_accounts.id` ON DELETE CASCADE |
| `queue_name` | `VARCHAR(64)` | No | - | `queue:publish-instagram`, `queue:publish-tiktok`, dll. |
| `idempotency_key` | `VARCHAR(128)` | No | - | Hash SHA-256 pencegah double-post |
| `attempt_count` | `INTEGER` | No | `0` | Jumlah percobaan eksekusi |
| `scheduled_at` | `TIMESTAMPTZ` | No | - | Waktu eksekusi yang direncanakan |
| `started_at` | `TIMESTAMPTZ` | Yes | `NULL` | Waktu worker mulai mengeksekusi |
| `completed_at` | `TIMESTAMPTZ` | Yes | `NULL` | Waktu selesai berhasil/gagal |
| `status` | `VARCHAR(32)` | No | `'queued'` | `queued`, `processing`, `success`, `failed`, `cancelled` |

- **Indexes:**
  - `UNIQUE (idempotency_key)`
  - `INDEX idx_pub_jobs_co_status (company_id, status)`
  - `INDEX idx_pub_jobs_queue_sched (queue_name, status, scheduled_at)`

---

#### 21. `publishing_logs` & `publishing_results`
##### `publishing_logs`:
| Kolom | Tipe Data | Nullable | Default | Keterangan |
|---|---|---|---|---|
| `id` | `UUID` | No | `gen_random_uuid()` | Primary Key |
| `publishing_job_id`| `UUID` | No | - | FK -> `publishing_jobs.id` ON DELETE CASCADE |
| `level` | `VARCHAR(16)` | No | `'info'` | `info`, `warning`, `error` |
| `message` | `TEXT` | No | - | Pesan ringkasan log |
| `raw_request_payload`| `JSONB` | Yes | `NULL` | Payload JSON yang dikirim ke API media sosial |
| `raw_response_payload`| `JSONB`| Yes | `NULL` | Respon mentah JSON dari API media sosial |
| `created_at` | `TIMESTAMPTZ` | No | `NOW()` | Timestamp pencatatan |

##### `publishing_results`:
| Kolom | Tipe Data | Nullable | Default | Keterangan |
|---|---|---|---|---|
| `id` | `UUID` | No | `gen_random_uuid()` | Primary Key |
| `publishing_job_id`| `UUID` | No | - | FK -> `publishing_jobs.id` ON DELETE CASCADE |
| `platform_post_id` | `VARCHAR(255)` | No | - | ID postingan resmi dari platform |
| `external_post_url`| `VARCHAR(1024)`| Yes | `NULL` | Tautan publik langsung ke konten terbit |
| `performance_metrics`| `JSONB` | Yes | `'{}'` | Snapshot metrik awal (likes, views) |
| `published_at` | `TIMESTAMPTZ` | No | `NOW()` | Timestamp terbit |

---

### DOMAIN 6: AI CONTENT STUDIO

#### 22. `ai_providers`, `ai_models`, `ai_prompts`
##### `ai_providers`:
- `id` (`UUID` PK), `name` (`VARCHAR` UNIQUE: `gemini`, `openai`), `api_base_url` (`VARCHAR`), `is_active` (`BOOLEAN`), `created_at`.
##### `ai_models`:
- `id` (`UUID` PK), `provider_id` (`UUID` FK), `model_code` (`VARCHAR` UNIQUE: `gemini-1.5-flash`, `gpt-4o-mini`), `display_name`, `token_credit_ratio` (`INT`), `is_active` (`BOOLEAN`).
##### `ai_prompts`:
- `id` (`UUID` PK), `feature_key` (`VARCHAR` UNIQUE: `caption_generator`, `hashtag_generator`, `script_generator`), `title`, `system_prompt_template` (`TEXT`), `user_prompt_template` (`TEXT`), `updated_at`.

---

#### 23. `ai_credits` & `ai_usage_logs`
##### `ai_credits` (Saldo Kredit Tenant Terisolasi):
| Kolom | Tipe Data | Nullable | Default | Keterangan |
|---|---|---|---|---|
| `id` | `UUID` | No | `gen_random_uuid()` | Primary Key |
| `company_id` | `UUID` | No | - | FK -> `companies.id` ON DELETE CASCADE |
| `credit_balance` | `BIGINT` | No | `10000` | Sisa kredit token AI aktif |
| `total_used_credits`| `BIGINT` | No | `0` | Total kumulatif kredit terpakai |
| `updated_at` | `TIMESTAMPTZ` | No | `NOW()` | Timestamp pembaruan |

- **Indexes:** `UNIQUE (company_id)`

##### `ai_usage_logs`:
| Kolom | Tipe Data | Nullable | Default | Keterangan |
|---|---|---|---|---|
| `id` | `UUID` | No | `gen_random_uuid()` | Primary Key |
| `company_id` | `UUID` | No | - | FK -> `companies.id` ON DELETE CASCADE |
| `user_id` | `UUID` | No | - | FK -> `users.id` |
| `model_id` | `UUID` | No | - | FK -> `ai_models.id` |
| `prompt_id` | `UUID` | No | - | FK -> `ai_prompts.id` |
| `prompt_tokens` | `INTEGER` | No | `0` | Jumlah token input |
| `completion_tokens`| `INTEGER` | No | `0` | Jumlah token output |
| `credits_deducted` | `INTEGER` | No | `0` | Nilai kredit yang dipotong |
| `created_at` | `TIMESTAMPTZ` | No | `NOW()` | Timestamp |

- **Indexes:** `INDEX idx_ai_usage_co_date (company_id, created_at)`

---

### DOMAIN 7: SUBSCRIPTION, QUOTA & BILLING

#### 24. `plans` & `plan_features`
##### `plans`:
| Kolom | Tipe Data | Nullable | Default | Keterangan |
|---|---|---|---|---|
| `id` | `UUID` | No | `gen_random_uuid()` | Primary Key |
| `code` | `VARCHAR(32)` | No | - | `free`, `starter`, `pro`, `business`, `enterprise` |
| `name` | `VARCHAR(64)` | No | - | Nama tampilan paket |
| `price_monthly` | `NUMERIC(15,2)`| No | `0.00` | Harga langganan bulanan |
| `price_yearly` | `NUMERIC(15,2)`| No | `0.00` | Harga langganan tahunan |
| `max_brands` | `INTEGER` | No | `1` | Kuota maksimal brand |
| `max_social_accounts`| `INTEGER` | No | `3` | Kuota maksimal akun media sosial |
| `max_team_members` | `INTEGER` | No | `1` | Kuota maksimal anggota tim |
| `storage_limit_bytes`| `BIGINT` | No | `1073741824` | Kuota storage (1 GB default free) |
| `monthly_ai_credits` | `INTEGER` | No | `5000` | Kuota bulanan kredit AI |
| `is_active` | `BOOLEAN` | No | `true` | Status penawaran paket |

- **Indexes:** `UNIQUE (code)`

##### `plan_features`:
- `id` (`UUID` PK), `plan_id` (`UUID` FK), `feature_key` (`VARCHAR`), `feature_value` (`VARCHAR`).

---

#### 25. `subscriptions`, `invoices`, `payments`
##### `subscriptions`:
- `id` (`UUID` PK), `company_id` (`UUID` FK), `plan_id` (`UUID` FK), `billing_cycle` (`monthly`/`yearly`), `status` (`trialing`, `active`, `past_due`, `cancelled`), `current_period_starts_at`, `current_period_ends_at`, `cancelled_at`.
- **Indexes:** `INDEX idx_subs_company (company_id, status)`

##### `invoices`:
- `id` (`UUID` PK), `company_id` (`UUID` FK), `subscription_id` (`UUID` FK), `invoice_number` (`VARCHAR` UNIQUE), `amount` (`NUMERIC(15,2)`), `tax_amount` (`NUMERIC(15,2)`), `currency` (`VARCHAR(3)` default `'IDR'`), `status` (`draft`, `pending`, `paid`, `void`, `failed`), `due_date`, `paid_at`, `pdf_url`.
- **Indexes:** `INDEX idx_inv_company (company_id, status)`

##### `payments`:
- `id` (`UUID` PK), `invoice_id` (`UUID` FK), `gateway_name` (`midtrans`/`xendit`/`stripe`), `payment_method` (`qris`, `credit_card`, `bank_transfer`), `external_transaction_id` (`VARCHAR` UNIQUE), `amount` (`NUMERIC(15,2)`), `status` (`pending`, `settlement`, `deny`, `expire`, `cancel`), `raw_gateway_response` (`JSONB`), `completed_at`.

---

#### 26. `usage_quotas` & `usage_logs`
##### `usage_quotas` (Snapshot Real-Time Pemakaian Tenant):
| Kolom | Tipe Data | Nullable | Default | Keterangan |
|---|---|---|---|---|
| `id` | `UUID` | No | `gen_random_uuid()` | Primary Key |
| `company_id` | `UUID` | No | - | FK -> `companies.id` ON DELETE CASCADE |
| `used_brands` | `INTEGER` | No | `0` | Jumlah brand aktif |
| `used_social_accounts`| `INTEGER` | No | `0` | Jumlah akun media sosial terhubung |
| `used_team_members` | `INTEGER` | No | `1` | Jumlah anggota tim aktif |
| `used_storage_bytes` | `BIGINT` | No | `0` | Total kapasitas penyimpanan terpakai |
| `used_monthly_posts` | `INTEGER` | No | `0` | Total konten terpublikasi bulan berjalan |
| `reset_at` | `TIMESTAMPTZ` | No | `NOW()` | Waktu reset kuota bulanan |

- **Indexes:** `UNIQUE (company_id)`

##### `usage_logs`:
- `id` (`UUID` PK), `company_id` (`UUID` FK), `metric_type` (`storage`, `social_account`, `post`), `change_delta` (`BIGINT`), `reason` (`VARCHAR`), `created_at`.

---

### DOMAIN 8: NOTIFICATION, SUPPORT, CMS & AUDIT

#### 27. `notifications` & `notification_preferences`
##### `notifications`:
- `id` (`UUID` PK), `user_id` (`UUID` FK), `type` (`VARCHAR`), `title` (`VARCHAR`), `message` (`TEXT`), `action_data` (`JSONB`), `read_at` (`TIMESTAMPTZ` NULLable), `created_at`.
- **Indexes:** `INDEX idx_notif_user_unread (user_id, read_at)`

##### `notification_preferences`:
- `id` (`UUID` PK), `user_id` (`UUID` FK), `event_key` (`VARCHAR`), `in_app_enabled` (`BOOLEAN`), `email_enabled` (`BOOLEAN`), `telegram_enabled` (`BOOLEAN`), `UNIQUE (user_id, event_key)`.

---

#### 28. `support_tickets` & `support_replies`
##### `support_tickets`:
- `id` (`UUID` PK), `company_id` (`UUID` FK), `user_id` (`UUID` FK), `ticket_number` (`VARCHAR(32)` UNIQUE), `subject` (`VARCHAR`), `priority` (`low`, `medium`, `high`, `urgent`), `status` (`open`, `in_progress`, `waiting_customer`, `resolved`, `closed`), `created_at`, `resolved_at`.
##### `support_replies`:
- `id` (`UUID` PK), `ticket_id` (`UUID` FK), `author_user_id` (`UUID` FK), `is_staff_reply` (`BOOLEAN`), `message` (`TEXT`), `attachment_urls` (`JSONB`), `created_at`.

---

#### 29. `knowledge_articles`, `cms_pages`, `cms_sections`, `blog_posts`
##### `knowledge_articles`:
- `id` (`UUID` PK), `title`, `slug` (`VARCHAR` UNIQUE), `category`, `content` (`TEXT`), `is_published` (`BOOLEAN`), `updated_at`.
##### `cms_pages`:
- `id` (`UUID` PK), `title`, `slug` (`VARCHAR` UNIQUE), `seo_metadata` (`JSONB`), `is_published` (`BOOLEAN`).
##### `cms_sections`:
- `id` (`UUID` PK), `page_id` (`UUID` FK), `section_key` (`VARCHAR`), `content_payload` (`JSONB`), `display_order` (`INT`).
##### `blog_posts`:
- `id` (`UUID` PK), `author_user_id` (`UUID` FK), `title`, `slug` (`VARCHAR` UNIQUE), `summary` (`TEXT`), `content` (`TEXT`), `featured_image_url`, `tags` (`JSONB`), `seo_metadata` (`JSONB`), `is_published` (`BOOLEAN`), `published_at`.

---

#### 30. `audit_logs`, `security_logs`, `system_settings`, `feature_flags`
##### `audit_logs`:
| Kolom | Tipe Data | Nullable | Default | Keterangan |
|---|---|---|---|---|
| `id` | `UUID` | No | `gen_random_uuid()` | Primary Key |
| `company_id` | `UUID` | Yes | `NULL` | FK -> `companies.id` (NULL jika aksi Super Admin global) |
| `actor_user_id` | `UUID` | Yes | `NULL` | FK -> `users.id` |
| `action` | `VARCHAR(64)` | No | - | `create`, `update`, `delete`, `approve`, `export` |
| `target_entity` | `VARCHAR(64)` | No | - | Nama tabel target (misal: `brands`, `plans`) |
| `target_id` | `UUID` | Yes | `NULL` | ID entitas yang dimanipulasi |
| `old_values` | `JSONB` | Yes | `NULL` | Data sebelum perubahan |
| `new_values` | `JSONB` | Yes | `NULL` | Data setelah perubahan |
| `ip_address` | `VARCHAR(45)` | Yes | `NULL` | IP address klien |
| `created_at` | `TIMESTAMPTZ` | No | `NOW()` | Timestamp aksi |

- **Indexes:** `INDEX idx_audit_co_created (company_id, created_at)`

##### `security_logs`:
- `id` (`UUID` PK), `ip_address`, `user_id` (`UUID` NULLable), `event_type` (`failed_login`, `rate_limit_exceeded`, `unauthorized_tenant_access`), `severity` (`low`, `medium`, `high`, `critical`), `payload` (`JSONB`), `created_at`.

##### `system_settings`:
- `id` (`UUID` PK), `key` (`VARCHAR` UNIQUE), `value` (`JSONB`), `description` (`TEXT`), `updated_at`.

##### `feature_flags`:
- `id` (`UUID` PK), `name` (`VARCHAR` UNIQUE), `description` (`TEXT`), `is_globally_enabled` (`BOOLEAN`), `enabled_company_ids` (`JSONB`), `updated_at`.
