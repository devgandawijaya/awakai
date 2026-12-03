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

class XAdapter implements SocialPublisherInterface
{
    protected string $apiBase = 'https://api.twitter.com/2';

    public function validate(PublishPayloadDTO $payload): ValidationResultDTO
    {
        $errors = [];
        $fullText = $payload->getFullText();

        if (empty(trim($fullText)) && empty($payload->mediaUrls)) {
            $errors[] = 'X post requires text content or media.';
        }

        if (mb_strlen($fullText) > 280) {
            $errors[] = 'X standard post exceeds maximum limit of 280 characters.';
        }

        if (count($payload->mediaUrls) > 4) {
            $errors[] = 'X allows up to 4 media attachments per post.';
        }

        return empty($errors) ? ValidationResultDTO::valid() : ValidationResultDTO::invalid($errors);
    }

    public function publish(SocialAccount $account, PublishPayloadDTO $payload): PublishResultDTO
    {
        $token = $account->token?->getAccessToken();
        if (!$token) {
            return PublishResultDTO::failure('X access token not found or could not be decrypted.');
        }

        $body = ['text' => $payload->getFullText()];

        if (!empty($payload->specificMetadata['media_ids'])) {
            $body['media'] = ['media_ids' => $payload->specificMetadata['media_ids']];
        } elseif (!empty($payload->mediaUrls)) {
            $uploadedMediaIds = $this->uploadMediaUrls($token, array_slice($payload->mediaUrls, 0, 4));
            if (!empty($uploadedMediaIds)) {
                $body['media'] = ['media_ids' => $uploadedMediaIds];
            }
        }

        try {
            $res = Http::withToken($token)->post("{$this->apiBase}/tweets", $body);

            if (!$res->successful()) {
                $this->logError($account, 'create_tweet', $res->status(), $res->json());
                return PublishResultDTO::failure(
                    $res->json('detail', $res->json('title', 'Failed to publish post to X.')),
                    $res->status(),
                    $res->json() ?? []
                );
            }

            $tweetId = $res->json('data.id');
            $username = $account->username ?: 'i';
            $permalink = "https://x.com/{$username}/status/{$tweetId}";

            return PublishResultDTO::successful($tweetId, $permalink, $res->json());
        } catch (\Exception $e) {
            Log::error('X publishing exception: ' . $e->getMessage());
            return PublishResultDTO::failure($e->getMessage(), 500);
        }
    }

    public function getStatus(SocialAccount $account, string $platformPostId): array
    {
        $token = $account->token?->getAccessToken();
        if (!$token) {
            return ['status' => 'error', 'message' => 'No token'];
        }

        $res = Http::withToken($token)->get("{$this->apiBase}/tweets/{$platformPostId}", [
            'tweet.fields' => 'public_metrics,non_public_metrics,organic_metrics,created_at',
        ]);

        return $res->json() ?? [];
    }

    public function refreshToken(SocialAccount $account): bool
    {
        $refreshToken = $account->token?->getRefreshToken();
        if (!$refreshToken) {
            return false;
        }

        $credential = IntegrationCredential::resolveRuntimeConfig($account->platform_id, 'x', $account->company_id);
        if (!$credential) {
            return false;
        }

        $res = Http::asForm()
            ->withBasicAuth($credential['client_id'], $credential['client_secret'])
            ->post("{$this->apiBase}/oauth2/token", [
                'refresh_token' => $refreshToken,
                'grant_type' => 'refresh_token',
            ]);

        if ($res->successful()) {
            $data = $res->json();
            $account->token->setAccessToken($data['access_token']);
            if (!empty($data['refresh_token'])) {
                $account->token->setRefreshToken($data['refresh_token']);
            }
            $account->token->token_expires_at = Carbon::now()->addSeconds($data['expires_in'] ?? 7200);
            $account->token->last_refreshed_at = Carbon::now();
            $account->token->save();
            $account->update(['connection_status' => 'connected']);
            return true;
        }

        $account->update(['connection_status' => 'expired']);
        return false;
    }

    protected function uploadMediaUrls(string $token, array $urls): array
    {
        $mediaIds = [];
        foreach ($urls as $url) {
            try {
                $download = Http::timeout(20)->get($url);
                if (!$download->successful()) {
                    continue;
                }
                $upload = Http::withToken($token)
                    ->attach('media', $download->body(), basename(parse_url($url, PHP_URL_PATH) ?: 'media.jpg'))
                    ->post('https://upload.twitter.com/1.1/media/upload.json');

                if ($upload->successful() && ($mediaId = $upload->json('media_id_string'))) {
                    $mediaIds[] = (string) $mediaId;
                }
            } catch (\Throwable $e) {
                Log::warning('X media upload skipped: ' . $e->getMessage());
            }
        }
        return $mediaIds;
    }

    protected function logError(SocialAccount $account, string $action, int $statusCode, ?array $payload): void
    {
        IntegrationLog::create([
            'social_account_id' => $account->id,
            'action' => "x:{$action}",
            'http_status_code' => $statusCode,
            'request_uri' => "{$this->apiBase}/tweets",
            'error_payload' => $payload,
        ]);
    }
}
