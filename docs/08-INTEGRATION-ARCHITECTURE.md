# SOCIAL & AI INTEGRATION ARCHITECTURE
## Proyek: AwakAi — AI-Powered Multi-Tenant Social Media Management SaaS
**Versi Dokumen:** 1.0.0  
**Status:** Phase 0B Blueprint  
**Tanggal:** 2026-11-19  

---

## 1. INTEGRASI MEDIA SOSIAL (SOCIAL MEDIA INTEGRATION ENGINE)

Arsitektur integrasi media sosial AwakAi dirancang mengikuti pola **Adapter Pattern** dengan kontrak antarmuka seragam `SocialPublisherInterface`. Seluruh adapter platform mengisolasi SDK dan payload spesifik dari domain inti aplikasi.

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
        +validate(PublishPayloadDTO payload) ValidationResultDTO
        +publish(SocialAccount account, PublishPayloadDTO payload) PublishResultDTO
        +getStatus(SocialAccount account, string platformPostId) array
        +refreshToken(SocialAccount account) bool
        -createMediaContainer()
        -publishContainer()
    }

    class FacebookAdapter {
        +validate(PublishPayloadDTO payload) ValidationResultDTO
        +publish(SocialAccount account, PublishPayloadDTO payload) PublishResultDTO
        +getStatus(SocialAccount account, string platformPostId) array
        +refreshToken(SocialAccount account) bool
        -getPageAccessToken()
    }

    class YouTubeAdapter {
        +validate(PublishPayloadDTO payload) ValidationResultDTO
        +publish(SocialAccount account, PublishPayloadDTO payload) PublishResultDTO
        +getStatus(SocialAccount account, string platformPostId) array
        +refreshToken(SocialAccount account) bool
        -resumableUpload()
    }

    class TikTokAdapter {
        +validate(PublishPayloadDTO payload) ValidationResultDTO
        +publish(SocialAccount account, PublishPayloadDTO payload) PublishResultDTO
        +getStatus(SocialAccount account, string platformPostId) array
        +refreshToken(SocialAccount account) bool
        -initVideoUpload()
        -pollPublishStatus()
    }

    class LinkedInAdapter {
        +validate(PublishPayloadDTO payload) ValidationResultDTO
        +publish(SocialAccount account, PublishPayloadDTO payload) PublishResultDTO
        +getStatus(SocialAccount account, string platformPostId) array
        +refreshToken(SocialAccount account) bool
        -registerUpload()
        -createPost()
    }

    class TelegramAdapter {
        +validate(PublishPayloadDTO payload) ValidationResultDTO
        +publish(SocialAccount account, PublishPayloadDTO payload) PublishResultDTO
        +getStatus(SocialAccount account, string platformPostId) array
        +refreshToken(SocialAccount account) bool
        -sendMediaGroup()
    }

    SocialPublisherInterface <|.. InstagramAdapter
    SocialPublisherInterface <|.. FacebookAdapter
    SocialPublisherInterface <|.. YouTubeAdapter
    SocialPublisherInterface <|.. TikTokAdapter
    SocialPublisherInterface <|.. LinkedInAdapter
    SocialPublisherInterface <|.. TelegramAdapter
```

---

### 1.1 Kontrak Interface Inti (`SocialPublisherInterface`)
```php
<?php

namespace App\Modules\Publishing\Contracts;

use App\Modules\Publishing\DTOs\PublishPayloadDTO;
use App\Modules\Publishing\DTOs\PublishResultDTO;
use App\Modules\Publishing\DTOs\ValidationResultDTO;
use App\Modules\Social\Models\SocialAccount;

interface SocialPublisherInterface
{
    /**
     * Memvalidasi kepatuhan konten & media terhadap aturan platform sebelum antrean.
     */
    public function validate(PublishPayloadDTO $payload): ValidationResultDTO;

    /**
     * Mengeksekusi penerbitan konten ke API platform resmi.
     */
    public function publish(SocialAccount $account, PublishPayloadDTO $payload): PublishResultDTO;

    /**
     * Mengambil status penerbitan atau metrik awal postingan dari platform.
     */
    public function getStatus(SocialAccount $account, string $platformPostId): array;

