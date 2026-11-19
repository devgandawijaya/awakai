# REST API SPECIFICATION
## Proyek: AwakAi — AI-Powered Multi-Tenant Social Media Management SaaS
**Versi Dokumen:** 1.0.0  
**Status:** Phase 0B Blueprint  
**Base URL:** `https://api.awakai.com/api/v1` (atau `http://localhost/api/v1` di development)  
**Format Payload:** JSON (`application/json`) / Multipart Form (`multipart/form-data`)  
**Tanggal:** 2026-11-19  

---

## 1. STANDAR & PROTOKOL REST API

### 1.1 Header Wajib
| Nama Header | Deskripsi & Nilai |
|---|---|
| `Accept` | `application/json` (Wajib untuk semua request) |
| `Content-Type` | `application/json` (atau `multipart/form-data` untuk upload aset) |
| `Authorization` | `Bearer <sanctum_personal_access_token>` |
| `X-Company-ID` | `<uuid>` ID perusahaan yang sedang aktif (Wajib untuk seluruh endpoint tenant) |

### 1.2 Skema Amplop Respons Standar (Standard JSON Envelope)

#### Respons Sukses (HTTP 200 / 201 / 202):
```json
{
  "success": true,
  "message": "Resource retrieved successfully",
  "data": { ... },
  "meta": {
    "current_page": 1,
    "per_page": 15,
    "total": 45,
    "last_page": 3
  }
}
```

#### Respons Error (HTTP 4xx / 5xx):
```json
{
  "success": false,
  "message": "The given data was invalid.",
  "error_code": "ERR_VALIDATION_FAILED",
  "errors": {
    "email": [
      "The email field is required."
    ]
  }
}
```

### 1.3 Kode Status HTTP Standar:
- `200 OK`: Permintaan berhasil dan data dikembalikan.
- `201 Created`: Entitas baru berhasil dibuat di database.
- `202 Accepted`: Permintaan diterima dan dimasukkan ke antrean asinkron (misal: transcoding media, publishing queue).
- `400 Bad Request`: Format request tidak valid.
- `401 Unauthorized`: Token bearer tidak disertakan, tidak valid, atau kedaluwarsa.
- `402 Payment Required`: Saldo kredit AI habis atau batas kuota paket langganan tercapai.
- `403 Forbidden`: Pengguna tidak memiliki izin RBAC atau tidak berhak mengakses `X-Company-ID` terkait (*tenant isolation*).
- `404 Not Found`: Sumber daya tidak ditemukan di tenant aktif.
- `422 Unprocessable Entity`: Validasi input skema FormRequest gagal.
- `429 Too Many Requests`: Pembatasan laju (*rate limit*) terlampaui.
- `500 Internal Server Error`: Kesalahan server internal tak terduga.

---

## 2. SPESIFIKASI ENDPOINT API LENGKAP

---

### DOMAIN 1: AUTHENTICATION & SECURITY SESSION

#### 1. Registrasi Akun Baru
- **Endpoint:** `POST /auth/register`
- **Auth Required:** No
- **Request Body:**
```json
{
  "name": "Budi Santoso",
  "email": "budi@perusahaan.com",
  "password": "Password123!",
  "password_confirmation": "Password123!",
  "company_name": "PT Maju Bersama Digital"
}
```
- **Response (201 Created):**
```json
{
  "success": true,
  "message": "Registration successful. Please verify your email.",
  "data": {
    "user": {
      "id": "9b1deb4d-3b7d-4bad-9bdd-2b0d7b3dcb6d",
      "name": "Budi Santoso",
      "email": "budi@perusahaan.com"
    },
    "company": {
      "id": "8a2ceb3c-2a6c-4abc-8acc-1a0c6a2dca5c",
      "name": "PT Maju Bersama Digital",
      "slug": "pt-maju-bersama-digital"
    },
    "token": "1|eyJhbGciOiJIUzI1NiIsInR5cCI6IkpXVCJ9..."
  }
}
```

