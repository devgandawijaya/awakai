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

class PinterestAdapter implements SocialPublisherInterface
{
    protected string $apiBase = 'https://api.pinterest.com/v5';

    public function validate(PublishPayloadDTO $payload): ValidationResultDTO
    {
        $errors = [];

        if (empty($payload->mediaUrls)) {
            $errors[] = 'Pinterest requires an image or video URL to create a Pin.';
        }

        if (mb_strlen($payload->getFullText()) > 500) {
            $errors[] = 'Pinterest Pin description exceeds maximum limit of 500 characters.';
        }

        $pinTitle = $payload->specificMetadata['title'] ?? null;
        if (!empty($pinTitle) && mb_strlen($pinTitle) > 100) {
            $errors[] = 'Pinterest Pin title exceeds maximum limit of 100 characters.';
        }

        return empty($errors) ? ValidationResultDTO::valid() : ValidationResultDTO::invalid($errors);
    }

    public function publish(SocialAccount $account, PublishPayloadDTO $payload): PublishResultDTO
    {
        $token = $account->token?->getAccessToken();
        if (!$token) {
            return PublishResultDTO::failure('Pinterest access token not found or could not be decrypted.');
        }

        $boardId = $payload->specificMetadata['board_id']
            ?? ($account->meta_data['default_board_id'] ?? null);

        if (empty($boardId)) {
            return PublishResultDTO::failure('Pinterest requires a target board_id in post metadata or account settings.');
        }

        $mediaUrl = $payload->mediaUrls[0] ?? null;
        if (empty($mediaUrl)) {
            return PublishResultDTO::failure('Pinterest requires a public image URL.');
        }

        $pinTitle = $payload->specificMetadata['title'] ?? 'AwakAi Pin';
        $body = [
            'board_id' => $boardId,
            'title' => mb_substr($pinTitle, 0, 100),
            'description' => mb_substr($payload->getFullText(), 0, 500),
            'media_source' => [
                'source_type' => 'image_url',
                'url' => $mediaUrl,
            ],
        ];

        if (!empty($payload->specificMetadata['link'])) {
            $body['link'] = $payload->specificMetadata['link'];
        }

        try {
            $res = Http::withToken($token)->post("{$this->apiBase}/pins", $body);

            if (!$res->successful()) {
                $this->logError($account, 'create_pin', $res->status(), $res->json());
                return PublishResultDTO::failure(
                    $res->json('message', 'Failed to publish Pin to Pinterest.'),
                    $res->status(),
                    $res->json() ?? []
                );
            }

            $pinId = $res->json('id');
            $permalink = "https://www.pinterest.com/pin/{$pinId}/";

            return PublishResultDTO::successful($pinId, $permalink, $res->json());
        } catch (\Exception $e) {
            Log::error('Pinterest publishing exception: ' . $e->getMessage());
            return PublishResultDTO::failure($e->getMessage(), 500);
        }
    }

    public function getStatus(SocialAccount $account, string $platformPostId): array
    {
        $token = $account->token?->getAccessToken();
        if (!$token) {
            return ['status' => 'error', 'message' => 'No token'];
        }

        $end = Carbon::now()->toDateString();
        $start = Carbon::now()->subDays(30)->toDateString();

        $res = Http::withToken($token)->get("{$this->apiBase}/pins/{$platformPostId}/analytics", [
            'start_date' => $start,
            'end_date' => $end,
            'metric_types' => 'IMPRESSION,SAVE,PIN_CLICK,OUTBOUND_CLICK',
        ]);

        return $res->json() ?? [];
    }

    public function refreshToken(SocialAccount $account): bool
    {
        $refreshToken = $account->token?->getRefreshToken();
        if (!$refreshToken) {
            return false;
        }

        $credential = IntegrationCredential::resolveRuntimeConfig($account->platform_id, 'pinterest', $account->company_id);
        if (!$credential) {
            return false;
        }

        $res = Http::asForm()
            ->withBasicAuth($credential['client_id'], $credential['client_secret'])
            ->post("{$this->apiBase}/oauth/token", [
                'grant_type' => 'refresh_token',
                'refresh_token' => $refreshToken,
            ]);

        if ($res->successful()) {
            $data = $res->json();
            $account->token->setAccessToken($data['access_token']);
            if (!empty($data['refresh_token'])) {
                $account->token->setRefreshToken($data['refresh_token']);
            }
            $account->token->token_expires_at = Carbon::now()->addSeconds($data['expires_in'] ?? 2592000);
            $account->token->last_refreshed_at = Carbon::now();
            $account->token->save();
            $account->update(['connection_status' => 'connected']);
            return true;
        }

        $account->update(['connection_status' => 'expired']);
        return false;
    }

    /**
     * Fetch user's Pinterest boards via Pinterest v5 API.
     */
    public function listBoards(SocialAccount $account): array
    {
        $token = $account->token?->getAccessToken();
        if (!$token) {
            return [];
        }

        try {
            $res = Http::withToken($token)->get("{$this->apiBase}/boards", [
                'page_size' => 50,
            ]);

            if (!$res->successful()) {
                return [];
            }

            return collect($res->json('items', []))->map(fn ($b) => [
                'id' => $b['id'] ?? '',
                'name' => $b['name'] ?? 'Untitled Board',
                'privacy' => $b['privacy'] ?? 'PUBLIC',
            ])->filter(fn ($b) => $b['id'] !== '')->values()->all();
        } catch (\Throwable) {
            return [];
        }
    }

    protected function logError(SocialAccount $account, string $action, int $statusCode, ?array $payload): void
    {
        IntegrationLog::create([
            'social_account_id' => $account->id,
            'action' => "pinterest:{$action}",
            'http_status_code' => $statusCode,
            'request_uri' => "{$this->apiBase}/pins",
            'error_payload' => $payload,
        ]);
    }
}