    /**
     * Memperbarui access token akun menggunakan refresh token jika mendekati kedaluwarsa.
     */
    public function refreshToken(SocialAccount $account): bool;
}
```

---

### 1.2 Rincian Implementasi 6 Platform Adapters

#### 1. InstagramAdapter (Meta Graph API v19.0+)
- **Prasyarat Akun:** Instagram Business atau Creator Account yang terhubung ke Facebook Page.
- **Scopes Wajib:** `instagram_basic`, `instagram_content_publish`, `pages_show_list`, `pages_read_engagement`.
- **Alur Publikasi (Container-Based Publishing):**
  1. *Single Image/Video/Reel:* Kirim `POST /{ig-user-id}/media` dengan parameter `image_url` atau `video_url` (Reels: `media_type=REELS`), `caption`. Meta mengembalikan `creation_id` (container).
  2. *Status Check:* Polling `GET /{creation_id}?fields=status_code` hingga mengembalikan `FINISHED`.
  3. *Publish Container:* Kirim `POST /{ig-user-id}/media_publish` dengan `creation_id`. Meta mengembalikan `id` resmi postingan.
  4. *Carousel:* Buat container untuk setiap slide (`is_carousel_item=true`), lalu buat container master dengan parameter `children=[id1, id2, ...]`, kemudian publikasikan.
- **Siklus Token:** Mengonversi short-lived user token menjadi *Long-Lived Access Token* (aktif 60 hari) via `GET /oauth/access_token?grant_type=fb_exchange_token`.

#### 2. FacebookAdapter (Meta Graph API v19.0+)
- **Prasyarat Akun:** Facebook Page (bukan akun profil pribadi).
- **Scopes Wajib:** `pages_manage_posts`, `pages_read_engagement`, `pages_show_list`.
- **Alur Publikasi:**
  1. Ambil Page Access Token permanen dari `GET /{page-id}?fields=access_token`.
  2. *Teks/Link:* `POST /{page-id}/feed` dengan `message` dan `link`.
  3. *Foto Tunggal/Multi:* `POST /{page-id}/photos` dengan `url` dan `published=false`, lalu satukan di `/feed` dengan `attached_media`.
  4. *Video:* `POST /{page-id}/videos` menggunakan direct video upload API.

#### 3. YouTubeAdapter (Google YouTube Data API v3)
- **Prasyarat Akun:** Channel YouTube aktif yang terhubung via Google OAuth 2.0.
- **Scopes Wajib:** `https://www.googleapis.com/auth/youtube.upload`, `https://www.googleapis.com/auth/youtube.readonly`.
- **Alur Publikasi (Resumable Upload Protocol):**
  1. Inisiasi session upload: `POST https://www.googleapis.com/upload/youtube/v3/videos?uploadType=resumable&part=snippet,status`.
  2. Payload JSON inisiasi berisi `title`, `description`, `tags`, `categoryId`, dan `privacyStatus` (`public`, `unlisted`, `private`).
  3. Google merespons dengan header `Location: <upload_url>`.
  4. Upload byte stream file video ke `<upload_url>`.
  5. *YouTube Shorts Detection:* Video dengan rasio vertikal 9:16 dan durasi di bawah 60 detik secara otomatis dikelompokkan oleh YouTube sebagai Shorts jika ditambahkan tagar `#Shorts` pada judul/deskripsi.

#### 4. TikTokAdapter (TikTok Content Posting API v2)
- **Prasyarat Akun:** Akun TikTok Bisnis atau Personal yang disetujui OAuth.
- **Scopes Wajib:** `video.upload`, `video.publish`.
- **Alur Publikasi (Direct Post):**
  1. Inisiasi upload video: `POST https://open.tiktokapis.com/v2/post/publish/video/init/` dengan metadata video (`post_info`: `title`, `privacy_level`, `disable_duet`, `disable_comment`).
  2. TikTok merespons dengan `publish_id` dan `upload_url`.
  3. Upload binary video stream ke `upload_url` menggunakan HTTP PUT chunked upload.
  4. Polling status berkala ke `POST https://open.tiktokapis.com/v2/post/publish/status/fetch/` dengan `publish_id` hingga status menjadi `SUCCESS`.