#### 2. Login Pengguna
- **Endpoint:** `POST /auth/login`
- **Auth Required:** No
- **Request Body:**
```json
{
  "email": "budi@perusahaan.com",
  "password": "Password123!",
  "device_name": "Chrome on Windows"
}
```
- **Response (200 OK):**
```json
{
  "success": true,
  "message": "Login successful",
  "data": {
    "user": {
      "id": "9b1deb4d-3b7d-4bad-9bdd-2b0d7b3dcb6d",
      "name": "Budi Santoso",
      "email": "budi@perusahaan.com"
    },
    "companies": [
      {
        "id": "8a2ceb3c-2a6c-4abc-8acc-1a0c6a2dca5c",
        "name": "PT Maju Bersama Digital",
        "role": "company_owner"
      }
    ],
    "token": "2|eyJhbGciOiJIUzI1NiIsInR5cCI6IkpXVCJ9..."
  }
}
```

#### 3. Pergantian Workspace (Workspace Switching)
- **Endpoint:** `POST /auth/switch-workspace`
- **Auth Required:** Yes
- **Request Body:**
```json
{
  "company_id": "8a2ceb3c-2a6c-4abc-8acc-1a0c6a2dca5c"
}
```
- **Response (200 OK):**
```json
{
  "success": true,
  "message": "Workspace switched successfully",
  "data": {
    "active_company": {
      "id": "8a2ceb3c-2a6c-4abc-8acc-1a0c6a2dca5c",
      "name": "PT Maju Bersama Digital",
      "role": "company_owner",
      "permissions": ["content.*", "publishing.*", "ai.*", "company.*", "team.*"]
    }
  }
}
```

#### 4. Logout & Revoke Session
- **Endpoint:** `POST /auth/logout` | **Auth Required:** Yes | **Response:** `200 OK`
- **Endpoint:** `GET /auth/sessions` (Daftar sesi/perangkat aktif) | **Response:** `200 OK`
- **Endpoint:** `DELETE /auth/sessions/{id}` (Pencabutan sesi spesifik) | **Response:** `200 OK`

---

### DOMAIN 2: COMPANY & WORKSPACE QUOTA

#### 5. Get Detail Profil & Kuota Perusahaan
- **Endpoint:** `GET /company/profile`
- **Headers:** `Authorization: Bearer <token>`, `X-Company-ID: <uuid>`
- **Response (200 OK):**
```json
{
  "success": true,
  "message": "Company profile retrieved",
  "data": {
    "id": "8a2ceb3c-2a6c-4abc-8acc-1a0c6a2dca5c",
    "name": "PT Maju Bersama Digital",
    "timezone": "Asia/Jakarta",
    "default_language": "id",
    "subscription": {
      "plan_code": "pro",
      "plan_name": "AwakAi Pro Plan",
      "status": "active",
      "expires_at": "2026-12-31T23:59:59Z"
    },
    "quotas": {
      "brands": { "used": 2, "max": 5 },
      "social_accounts": { "used": 8, "max": 15 },
      "team_members": { "used": 4, "max": 10 },
      "storage_bytes": { "used": 5368709120, "max": 21474836480 },
      "ai_credits": { "balance": 48500, "monthly_allowance": 100000 }
    }
  }
}
```

---

### DOMAIN 3: TEAM & RBAC MANAGEMENT

#### 6. Undang Anggota Tim Baru
- **Endpoint:** `POST /team/invitations`
- **Headers:** `Authorization: Bearer <token>`, `X-Company-ID: <uuid>`
- **Request Body:**
```json
{
  "email": "sarah.creator@gmail.com",
  "role_name": "content_creator"
}
```
- **Response (201 Created):**
```json
{
  "success": true,
  "message": "Team invitation sent successfully via email",
  "data": {
    "invitation_id": "3c7eab1b-8d9e-4e9f-9f7a-1a2b3c4d5e6f",
    "email": "sarah.creator@gmail.com",
    "role": "content_creator",
    "expires_at": "2026-11-26T14:00:00Z"
  }
}
```

#### 7. Manajemen Tim:
- `GET /team/members`: Daftar seluruh anggota perusahaan dan peran mereka.
- `PUT /team/members/{userId}/role`: Mengubah peran anggota.
- `DELETE /team/members/{userId}`: Mengeluarkan anggota tim.

