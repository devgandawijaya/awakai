<?php

namespace App\Modules\AI\Contracts;

use App\Modules\AI\DTOs\AIPromptPayloadDTO;
use App\Modules\AI\DTOs\AITextResultDTO;

interface AIProviderInterface
{
    /**
     * Menghasilkan teks terstruktur (caption, hashtag, script, dll).
     */
    public function generateText(AIPromptPayloadDTO $payload): AITextResultDTO;

    /**
     * Menghitung nilai pemotongan kredit sistem berdasarkan token yang digunakan.
     */
    public function calculateCost(int $promptTokens, int $completionTokens, string $model): int;
}