#### 5. LinkedInAdapter (LinkedIn Community Management & Posts API)
- **Prasyarat Akun:** Halaman Perusahaan (*Organization/Company Page*) atau Profil Member (*Member Share*).
- **Scopes Wajib:** `w_organization_social`, `r_organization_social`, `w_member_social`.
- **Alur Publikasi:**
  1. *Inisialisasi Upload Media:* Kirim `POST https://api.linkedin.com/rest/images?action=initializeUpload` (atau `/rest/videos`). LinkedIn memberikan `uploadUrl` dan URN `image` (misal: `urn:li:image:D5E...`).
  2. *Upload Binary:* Kirim PUT request berisi file biner ke `uploadUrl`.
  3. *Create Post:* Kirim `POST https://api.linkedin.com/rest/posts` dengan URN author (`urn:li:organization:12345`), `commentary`, dan lampiran URN media.

#### 6. TelegramAdapter (Telegram Bot API)
- **Prasyarat Akun:** Bot Telegram yang dibuat via `@BotFather` dan ditambahkan sebagai Administrator di Channel / Supergroup target.
- **Kredensial:** Bot Token (misal: `123456789:ABCdefGHIjklMNO...`).
- **Alur Publikasi:**
  - *Teks:* `POST https://api.telegram.org/bot<token>/sendMessage` dengan `chat_id`, `text`, dan `parse_mode: "HTML"`.
  - *Foto:* `POST https://api.telegram.org/bot<token>/sendPhoto` dengan `photo` (URL/File) dan `caption`.
  - *Video:* `POST https://api.telegram.org/bot<token>/sendVideo` dengan `video`, `duration`, `width`, `height`, dan `supports_streaming: true`.
  - *Carousel (Multi-Media):* `POST https://api.telegram.org/bot<token>/sendMediaGroup` dengan array objek media.

---

## 2. MULTI-PROVIDER AI CONTENT STUDIO ARCHITECTURE

Modul AI mengimplementasikan pola **Multi-Provider Strategy** dengan abstraksi `AIProviderInterface`.

```mermaid
graph TD
    Client["AI Studio Request (Caption/Idea/Script)"] --> Service["AIGenerationService"]
    Service --> Context["BrandVoiceContextBuilder"]
    BrandDB[(Brand Guidelines & Voice)] --> Context
    Context --> AugmentedPrompt["Engineered System & User Prompts"]
    
    AugmentedPrompt --> Factory["AIProviderFactory"]
    Factory -->|Provider: Gemini| Gemini["GeminiAIAdapter"]
    Factory -->|Provider: OpenAI| OpenAI["OpenAIAdapter"]
    
    Gemini --> GeminiAPI["Google Gemini API (1.5 Flash / 2.0 Flash / Pro)"]
    OpenAI --> OpenAIAPI["OpenAI API (GPT-4o / GPT-4o-mini)"]
    
    GeminiAPI --> Metering["AICreditMeteringService"]
    OpenAIAPI --> Metering
    Metering --> DeductCredit["Atomic PostgreSQL Balance Deduction"]
    Metering --> Response["Structured JSON Output to Client"]
```

### 2.1 Kontrak Interface AI (`AIProviderInterface`)
```php
<?php

namespace App\Modules\AI\Contracts;

use App\Modules\AI\DTOs\AIPromptPayloadDTO;
use App\Modules\AI\DTOs\AITextResultDTO;
use App\Modules\AI\DTOs\AIImageResultDTO;
use App\Modules\AI\DTOs\AIImagePayloadDTO;

interface AIProviderInterface
{
    /**
     * Menghasilkan teks terstruktur (caption, hashtag, script, dll).
     */
    public function generateText(AIPromptPayloadDTO $payload): AITextResultDTO;

    /**
     * Menghasilkan gambar / ilustrasi AI jika provider mendukung model image.
     */
    public function generateImage(AIImagePayloadDTO $payload): AIImageResultDTO;

    /**
     * Menghitung nilai pemotongan kredit sistem berdasarkan token yang digunakan.
     */
    public function calculateCost(int $promptTokens, int $completionTokens, string $model): int;
}
```

