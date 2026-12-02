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

    /**
     * Estimasi biaya moneter dalam USD berdasarkan tarif publik token model.
     */
    public function estimateUsdCost(int $promptTokens, int $completionTokens, string $model): float;

    /**
     * Menguji validitas koneksi API key ke endpoint resmi provider.
     */
    public function testConnection(string $apiKey, ?string $modelCode = null): array;
}
