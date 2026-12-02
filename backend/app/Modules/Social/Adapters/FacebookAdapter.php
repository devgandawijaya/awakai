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

class FacebookAdapter implements SocialPublisherInterface
{
    protected string $graphApiBase = 'https://graph.facebook.com/v19.0';

    public function validate(PublishPayloadDTO $payload): ValidationResultDTO
    {
        $errors = [];

        if (mb_strlen($payload->getFullText()) > 63206) {
            $errors[] = 'Facebook message exceeds maximum limit of 63,206 characters.';
        }

        if (empty($payload->getFullText()) && empty($payload->mediaUrls)) {
            $errors[] = 'Facebook post requires either text message or media.';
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
            return PublishResultDTO::failure('Page access token not found or decrypted successfully.');
        }

        $pageId = $account->platform_account_id;
        $message = $payload->getFullText();

        try {
            // 1. Text Only
            if (empty($payload->mediaUrls)) {
                $res = Http::post("{$this->graphApiBase}/{$pageId}/feed", [
                    'message' => $message,
                    'access_token' => $token,
                ]);

                if (!$res->successful()) {
                    $this->logError($account, 'publish_feed_text', $res->status(), $res->json());
                    return PublishResultDTO::failure($res->json('error.message', 'Failed to publish Facebook post.'), $res->status(), $res->json());
                }

                $postId = $res->json('id');
                return PublishResultDTO::successful($postId, "https://facebook.com/{$postId}", $res->json());
            }

            // 2. Video Post
            if ($payload->mediaType === 'video') {
                $videoUrl = $payload->mediaUrls[0];
                $res = Http::post("{$this->graphApiBase}/{$pageId}/videos", [
                    'file_url' => $videoUrl,
                    'description' => $message,
                    'title' => $payload->specificMetadata['video_title'] ?? null,
                    'access_token' => $token,
                ]);

                if (!$res->successful()) {
                    $this->logError($account, 'publish_video', $res->status(), $res->json());
                    return PublishResultDTO::failure($res->json('error.message', 'Failed to publish Facebook video.'), $res->status(), $res->json());
                }

                $videoId = $res->json('id');
                return PublishResultDTO::successful($videoId, "https://facebook.com/{$videoId}", $res->json());
            }

            // 3. Single Photo
            if (count($payload->mediaUrls) === 1) {
                $photoUrl = $payload->mediaUrls[0];
                $res = Http::post("{$this->graphApiBase}/{$pageId}/photos", [
                    'url' => $photoUrl,
                    'message' => $message,
                    'access_token' => $token,
                ]);

                if (!$res->successful()) {
                    $this->logError($account, 'publish_single_photo', $res->status(), $res->json());
                    return PublishResultDTO::failure($res->json('error.message', 'Failed to publish Facebook photo.'), $res->status(), $res->json());
                }

                $photoId = $res->json('id') ?? $res->json('post_id');
                return PublishResultDTO::successful($photoId, "https://facebook.com/{$photoId}", $res->json());
            }

            // 4. Multi-Photo Post
            $attachedMedia = [];
            foreach ($payload->mediaUrls as $photoUrl) {
                $uploadRes = Http::post("{$this->graphApiBase}/{$pageId}/photos", [
                    'url' => $photoUrl,
                    'published' => 'false',
                    'access_token' => $token,
                ]);

                if (!$uploadRes->successful()) {
                    $this->logError($account, 'upload_unpublished_photo', $uploadRes->status(), $uploadRes->json());
                    return PublishResultDTO::failure($uploadRes->json('error.message', 'Failed to upload photo for multi-photo post.'), $uploadRes->status(), $uploadRes->json());
                }

                $attachedMedia[] = ['media_fbid' => $uploadRes->json('id')];
            }

            $feedRes = Http::post("{$this->graphApiBase}/{$pageId}/feed", [
                'message' => $message,
                'attached_media' => $attachedMedia,
                'access_token' => $token,
            ]);

            if (!$feedRes->successful()) {
                $this->logError($account, 'publish_multi_photo_feed', $feedRes->status(), $feedRes->json());
                return PublishResultDTO::failure($feedRes->json('error.message', 'Failed to publish multi-photo post.'), $feedRes->status(), $feedRes->json());
            }

            $postId = $feedRes->json('id');
            return PublishResultDTO::successful($postId, "https://facebook.com/{$postId}", $feedRes->json());
        } catch (\Exception $e) {
            Log::error('Facebook publishing exception: ' . $e->getMessage());
            return PublishResultDTO::failure($e->getMessage(), 500);
        }
    }

    public function getStatus(SocialAccount $account, string $platformPostId): array
    {
        $token = $account->token?->getAccessToken();
        if (!$token) {
            return ['status' => 'error', 'message' => 'No token'];
        }

        $res = Http::get("{$this->graphApiBase}/{$platformPostId}", [
            'fields' => 'id,shares,reactions.summary(total_count),comments.summary(total_count)',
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

        $credential = IntegrationCredential::resolveRuntimeConfig($account->platform_id, 'facebook', $account->company_id);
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
            $expiresIn = $data['expires_in'] ?? 5184000;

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
            'action' => "facebook:{$action}",
            'http_status_code' => $statusCode,
            'request_uri' => "{$this->graphApiBase}/{$account->platform_account_id}",
            'error_payload' => $payload,
        ]);
    }
}
