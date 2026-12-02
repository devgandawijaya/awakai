<?php

namespace App\Modules\Social\Adapters;

use App\Modules\Publishing\Contracts\SocialPublisherInterface;
use App\Modules\Publishing\DTOs\PublishPayloadDTO;
use App\Modules\Publishing\DTOs\PublishResultDTO;
use App\Modules\Publishing\DTOs\ValidationResultDTO;
use App\Modules\Social\Models\IntegrationCredential;
use App\Modules\Social\Models\IntegrationLog;
use App\Modules\Social\Models\SocialAccount;
use Carbon\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class InstagramAdapter implements SocialPublisherInterface
{
    protected string $graphApiBase = 'https://graph.facebook.com/v19.0';

    public function validate(PublishPayloadDTO $payload): ValidationResultDTO
    {
        $errors = [];

        // Instagram requires media (cannot publish text only)
        if (empty($payload->mediaUrls) && $payload->mediaType === 'text') {
            $errors[] = 'Instagram requires at least one image or video. Text-only posts are not supported.';
        }

        // Caption length <= 2200
        if (mb_strlen($payload->getFullText()) > 2200) {
            $errors[] = 'Instagram caption exceeds maximum limit of 2,200 characters.';
        }

        // Maximum 30 hashtags
        if (count($payload->hashtags) > 30) {
            $errors[] = 'Instagram allows a maximum of 30 hashtags per post.';
        }

        // Carousel items <= 10
        if ($payload->mediaType === 'carousel' && count($payload->mediaUrls) > 10) {
            $errors[] = 'Instagram carousel cannot exceed 10 media items.';
        }

        if (!empty($errors)) {
            return ValidationResultDTO::invalid($errors);
        }

        return ValidationResultDTO::valid();
    }

    public function publish(SocialAccount $account, PublishPayloadDTO $payload): PublishResultDTO
    {
        $token = $account->token?->getAccessToken();
        if (!$token) {
            return PublishResultDTO::failure('Access token not found or decrypted successfully.');
        }

        $igUserId = $account->platform_account_id;
        $caption = $payload->getFullText();

        try {
            // 1. Single Image
            if ($payload->mediaType === 'image' || (count($payload->mediaUrls) === 1 && $payload->mediaType !== 'video')) {
                $imageUrl = $payload->mediaUrls[0];
                $containerRes = Http::post("{$this->graphApiBase}/{$igUserId}/media", [
                    'image_url' => $imageUrl,
                    'caption' => $caption,
                    'access_token' => $token,
                ]);

                if (!$containerRes->successful()) {
                    $this->logError($account, 'create_container', $containerRes->status(), $containerRes->json());
                    return PublishResultDTO::failure($containerRes->json('error.message', 'Failed to create Instagram container.'), $containerRes->status(), $containerRes->json());
                }

                $creationId = $containerRes->json('id');
                return $this->publishContainer($account, $igUserId, $creationId, $token);
            }

            // 2. Video / Reels
            if ($payload->mediaType === 'video') {
                $videoUrl = $payload->mediaUrls[0];
                $containerRes = Http::post("{$this->graphApiBase}/{$igUserId}/media", [
                    'media_type' => 'REELS',
                    'video_url' => $videoUrl,
                    'caption' => $caption,
                    'access_token' => $token,
                ]);

                if (!$containerRes->successful()) {
                    $this->logError($account, 'create_video_container', $containerRes->status(), $containerRes->json());
                    return PublishResultDTO::failure($containerRes->json('error.message', 'Failed to create Instagram video container.'), $containerRes->status(), $containerRes->json());
                }

                $creationId = $containerRes->json('id');
                return $this->publishContainer($account, $igUserId, $creationId, $token);
            }

            // 3. Carousel (Multi-Media)
            if ($payload->mediaType === 'carousel' || count($payload->mediaUrls) > 1) {
                $childrenIds = [];
                foreach ($payload->mediaUrls as $mediaUrl) {
                    $childRes = Http::post("{$this->graphApiBase}/{$igUserId}/media", [
                        'image_url' => $mediaUrl,
                        'is_carousel_item' => 'true',
                        'access_token' => $token,
                    ]);

                    if (!$childRes->successful()) {
                        $this->logError($account, 'create_carousel_item', $childRes->status(), $childRes->json());
                        return PublishResultDTO::failure($childRes->json('error.message', 'Failed to create carousel item.'), $childRes->status(), $childRes->json());
                    }

                    $childrenIds[] = $childRes->json('id');
                }

                // Master carousel container
                $masterRes = Http::post("{$this->graphApiBase}/{$igUserId}/media", [
                    'media_type' => 'CAROUSEL',
                    'children' => implode(',', $childrenIds),
                    'caption' => $caption,
                    'access_token' => $token,
                ]);

                if (!$masterRes->successful()) {
                    $this->logError($account, 'create_carousel_master', $masterRes->status(), $masterRes->json());
                    return PublishResultDTO::failure($masterRes->json('error.message', 'Failed to create carousel container.'), $masterRes->status(), $masterRes->json());
                }

                $creationId = $masterRes->json('id');
                return $this->publishContainer($account, $igUserId, $creationId, $token);
            }

            return PublishResultDTO::failure('Unsupported media configuration for Instagram.');
        } catch (\Exception $e) {
            Log::error('Instagram publishing exception: ' . $e->getMessage());
            return PublishResultDTO::failure($e->getMessage(), 500);
        }
    }

    protected function publishContainer(SocialAccount $account, string $igUserId, string $creationId, string $token): PublishResultDTO
    {
        $publishRes = Http::post("{$this->graphApiBase}/{$igUserId}/media_publish", [
            'creation_id' => $creationId,
            'access_token' => $token,
        ]);

        if (!$publishRes->successful()) {
            $this->logError($account, 'media_publish', $publishRes->status(), $publishRes->json());
            return PublishResultDTO::failure($publishRes->json('error.message', 'Failed to publish media container.'), $publishRes->status(), $publishRes->json());
        }

        $publishedId = $publishRes->json('id');
        $permalink = "https://www.instagram.com/p/{$publishedId}/";

        return PublishResultDTO::successful($publishedId, $permalink, $publishRes->json());
    }

    public function getStatus(SocialAccount $account, string $platformPostId): array
    {
        $token = $account->token?->getAccessToken();
        if (!$token) {
            return ['status' => 'error', 'message' => 'No token'];
        }

        $res = Http::get("{$this->graphApiBase}/{$platformPostId}", [
            'fields' => 'id,like_count,comments_count,media_type,permalink',
            'access_token' => $token,
        ]);

        return $res->json() ?? [];
    }

    public function refreshToken(SocialAccount $account): bool
    {
        $currentToken = $account->token?->getAccessToken();
        if (!$currentToken) {
            return false;
        }

        $credential = IntegrationCredential::resolveRuntimeConfig($account->platform_id, 'instagram', $account->company_id);
        if (!$credential) {
            return false;
        }

        $res = Http::get("{$this->graphApiBase}/oauth/access_token", [
            'grant_type' => 'fb_exchange_token',
            'client_id' => $credential['client_id'],
            'client_secret' => $credential['client_secret'],
            'fb_exchange_token' => $currentToken,
        ]);

        if ($res->successful()) {
            $data = $res->json();
            $newToken = $data['access_token'];
            $expiresIn = $data['expires_in'] ?? 5184000; // default 60 days in seconds

            $account->token->setAccessToken($newToken);
            $account->token->token_expires_at = Carbon::now()->addSeconds($expiresIn);
            $account->token->last_refreshed_at = Carbon::now();
            $account->token->save();

            $account->update(['connection_status' => 'connected']);
            return true;
        }

        $account->update(['connection_status' => 'expired']);
        return false;
    }

    protected function logError(SocialAccount $account, string $action, int $statusCode, ?array $payload): void
    {
        IntegrationLog::create([
            'social_account_id' => $account->id,
            'action' => "instagram:{$action}",
            'http_status_code' => $statusCode,
            'request_uri' => "{$this->graphApiBase}/{$account->platform_account_id}",
            'error_payload' => $payload,
        ]);
    }
}
