# ROLE-BASED ACCESS CONTROL (RBAC) & PERMISSION MATRIX
## Proyek: AwakAi — AI-Powered Multi-Tenant Social Media Management SaaS
**Versi Dokumen:** 1.0.0  
**Status:** Phase 0B Blueprint  
**Tanggal:** 2026-11-19  

---

## 1. PENDAHULUAN & ARSITEKTUR RBAC

Sistem otorisasi AwakAi dirancang dengan prinsip **Least Privilege** dan pemisahan tegas antara **System-Wide Administration** (Super Admin) dan **Tenant-Scoped Workspace** (Perusahaan).

### 1.1 Hierarki dan Karakteristik 9 Peran (Roles)

| Kode Peran | Nama Peran | Level | Deskripsi & Batas Wewenang |
|---|---|---|---|
| `super_admin` | Super Admin | System | Akses tak terbatas ke seluruh sistem, master konfigurasi global, bypass tenant scope via API khusus `/api/v1/admin/*`. |
| `company_owner` | Company Owner | Tenant | Pemilik perusahaan; akses penuh terhadap penagihan (billing), langganan paket, penghapusan perusahaan, dan manajemen tim. |
| `company_admin` | Company Admin | Tenant | Administrator operasional tenant; mengelola pengaturan perusahaan, tim, brand, dan akun sosial, tanpa wewenang transfer/hapus perusahaan. |
| `manager` | Manager | Tenant | Meninjau (*review*), menyetujui (*approve*) konten, menjadwalkan, mengeksekusi publikasi, dan menganalisis laporan performa. |
| `editor` | Editor | Tenant | Menyusun, mengedit, dan mengorganisasi konten serta aset media; tidak dapat menerbitkan konten langsung tanpa approval. |
| `content_creator` | Content Creator | Tenant | Membuat draf konten, menghasilkan variasi teks/gambar menggunakan AI Content Studio, dan mengunggah aset ke media library. |
| `publisher` | Publisher | Tenant | Menjadwalkan dan mengeksekusi publikasi hanya untuk konten yang sudah berstatus *Approved*. |
| `analyst` | Analyst | Tenant | Akses analisis performa, melihat metrik media sosial, dan mengekspor laporan PDF/Excel; akses read-only pada konten. |
| `viewer` | Viewer | Tenant | Akses lihat (*read-only*) terhadap draf konten, kalender, dan pustaka aset media; tidak memiliki hak modifikasi apa pun. |

---

## 2. DAFTAR GRANULAR PERMISSIONS PER DOMAIN

Setiap izin (*permission*) dinamai dengan format: `<domain>.<action>`.

### Domain 1: Company & Workspace (`company.*`)
- `company.view`: Melihat detail profil perusahaan dan kuota pemakaian.
- `company.update`: Memperbarui profil, logo, zona waktu, dan bahasa default perusahaan.
- `company.delete`: Menghapus entitas perusahaan secara permanen (hanya Owner).
- `company.manage_billing`: Mengubah paket langganan, mengelola kartu pembayaran, dan melihat faktur.
- `company.view_audit_logs`: Melihat riwayat aktivitas audit trail perusahaan.

### Domain 2: Team & RBAC (`team.*`)
- `team.view`: Melihat daftar anggota tim dan status undangan.
- `team.invite`: Mengirim undangan anggota tim baru via email.
- `team.update_role`: Mengubah peran (*role*) anggota tim yang ada.
- `team.remove_member`: Menghapus anggota tim dari perusahaan.

### Domain 3: Brand Management (`brand.*`)
- `brand.view`: Melihat profil brand, palet warna, dan guidelines.
- `brand.create`: Membuat entitas brand baru (bergantung kuota paket).
- `brand.update`: Memperbarui data brand, tone of voice, dan aturan penulisan AI.
- `brand.delete`: Menghapus brand beserta seluruh asosiasinya.

### Domain 4: Social Accounts & Integrasi (`social.*`)
- `social.view`: Melihat daftar akun media sosial terhubung dan status kesehatannya.
- `social.connect`: Melakukan alur OAuth 2.0 untuk menghubungkan akun media sosial baru.
- `social.reconnect`: Memperbarui token akun yang kedaluwarsa atau terputus.
- `social.disconnect`: Memutuskan koneksi akun media sosial dari brand.

### Domain 5: Media Asset Management (`media.*`)
- `media.view`: Melihat dan mencari aset gambar/video di pustaka media.
- `media.upload`: Mengunggah aset baru (memeriksa kuota penyimpanan).
- `media.process`: Menjalankan transcoding video, kompresi, dan thumbnailing.
- `media.delete`: Menghapus aset media dari storage dan database.

### Domain 6: Content Management (`content.*`)
- `content.view`: Melihat daftar konten, detail pos, dan varian platform.
- `content.create`: Membuat draf konten baru dan platform variants.
- `content.edit`: Mengubah isi caption, hashtag, dan media yang dilampirkan.
- `content.delete`: Menghapus draf konten.
- `content.submit_approval`: Mengajukan konten ke alur persetujuan.