---

### DOMAIN 4: BRAND MANAGEMENT

#### 8. Membuat Brand Baru
- **Endpoint:** `POST /brands`
- **Request Body:**
```json
{
  "name": "Awak Fashion",
  "slug": "awak-fashion",
  "brand_colors": [
    { "name": "primary", "hex": "#4F46E5" },
    { "name": "accent", "hex": "#F43F5E" }
  ],
  "brand_voice": "Trendy, kasual, ramah anak muda, inspiratif",
  "default_hashtags": ["#AwakFashion", "#OOTDIndo", "#StyleUpdate"],
  "guidelines": {
    "target_audience": "Pria & wanita usia 18-35 tahun pencinta streetwear",
    "writing_rules": "Gunakan bahasa santai, sisipkan emoji relevan, akhiri dengan CTA belanja",
    "prohibited_words": ["murahan", "KW", "palsu", "diskon bohong"]
  }
}
```
- **Response (201 Created)**

---

### DOMAIN 5: MEDIA ASSET MANAGEMENT & PIPELINE

#### 9. Upload Media Asset (Gambar / Video)
- **Endpoint:** `POST /media/upload`
- **Headers:** `Content-Type: multipart/form-data`, `X-Company-ID: <uuid>`
- **Form Data:**
  - `file`: `[Binary data: video.mp4 / image.jpg]`
  - `folder_id`: `[UUID optional]`
- **Response (202 Accepted):**
```json
{
  "success": true,
  "message": "Media uploaded. Transcoding and optimization in progress.",
  "data": {
    "asset_id": "5f8a1c2d-9e3b-4a5c-8d7e-6f5a4b3c2d1e",
    "filename": "kampanye_november.mp4",
    "mime_type": "video/mp4",
    "size_bytes": 45892014,
    "file_hash_sha256": "e3b0c44298fc1c149afbf4c8996fb92427ae41e4649b934ca495991b7852b855",
    "processing_status": "processing",
    "original_url": "https://s3.awakai.com/originals/kampanye_november.mp4"
  }
}
```

#### 10. Get Detail Status Media
- **Endpoint:** `GET /media/assets/{id}`
- **Response (200 OK ketika selesai):**
```json
{
  "success": true,
  "data": {
    "asset_id": "5f8a1c2d-9e3b-4a5c-8d7e-6f5a4b3c2d1e",
    "processing_status": "ready",
    "duration_seconds": 45,
    "dimensions": { "width": 1080, "height": 1920, "aspect_ratio": "9:16" },
    "processed_url": "https://s3.awakai.com/processed/kampanye_november.mp4",
    "thumbnail_url": "https://s3.awakai.com/thumbnails/kampanye_november.jpg"
  }
}
```

---

### DOMAIN 6: CONTENT COMPOSER & PLATFORM VARIANTS

#### 11. Simpan Konten Master & Varian Spesifik Platform
- **Endpoint:** `POST /content/posts`
- **Request Body:**
```json
{
  "brand_id": "7b1a2c3d-4e5f-6a7b-8c9d-0e1f2a3b4c5d",
  "title": "Peluncuran Koleksi Streetwear Musim Dingin",
  "master_caption": "Koleksi terbaru siap temani gaya harianmu! Dapatkan sekarang sebelum kehabisan.",
  "master_hashtags": ["#NewDrop", "#Streetwear"],
  "media_asset_ids": ["5f8a1c2d-9e3b-4a5c-8d7e-6f5a4b3c2d1e"],
  "variants": [
    {
      "platform_code": "instagram",
      "caption": "Koleksi terbaru siap temani gaya harianmu! 🔥 Klik link di bio untuk order langsung ya!",
      "hashtags": ["#NewDrop", "#Streetwear", "#OOTDIndo", "#FashionUpdate"],
      "specific_metadata": {
        "share_to_feed": true,
        "first_comment": "Komentar 'MAU' untuk dapat diskon rahasia!"
      }
    },
    {
      "platform_code": "tiktok",
      "caption": "Drop baru nih guys! Mana yang paling lo suka? #fyp #streetwear",
      "hashtags": ["#fyp", "#streetwear"],
      "specific_metadata": {
        "allow_duet": true,
        "allow_stitch": true
      }
    }
  ],
  "action": "draft"
}
```
- **Response (201 Created):** Entitas pos dengan status `draft`.

