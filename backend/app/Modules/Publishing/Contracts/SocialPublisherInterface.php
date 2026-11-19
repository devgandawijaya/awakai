<?php

namespace App\Modules\Publishing\Contracts;

use App\Modules\Publishing\DTOs\PublishPayloadDTO;
use App\Modules\Publishing\DTOs\PublishResultDTO;
use App\Modules\Publishing\DTOs\ValidationResultDTO;
use App\Modules\Social\Models\SocialAccount;

interface SocialPublisherInterface
{
    /**
     * Memvalidasi kepatuhan spesifikasi payload sebelum masuk antrean.
     */
    public function validate(PublishPayloadDTO $payload): ValidationResultDTO;

    /**
     * Menerbitkan konten ke akun media sosial platform resmi.
     */
    public function publish(SocialAccount $account, PublishPayloadDTO $payload): PublishResultDTO;

    /**
     * Mengambil status penerbitan atau performa metrik dari platform.
     */
    public function getStatus(SocialAccount $account, string $platformPostId): array;

    /**
     * Memperbarui access token akun menggunakan refresh token.
     */
    public function refreshToken(SocialAccount $account): bool;
}
