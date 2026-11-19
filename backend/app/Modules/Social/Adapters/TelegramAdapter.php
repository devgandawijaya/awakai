<?php

namespace App\Modules\Social\Adapters;

use App\Modules\Publishing\Contracts\SocialPublisherInterface;
use App\Modules\Publishing\DTOs\PublishPayloadDTO;
use App\Modules\Publishing\DTOs\PublishResultDTO;
use App\Modules\Publishing\DTOs\ValidationResultDTO;
use App\Modules\Social\Models\IntegrationLog;
use App\Modules\Social\Models\SocialAccount;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class TelegramAdapter implements SocialPublisherInterface
{
    protected string $apiBase = 'https://api.telegram.org';

    public function validate(PublishPayloadDTO $payload): ValidationResultDTO
    {
        $errors = [];

        $hasMedia = !empty($payload->mediaUrls);
        $fullText = $payload->getFullText();

        if (empty($fullText) && !$hasMedia) {
            $errors[] = 'Telegram post requires either text message or media.';
        }

        if (!$hasMedia && mb_strlen($fullText) > 4096) {
            $errors[] = 'Telegram text message exceeds maximum limit of 4,096 characters.';
        }

        if ($hasMedia && mb_strlen($fullText) > 1024) {
            $errors[] = 'Telegram media caption exceeds maximum limit of 1,024 characters.';
        }

        if (!empty($errors)) {
            return ValidationResultDTO::invalid($errors);
        }

        return ValidationResultDTO::valid();
    }

    public function publish(SocialAccount $account, PublishPayloadDTO $payload): PublishResultDTO
    {
        $botToken = $account->token?->getAccessToken();
        if (!$botToken) {
            return PublishResultDTO::failure('Telegram bot token not found or decrypted successfully.');
        }

        $chatId = $account->platform_account_id;
        $caption = $payload->getFullText();
        $botUrl = "{$this->apiBase}/bot{$botToken}";

        try {
            // 1. Text Only
            if (empty($payload->mediaUrls)) {
                $res = Http::post("{$botUrl}/sendMessage", [
                    'chat_id' => $chatId,
                    'text' => $caption,
                    'parse_mode' => 'HTML',
                ]);

                return $this->handleTelegramResponse($account, $res, 'sendMessage');
            }

            // 2. Single Photo
            if ($payload->mediaType === 'image' || (count($payload->mediaUrls) === 1 && $payload->mediaType !== 'video')) {
                $res = Http::post("{$botUrl}/sendPhoto", [
                    'chat_id' => $chatId,
                    'photo' => $payload->mediaUrls[0],
                    'caption' => $caption,
                    'parse_mode' => 'HTML',
                ]);

                return $this->handleTelegramResponse($account, $res, 'sendPhoto');
            }

            // 3. Single Video
            if ($payload->mediaType === 'video' && count($payload->mediaUrls) === 1) {
                $res = Http::post("{$botUrl}/sendVideo", [
                    'chat_id' => $chatId,
                    'video' => $payload->mediaUrls[0],
                    'caption' => $caption,
                    'parse_mode' => 'HTML',
                    'supports_streaming' => true,
                ]);

                return $this->handleTelegramResponse($account, $res, 'sendVideo');
            }

            // 4. Media Group (Carousel)
            $mediaItems = [];
            foreach ($payload->mediaUrls as $idx => $mediaUrl) {
                $item = [
                    'type' => $payload->mediaType === 'video' ? 'video' : 'photo',
                    'media' => $mediaUrl,
                ];

                if ($idx === 0 && !empty($caption)) {
                    $item['caption'] = $caption;
                    $item['parse_mode'] = 'HTML';
                }

                $mediaItems[] = $item;
            }

            $res = Http::post("{$botUrl}/sendMediaGroup", [
                'chat_id' => $chatId,
                'media' => $mediaItems,
            ]);

            return $this->handleTelegramResponse($account, $res, 'sendMediaGroup');
        } catch (\Exception $e) {
            Log::error('Telegram publishing exception: ' . $e->getMessage());
            return PublishResultDTO::failure($e->getMessage(), 500);
        }
    }

    protected function handleTelegramResponse(SocialAccount $account, $response, string $action): PublishResultDTO
    {
        if (!$response->successful() || !$response->json('ok')) {
            $this->logError($account, $action, $response->status(), $response->json());
            return PublishResultDTO::failure($response->json('description', 'Telegram API returned an error.'), $response->status(), $response->json());
        }

        $result = $response->json('result');
        $messageId = is_array($result) && isset($result['message_id']) ? (string)$result['message_id'] : ((is_array($result) && isset($result[0]['message_id'])) ? (string)$result[0]['message_id'] : 'tg_ok');

        $cleanChatId = ltrim($account->platform_account_id, '@');
        $permalink = "https://t.me/{$cleanChatId}/{$messageId}";

        return PublishResultDTO::successful($messageId, $permalink, $response->json());
    }

    public function getStatus(SocialAccount $account, string $platformPostId): array
    {
        $botToken = $account->token?->getAccessToken();
        if (!$botToken) {
            return ['status' => 'error', 'message' => 'No token'];
        }

        // Telegram Bot API does not provide a direct getMessage endpoint for arbitrary channels, but we can verify bot chat member permissions
        $res = Http::post("{$this->apiBase}/bot{$botToken}/getChatMember", [
            'chat_id' => $account->platform_account_id,
            'user_id' => $botToken ? explode(':', $botToken)[0] : 0,
        ]);

        return $res->json() ?? [];
    }

    public function refreshToken(SocialAccount $account): bool
    {
        $botToken = $account->token?->getAccessToken();
        if (!$botToken) {
            return false;
        }

        // Test if bot token is still valid via getMe
        $res = Http::get("{$this->apiBase}/bot{$botToken}/getMe");
        if ($res->successful() && $res->json('ok')) {
            $account->update(['connection_status' => 'connected']);
            return true;
        }

        $account->update(['connection_status' => 'revoked']);
        return false;
    }

    protected function logError(SocialAccount $account, string $action, int $statusCode, ?array $payload): void
    {
        IntegrationLog::create([
            'social_account_id' => $account->id,
            'action' => "telegram:{$action}",
            'http_status_code' => $statusCode,
            'request_uri' => "{$this->apiBase}/bot<token>/{$action}",
            'error_payload' => $payload,
        ]);
    }
}