#### 12. Ajukan Persetujuan Konten
- **Endpoint:** `POST /content/posts/{id}/submit-approval`
- **Response (200 OK):** Status pos berubah menjadi `pending_approval`.

#### 13. Keputusan Review Persetujuan (Manager/Approver)
- **Endpoint:** `POST /content/posts/{id}/review`
- **Request Body:**
```json
{
  "action": "approved",
  "notes": "Konten dan varian sudah sesuai guidelines. Lanjutkan publish."
}
```
*(Atau `action: "request_revision"` disertai `revision_notes`)*.

---

### DOMAIN 7: CONTENT CALENDAR & SCHEDULING

#### 14. Get Jadwal Konten Kalender
- **Endpoint:** `GET /calendar/events?start_date=2026-11-01&end_date=2026-11-30&brand_id=<uuid>`
- **Response (200 OK):** Daftar seluruh pos dengan metadata tanggal, varian, dan status.

#### 15. Drag-and-Drop Reschedule Konten
- **Endpoint:** `PATCH /calendar/posts/{id}/reschedule`
- **Request Body:**
```json
{
  "new_scheduled_at": "2026-11-25T19:30:00Z"
}
```
- **Response (200 OK)**

---

### DOMAIN 8: SOCIAL MEDIA INTEGRATION & OAUTH

#### 16. Inisiasi OAuth Media Sosial
- **Endpoint:** `GET /social/oauth/{platform}/redirect?brand_id=<uuid>`
- **Response (200 OK):**
```json
{
  "success": true,
  "data": {
    "auth_url": "https://www.facebook.com/v19.0/dialog/oauth?client_id=123456&redirect_uri=...&scope=instagram_basic,instagram_content_publish&state=encrypted_state_payload"
  }
}
```

#### 17. OAuth Callback Handler
- **Endpoint:** `GET /social/oauth/{platform}/callback?code=...&state=...`
- **Backend Flow:** Verifikasi state, tukar kode dengan token, enkripsi AES-256, simpan ke database, redirect pengguna ke dashboard dengan status `success`.

#### 18. Tes Kesehatan Koneksi Akun
- **Endpoint:** `POST /social/accounts/{id}/health-check`
- **Response (200 OK):**
```json
{
  "success": true,
  "data": {
    "account_id": "4b3c2d1e-0f9a-8b7c-6d5e-4f3a2b1c0d9e",
    "connection_status": "connected",
    "token_valid": true,
    "expires_in_days": 54
  }
}
```

---

### DOMAIN 9: SOCIAL MEDIA PUBLISHER

#### 19. Publikasi Seketika (Publish Now)
- **Endpoint:** `POST /publishing/publish-now`
- **Request Body:**
```json
{
  "post_id": "2b3c4d5e-6f7a-8b9c-0d1e-2f3a4b5c6d7e",
  "target_account_ids": [
    "4b3c2d1e-0f9a-8b7c-6d5e-4f3a2b1c0d9e",
    "7a6b5c4d-3e2f-1a0b-9c8d-7e6f5a4b3c2d"
  ]
}
```
- **Response (202 Accepted):**
```json
{
  "success": true,
  "message": "Publishing jobs queued across 2 platforms.",
  "data": {
    "post_id": "2b3c4d5e-6f7a-8b9c-0d1e-2f3a4b5c6d7e",
    "status": "publishing",
    "jobs": [
      { "job_id": "...", "platform": "instagram", "queue": "queue:publish-instagram" },
      { "job_id": "...", "platform": "tiktok", "queue": "queue:publish-tiktok" }
    ]
  }
}
```

#### 20. Retry Manual Job Gagal
- **Endpoint:** `POST /publishing/jobs/{jobId}/retry`
- **Response (202 Accepted)**