### 2.2 Brand Voice Context Injection Engine
Sistem menyusun *System Prompt* secara dinamis sebelum pemanggilan API ke LLM untuk memastikan konten yang dihasilkan patuh pada identitas brand:

```text
======================================================================
SYSTEM INSTRUCTION: AWAKAI BRAND-CONTEXT ENGINE
======================================================================
Anda adalah Content Strategist dan Copywriter profesional kelas dunia untuk Brand berikut:
- Nama Brand: {brand_name}
- Tone of Voice: {brand_voice} (Contoh: Percaya diri, edukatif, bersahabat, tanpa jargon rumit)
- Target Audiens: {target_audience} (Contoh: Pelaku UMKM usia 25-45 tahun di Indonesia)
- Panduan Gaya Penulisan: {writing_rules}
- Kata/Frasa yang DILARANG: {prohibited_words}
- Bahasa Output: {language_code} (Default: Bahasa Indonesia modern dan natural)

ATURAN STRUKTUR OUTPUT:
Keluarkan hasil HANYA dalam format valid JSON yang mematuhi skema yang diminta, tanpa teks pengantar atau penutup markdown tambahan.
======================================================================
```

### 2.3 Mekanisme Pemotongan Kredit Atomik (Atomic Credit Metering)
Untuk mencegah eksploitasi dan konsumsi ganda (*race conditions*):
```php
DB::transaction(function () use ($companyId, $creditsNeeded, $usageLogData) {
    // Kunci baris saldo untuk update atomik
    $credit = AiCredit::where('company_id', $companyId)->lockForUpdate()->firstOrFail();

    if ($credit->credit_balance < $creditsNeeded) {
        throw new InsufficientAiCreditsException("Saldo kredit AI tidak mencukupi.");
    }

    $credit->credit_balance -= $creditsNeeded;
    $credit->total_used_credits += $creditsNeeded;
    $credit->save();

    AiUsageLog::create(array_merge($usageLogData, [
        'company_id' => $companyId,
        'credits_deducted' => $creditsNeeded,
    ]));
});
```

---

## 3. PAYMENT GATEWAY ABSTRACTION

Sistem mengadopsi pola abstraksi `PaymentGatewayInterface` untuk menangani transaksi penagihan langganan SaaS.

```mermaid
classDiagram
    class PaymentGatewayInterface {
        <<interface>>
        +createTransaction(Invoice $invoice): PaymentResponseDTO
        +handleWebhook(array $payload, array $headers): WebhookResultDTO
        +cancelSubscription(Subscription $subscription): bool
    }

    class MidtransAdapter {
        +createTransaction(Invoice $invoice): PaymentResponseDTO
        +handleWebhook(array $payload, array $headers): WebhookResultDTO
        +cancelSubscription(Subscription $subscription): bool
        -verifySignature(string $orderId, string $statusCode, string $grossAmount, string $signature)
    }

    class XenditAdapter {
        +createTransaction(Invoice $invoice): PaymentResponseDTO
        +handleWebhook(array $payload, array $headers): WebhookResultDTO
        +cancelSubscription(Subscription $subscription): bool
        -verifyWebhookToken(string $token)
    }

    class StripeAdapter {
        +createTransaction(Invoice $invoice): PaymentResponseDTO
        +handleWebhook(array $payload, array $headers): WebhookResultDTO
        +cancelSubscription(Subscription $subscription): bool
        -verifyWebhookSignature(string $payload, string $sigHeader, string $secret)
    }

    PaymentGatewayInterface <|.. MidtransAdapter
    PaymentGatewayInterface <|.. XenditAdapter
    PaymentGatewayInterface <|.. StripeAdapter
```

### 3.1 Penanganan Webhook Kriptografis
Setiap callback webhook diverifikasi tanda tangan digitalnya:
- **Midtrans:** `SHA512(order_id + status_code + gross_amount + ServerKey) == signature_key`.
- **Xendit:** Verifikasi token header `x-callback-token`.
- **Stripe:** Verifikasi HMAC signature header `Stripe-Signature` dengan webhook secret.
- **Idempotensi Webhook:** Setiap event webhook mencatat ID transaksi unik. Jika transaksi sudah berstatus `paid` di tabel `invoices`, webhook duplikat diabaikan dengan respons HTTP 200.
