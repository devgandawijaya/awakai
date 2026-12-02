<?php

namespace App\Modules\AI\DTOs;

class AIPromptPayloadDTO
{
    public function __construct(
        public string $systemInstruction,
        public string $userPrompt,
        public string $modelCode = 'gemini-2.0-flash',
        public float $temperature = 0.7,
        public int $maxTokens = 2048,
        public ?array $responseSchema = null,
        public bool $requireJson = true,
        public ?string $companyId = null,
        public ?array $inlineMedia = null,
        public ?string $explicitApiKey = null,
        public bool $explicitIsByok = false,
        public int $timeoutSeconds = 30
    ) {}
}