---

### DOMAIN 10: AI CONTENT STUDIO

#### 21. AI Caption Generator
- **Endpoint:** `POST /ai/generate/caption`
- **Request Body:**
```json
{
  "brand_id": "7b1a2c3d-4e5f-6a7b-8c9d-0e1f2a3b4c5d",
  "topic": "Promo flash sale 12.12 untuk koleksi jaket musim dingin",
  "tone": "Antusias dan persuasif",
  "platform": "instagram",
  "language": "id"
}
```
- **Response (200 OK):**
```json
{
  "success": true,
  "message": "AI Caption generated successfully",
  "data": {
    "captions": [
      {
        "hook": "SIAP-SIAP! Flash Sale 12.12 bakal bikin lemari kamu makin keren! ❄️🔥",
        "body": "Jaket streetwear favoritmu diskon sampai 50% hanya 24 jam! Jangan sampai kehabisan ukuran ya.",
        "call_to_action": "Tap link di bio sekarang & pasang alarm kamu!",
        "hashtags": ["#FlashSale1212", "#AwakFashion", "#StreetwearIndo"]
      }
    ],
    "credits_used": 150,
    "remaining_credits": 48350
  }
}
```

#### 22. AI Video Script Generator
- **Endpoint:** `POST /ai/generate/script`
- **Request Body:**
```json
{
  "brand_id": "7b1a2c3d-4e5f-6a7b-8c9d-0e1f2a3b4c5d",
  "target_duration_seconds": 30,
  "core_message": "3 Cara styling jaket bomber biar gak keliatan ngebosenin",
  "platform": "tiktok"
}
```
- **Response (200 OK):** Naskah video terstruktur (Detik 0-3 Hook visual & verbal, Detik 4-25 isi tips, Detik 26-30 CTA).

---

### DOMAIN 11: ANALYTICS & EXPORT

#### 23. Get Ringkasan Performa & Ekspor Laporan
- **Endpoint:** `GET /analytics/overview?period=last_30_days` (Metrik reach, impressions, engagement).
- **Endpoint:** `POST /analytics/export/pdf`
  - Mengembalikan file blob stream PDF dengan header `Content-Disposition: attachment; filename="report_november_2026.pdf"`.
- **Endpoint:** `POST /analytics/export/excel`
  - Mengembalikan file blob stream `.xlsx` dengan rekap sheet per akun sosial.

---

### DOMAIN 12: SUBSCRIPTION & BILLING

#### 24. Checkout Upgrade Paket Langganan
- **Endpoint:** `POST /billing/checkout`
- **Request Body:**
```json
{
  "plan_code": "business",
  "billing_cycle": "yearly",
  "payment_gateway": "midtrans"
}
```
- **Response (200 OK):**
```json
{
  "success": true,
  "data": {
    "invoice_number": "INV-202611-00892",
    "amount": 4800000,
    "snap_token": "midtrans-snap-token-xyz-123",
    "redirect_url": "https://app.sandbox.midtrans.com/snap/v2/vtweb/..."
  }
}
```

#### 25. Webhook Notifikasi Pembayaran (Midtrans / Xendit / Stripe)
- **Endpoint:** `POST /billing/webhook/{gateway}`
- **Auth Required:** No (Verifikasi Signature Header Kriptografis)
- **Response:** `200 OK`

---

### DOMAIN 13: SUPER ADMIN CONTROL PLANE

#### 26. Master Global Metrics & Tenant Management
- `GET /admin/kpis`: Metrik global (Total tenants, Total publications, Total revenue MRR, Total AI tokens).
- `GET /admin/companies`: Daftar seluruh tenant lintas sistem dengan filter status dan kuota.
- `PUT /admin/oauth-credentials/{platform}`: Konfigurasi Client ID & Client Secret global (terenkripsi).
- `PUT /admin/ai-providers/{provider}`: Konfigurasi default AI model, base URL, dan API Key master.
- `GET /admin/system/health`: Status konektivitas Redis, PostgreSQL, Worker Horizon, dan MinIO storage.
