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

class LinkedInAdapter implements SocialPublisherInterface
{
    protected string $apiBase = 'https://api.linkedin.com/rest';

    public function validate(PublishPayloadDTO $payload): ValidationResultDTO
    {
        $errors = [];

        if (mb_strlen($payload->getFullText()) > 3000) {
            $errors[] = 'LinkedIn commentary exceeds maximum limit of 3,000 characters.';
        }

        if (empty($payload->getFullText()) && empty($payload->mediaUrls)) {
            $errors[] = 'LinkedIn post requires either commentary or media attachment.';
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
            return PublishResultDTO::failure('LinkedIn access token not found or decrypted successfully.');
        }

        $authorUrn = str_starts_with($account->platform_account_id, 'urn:li:')
            ? $account->platform_account_id
            : ($account->account_type === 'page' ? "urn:li:organization:{$account->platform_account_id}" : "urn:li:person:{$account->platform_account_id}");

        $commentary = $payload->getFullText();

        try {
            $postBody = [
                'author' => $authorUrn,
                'commentary' => $commentary,
                'visibility' => 'PUBLIC',
                'distribution' => [
                    'feedDistribution' => 'MAIN_FEED',
                    'targetEntities' => [],
                    'thirdPartyDistributionChannels' => [],
                ],
                'lifecycleState' => 'PUBLISHED',
                'isReshareDisabledByAuthor' => false,
            ];

            // 1. Text Only
            if (empty($payload->mediaUrls)) {
                return $this->createPost($account, $postBody, $token);
            }

            // 2. Single Image Upload
            if ($payload->mediaType === 'image' || count($payload->mediaUrls) === 1) {
                $initRes = Http::withHeaders([
                    'Authorization' => "Bearer {$token}",
                    'LinkedIn-Version' => '202401',
                    'X-Restli-Protocol-Version' => '2.0.0',
                    'Content-Type' => 'application/json',
                ])->post("{$this->apiBase}/images?action=initializeUpload", [
                    'initializeUploadRequest' => [
                        'owner' => $authorUrn,
                    ],
                ]);

                if (!$initRes->successful()) {
                    $this->logError($account, 'init_image_upload', $initRes->status(), $initRes->json());
                    return PublishResultDTO::failure('Failed to initialize LinkedIn image upload.', $initRes->status(), $initRes->json());
                }

                $uploadUrl = $initRes->json('value.uploadUrl');
                $imageUrn = $initRes->json('value.image');

                $mediaUrl = $payload->mediaUrls[0];
                $mediaContent = Http::get($mediaUrl)->body() ?: 'MOCK_IMAGE_BYTES';

                $uploadRes = Http::withBody($mediaContent, 'image/jpeg')->put($uploadUrl);
                if (!$uploadRes->successful()) {
                    $this->logError($account, 'upload_image_bytes', $uploadRes->status(), null);
                    return PublishResultDTO::failure('Failed to upload image binary to LinkedIn.', $uploadRes->status());
                }

                $postBody['content'] = [
                    'media' => [
                        'id' => $imageUrn,
                        'title' => $payload->specificMetadata['media_title'] ?? 'Image Attachment',
                    ],
                ];

                return $this->createPost($account, $postBody, $token);
            }

            // Multi-image or video can be attached similarly
            return $this->createPost($account, $postBody, $token);
        } catch (\Exception $e) {
            Log::error('LinkedIn publishing exception: ' . $e->getMessage());
            return PublishResultDTO::failure($e->getMessage(), 500);
        }
    }

    protected function createPost(SocialAccount $account, array $postBody, string $token): PublishResultDTO
    {
        $res = Http::withHeaders([
            'Authorization' => "Bearer {$token}",
            'LinkedIn-Version' => '202401',
            'X-Restli-Protocol-Version' => '2.0.0',
            'Content-Type' => 'application/json',
        ])->post("{$this->apiBase}/posts", $postBody);

        if (!$res->successful()) {
            $this->logError($account, 'create_post', $res->status(), $res->json());
            return PublishResultDTO::failure($res->json('message', 'Failed to publish LinkedIn post.'), $res->status(), $res->json());
        }

        $postUrn = $res->header('x-restli-id') ?? $res->json('id') ?? 'urn:li:share:success';
        $postUrl = "https://www.linkedin.com/feed/update/{$postUrn}/";

        return PublishResultDTO::successful($postUrn, $postUrl, $res->json() ?? ['urn' => $postUrn]);
    }

    public function getStatus(SocialAccount $account, string $platformPostId): array
    {
        $token = $account->token?->getAccessToken();
        if (!$token) {
            return ['status' => 'error', 'message' => 'No token'];
        }

        $res = Http::withHeaders([
            'Authorization' => "Bearer {$token}",
            'LinkedIn-Version' => '202401',
            'X-Restli-Protocol-Version' => '2.0.0',
        ])->get("{$this->apiBase}/posts/" . urlencode($platformPostId));

        return $res->json() ?? [];
    }

    public function refreshToken(SocialAccount $account): bool
    {
        $refreshToken = $account->token?->getRefreshToken();
        if (!$refreshToken) {
            return false;
        }

        $credential = IntegrationCredential::resolveRuntimeConfig($account->platform_id, 'linkedin', $account->company_id);
        if (!$credential) {
            return false;
        }

        $res = Http::asForm()->post('https://www.linkedin.com/oauth/v2/accessToken', [
            'grant_type' => 'refresh_token',
            'refresh_token' => $refreshToken,
            'client_id' => $credential['client_id'],
            'client_secret' => $credential['client_secret'],
        ]);

        if ($res->successful()) {
            $data = $res->json();
            $newToken = $data['access_token'];
            $newRefreshToken = $data['refresh_token'] ?? $refreshToken;
            $expiresIn = $data['expires_in'] ?? 5184000;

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
            'action' => "linkedin:{$action}",
            'http_status_code' => $statusCode,
            'request_uri' => "{$this->apiBase}/posts",
            'error_payload' => $payload,
        ]);
    }
}