### Domain 7: Content Approval Workflow (`approval.*`)
- `approval.view`: Melihat antrean konten yang menunggu persetujuan.
- `approval.action`: Menyetujui (*approve*), meminta revisi (*request revision*), atau menolak (*reject*) konten.
- `approval.configure_workflow`: Mengatur alur persetujuan single/multi-level per brand.

### Domain 8: Content Calendar & Publishing (`publishing.*`)
- `publishing.view_calendar`: Melihat kalender konten (bulanan, mingguan, harian).
- `publishing.reschedule`: Menggeser jadwal konten via drag-and-drop.
- `publishing.publish_now`: Menerbitkan konten yang telah di-approve secara langsung.
- `publishing.schedule`: Menjadwalkan penerbitan konten yang telah di-approve.
- `publishing.retry`: Melakukan retry manual pada publishing job yang gagal.
- `publishing.view_logs`: Melihat log teknis eksekusi API dan raw response.

### Domain 9: AI Content Studio (`ai.*`)
- `ai.generate_text`: Menggunakan AI untuk caption, hashtag, script, dan content repurposing.
- `ai.generate_image`: Menggunakan AI untuk pembuatan thumbnail dan ilustrasi.
- `ai.manage_templates`: Membuat dan mengedit prompt template perusahaan.
- `ai.view_usage`: Melihat histori penggunaan token dan saldo kredit AI.

### Domain 10: Analytics & Reporting (`analytics.*`)
- `analytics.view`: Melihat dashboard metrik performa (reach, impression, engagement).
- `analytics.export`: Mengekspor laporan analitik ke format PDF dan Excel.

### Domain 11: Support & Helpdesk (`support.*`)
- `support.create_ticket`: Membuat tiket laporan kendala baru.
- `support.view_ticket`: Melihat tiket dan membalas pesan bantuan.

---

## 3. MATRIKS PERAN VS IZIN (ROLE VS PERMISSIONS MATRIX)

Keterangan simbol:
- ✅ **ALLOWED**: Memiliki wewenang penuh menjalankan aksi.
- ❌ **DENIED**: Dilarang mengakses atau mengeksekusi aksi (HTTP 403 Forbidden).
- 🏷️ **OWN ONLY**: Hanya diizinkan pada konten/data yang dibuat oleh pengguna itu sendiri.

