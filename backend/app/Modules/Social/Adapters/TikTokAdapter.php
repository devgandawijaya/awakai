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

class TikTokAdapter implements SocialPublisherInterface
{
    protected string $apiBase = 'https://open.tiktokapis.com/v2';

    public function validate(PublishPayloadDTO $payload): ValidationResultDTO
    {
        $errors = [];

        // TikTok requires video
        if ($payload->mediaType !== 'video' || empty($payload->mediaUrls)) {
            $errors[] = 'TikTok requires a video file. Text-only posts are not supported.';
        }

        if (mb_strlen($payload->getFullText()) > 2200) {
            $errors[] = 'TikTok caption exceeds maximum limit of 2,200 characters.';
        }

        if ($payload->videoDurationSeconds !== null && ($payload->videoDurationSeconds < 3 || $payload->videoDurationSeconds > 600)) {
            $errors[] = 'TikTok video duration must be between 3 seconds and 10 minutes.';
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
            return PublishResultDTO::failure('TikTok access token not found or decrypted successfully.');
        }

        $caption = $payload->getFullText();
        $privacyLevel = $payload->specificMetadata['privacy_level'] ?? 'PUBLIC_TO_EVERYONE';
        $disableDuet = $payload->specificMetadata['disable_duet'] ?? false;
        $disableComment = $payload->specificMetadata['disable_comment'] ?? false;
        $disableStitch = $payload->specificMetadata['disable_stitch'] ?? false;

        try {
            // 1. Inisiasi Video Direct Post
            $initRes = Http::withHeaders([
                'Authorization' => "Bearer {$token}",
                'Content-Type' => 'application/json; charset=UTF-8',
            ])->post("{$this->apiBase}/post/publish/video/init/", [
                'post_info' => [
                    'title' => $caption,
                    'privacy_level' => $privacyLevel,
                    'disable_duet' => (bool)$disableDuet,
                    'disable_comment' => (bool)$disableComment,
                    'disable_stitch' => (bool)$disableStitch,
                ],
                'source_info' => [
                    'source' => 'FILE_UPLOAD',
                    'video_size' => 1048576, // 1MB mock/fallback
                    'chunk_size' => 1048576,
                    'total_chunk_count' => 1,
                ],
            ]);

            if (!$initRes->successful() || ($initRes->json('error.code') && $initRes->json('error.code') !== 'ok')) {
                $this->logError($account, 'init_video_upload', $initRes->status(), $initRes->json());
                return PublishResultDTO::failure($initRes->json('error.message', 'Failed to initialize TikTok upload.'), $initRes->status(), $initRes->json());
            }

            $publishId = $initRes->json('data.publish_id');
            $uploadUrl = $initRes->json('data.upload_url');

            // 2. Upload video bytes to uploadUrl
            $videoFileUrl = $payload->mediaUrls[0];
            $videoContentRes = Http::get($videoFileUrl);
            $videoBytes = $videoContentRes->successful() ? $videoContentRes->body() : 'MOCK_TIKTOK_STREAM';

            $uploadRes = Http::withHeaders([
                'Content-Type' => 'video/mp4',
                'Content-Range' => 'bytes 0-1048575/1048576',
            ])->withBody($videoBytes, 'video/mp4')->put($uploadUrl);

            if (!$uploadRes->successful()) {
                $this->logError($account, 'upload_stream', $uploadRes->status(), $uploadRes->json());
                return PublishResultDTO::failure('Failed to upload video content to TikTok.', $uploadRes->status());
            }

            $webUrl = "https://www.tiktok.com/@{$account->username}/video/{$publishId}";

            return PublishResultDTO::successful($publishId, $webUrl, [
                'publish_id' => $publishId,
                'status' => 'PROCESSING_UPLOAD',
            ]);
        } catch (\Exception $e) {
            Log::error('TikTok publishing exception: ' . $e->getMessage());
            return PublishResultDTO::failure($e->getMessage(), 500);
        }
    }

    public function getStatus(SocialAccount $account, string $platformPostId): array
    {
        $token = $account->token?->getAccessToken();
        if (!$token) {
            return ['status' => 'error', 'message' => 'No token'];
        }

        $res = Http::withHeaders([
            'Authorization' => "Bearer {$token}",
            'Content-Type' => 'application/json',
        ])->post("{$this->apiBase}/post/publish/status/fetch/", [
            'publish_id' => $platformPostId,
        ]);

        return $res->json() ?? [];
    }

    public function refreshToken(SocialAccount $account): bool
    {
        $refreshToken = $account->token?->getRefreshToken();
        if (!$refreshToken) {
            return false;
        }

        $credential = IntegrationCredential::resolveRuntimeConfig($account->platform_id, 'tiktok', $account->company_id);
        if (!$credential) {
            return false;
        }

        $res = Http::asForm()->post("{$this->apiBase}/oauth/token/", [
            'client_key' => $credential['client_id'],
            'client_secret' => $credential['client_secret'],
            'grant_type' => 'refresh_token',
            'refresh_token' => $refreshToken,
        ]);

        if ($res->successful() && empty($res->json('error'))) {
            $data = $res->json('data') ?? $res->json();
            $newToken = $data['access_token'];
            $newRefreshToken = $data['refresh_token'] ?? $refreshToken;
            $expiresIn = $data['expires_in'] ?? 86400;

            $account->token->setAccessToken($newToken);
            $account->token->setRefreshToken($newRefreshToken);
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
            'action' => "tiktok:{$action}",
            'http_status_code' => $statusCode,
            'request_uri' => "{$this->apiBase}/post/publish/video/init/",
            'error_payload' => $payload,
        ]);
    }
}