| Domain & Permission Key | Super Admin | Company Owner | Company Admin | Manager | Editor | Content Creator | Publisher | Analyst | Viewer |
|---|:---:|:---:|:---:|:---:|:---:|:---:|:---:|:---:|:---:|
| **COMPANY & BILLING** | | | | | | | | | |
| `company.view` | ✅ | ✅ | ✅ | ✅ | ✅ | ✅ | ✅ | ✅ | ✅ |
| `company.update` | ✅ | ✅ | ✅ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ |
| `company.delete` | ✅ | ✅ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ |
| `company.manage_billing` | ✅ | ✅ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ |
| `company.view_audit_logs` | ✅ | ✅ | ✅ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ |
| **TEAM MANAGEMENT** | | | | | | | | | |
| `team.view` | ✅ | ✅ | ✅ | ✅ | ✅ | ✅ | ✅ | ✅ | ✅ |
| `team.invite` | ✅ | ✅ | ✅ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ |
| `team.update_role` | ✅ | ✅ | ✅ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ |
| `team.remove_member` | ✅ | ✅ | ✅ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ |
| **BRAND MANAGEMENT** | | | | | | | | | |
| `brand.view` | ✅ | ✅ | ✅ | ✅ | ✅ | ✅ | ✅ | ✅ | ✅ |
| `brand.create` | ✅ | ✅ | ✅ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ |
| `brand.update` | ✅ | ✅ | ✅ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ |
| `brand.delete` | ✅ | ✅ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ |
| **SOCIAL INTEGRATION** | | | | | | | | | |
| `social.view` | ✅ | ✅ | ✅ | ✅ | ✅ | ✅ | ✅ | ✅ | ✅ |
| `social.connect` | ✅ | ✅ | ✅ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ |
| `social.reconnect` | ✅ | ✅ | ✅ | ✅ | ❌ | ❌ | ❌ | ❌ | ❌ |
| `social.disconnect` | ✅ | ✅ | ✅ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ |
| **MEDIA ASSET** | | | | | | | | | |
| `media.view` | ✅ | ✅ | ✅ | ✅ | ✅ | ✅ | ✅ | ✅ | ✅ |
| `media.upload` | ✅ | ✅ | ✅ | ✅ | ✅ | ✅ | ❌ | ❌ | ❌ |
| `media.process` | ✅ | ✅ | ✅ | ✅ | ✅ | ✅ | ❌ | ❌ | ❌ |
| `media.delete` | ✅ | ✅ | ✅ | ✅ | 🏷️ | 🏷️ | ❌ | ❌ | ❌ |
| **CONTENT MANAGEMENT** | | | | | | | | | |
| `content.view` | ✅ | ✅ | ✅ | ✅ | ✅ | ✅ | ✅ | ✅ | ✅ |
| `content.create` | ✅ | ✅ | ✅ | ✅ | ✅ | ✅ | ❌ | ❌ | ❌ |
| `content.edit` | ✅ | ✅ | ✅ | ✅ | ✅ | 🏷️ | ❌ | ❌ | ❌ |
| `content.delete` | ✅ | ✅ | ✅ | ✅ | 🏷️ | 🏷️ | ❌ | ❌ | ❌ |
| `content.submit_approval` | ✅ | ✅ | ✅ | ✅ | ✅ | ✅ | ❌ | ❌ | ❌ |
| **APPROVAL WORKFLOW** | | | | | | | | | |
| `approval.view` | ✅ | ✅ | ✅ | ✅ | ❌ | ❌ | ❌ | ❌ | ❌ |
| `approval.action` | ✅ | ✅ | ✅ | ✅ | ❌ | ❌ | ❌ | ❌ | ❌ |
| `approval.configure_workflow`| ✅ | ✅ | ✅ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ |
| **PUBLISHING & CALENDAR**| | | | | | | | | |
| `publishing.view_calendar` | ✅ | ✅ | ✅ | ✅ | ✅ | ✅ | ✅ | ✅ | ✅ |
| `publishing.reschedule` | ✅ | ✅ | ✅ | ✅ | ❌ | ❌ | ✅ | ❌ | ❌ |
| `publishing.publish_now` | ✅ | ✅ | ✅ | ✅ | ❌ | ❌ | ✅ | ❌ | ❌ |
| `publishing.schedule` | ✅ | ✅ | ✅ | ✅ | ❌ | ❌ | ✅ | ❌ | ❌ |
| `publishing.retry` | ✅ | ✅ | ✅ | ✅ | ❌ | ❌ | ✅ | ❌ | ❌ |
| `publishing.view_logs` | ✅ | ✅ | ✅ | ✅ | ❌ | ❌ | ✅ | ❌ | ❌ |
| **AI CONTENT STUDIO** | | | | | | | | | |
| `ai.generate_text` | ✅ | ✅ | ✅ | ✅ | ✅ | ✅ | ❌ | ❌ | ❌ |
| `ai.generate_image` | ✅ | ✅ | ✅ | ✅ | ✅ | ✅ | ❌ | ❌ | ❌ |
| `ai.manage_templates` | ✅ | ✅ | ✅ | ✅ | ❌ | ❌ | ❌ | ❌ | ❌ |
| `ai.view_usage` | ✅ | ✅ | ✅ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ |
| **ANALYTICS & EXPORT** | | | | | | | | | |
| `analytics.view` | ✅ | ✅ | ✅ | ✅ | ❌ | ❌ | ❌ | ✅ | ❌ |
| `analytics.export` | ✅ | ✅ | ✅ | ✅ | ❌ | ❌ | ❌ | ✅ | ❌ |
| **SUPPORT & TICKETING** | | | | | | | | | |
| `support.create_ticket` | ✅ | ✅ | ✅ | ✅ | ✅ | ✅ | ✅ | ✅ | ✅ |
| `support.view_ticket` | ✅ | ✅ | ✅ | ✅ | 🏷️ | 🏷️ | 🏷️ | 🏷️ | 🏷️ |

---

## 4. PENERAPAN DI LEVEL KODE (LARAVEL POLICY & MIDDLEWARE MAPPING)

Penegakan RBAC di backend AwakAi menerapkan **Layered Authorization Strategy**:

### 4.1 Route Middleware Level:
Memastikan pengguna memiliki token aktif dan terdaftar sebagai anggota di perusahaan yang diminta:
```php
Route::middleware(['auth:sanctum', 'tenant.context', 'can:content.create'])->group(function () {
    Route::post('/content/posts', [ContentPostController::class, 'store']);
});
```

### 4.2 Laravel Policy Level:
Policy mengevaluasi hak kepemilikan data spesifik (*data-level authorization*).
Contoh implementasi `ContentPostPolicy`:
```php
namespace App\Modules\Content\Policies;

use App\Modules\Auth\Models\User;
use App\Modules\Content\Models\ContentPost;

class ContentPostPolicy
{
    public function view(User $user, ContentPost $post): bool
    {
        return $user->hasPermission('content.view', $post->company_id);
    }

    public function update(User $user, ContentPost $post): bool
    {
        if ($user->hasRole(['company_owner', 'company_admin', 'manager'], $post->company_id)) {
            return true;
        }

        if ($user->hasRole('editor', $post->company_id)) {
            return in_array($post->status, ['draft', 'revision_required']);
        }

        if ($user->hasRole('content_creator', $post->company_id)) {
            return $post->author_user_id === $user->id && in_array($post->status, ['draft', 'revision_required']);
        }

        return false;
    }

    public function publish(User $user, ContentPost $post): bool
    {
        // Konten wajib berstatus approved sebelum diizinkan terbit
        if ($post->status !== 'approved') {
            return false;
        }

        return $user->hasPermission('publishing.publish_now', $post->company_id);
    }
}
```

### 4.3 Super Admin Bypass:
Super Admin melewati seluruh batasan tenant Policy melalui Gate `before`:
```php
Gate::before(function ($user, $ability) {
    if ($user->isSuperAdmin()) {
        return true;
    }
});
```
