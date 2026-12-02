<?php

namespace App\Modules\AI\DTOs;

class AITextResultDTO
{
    public function __construct(
        public bool $success,
        public ?string $rawText = null,
        public ?array $structuredData = null,
        public int $promptTokens = 0,
        public int $completionTokens = 0,
        public string $modelUsed = '',
        public ?string $errorMessage = null,
        public ?array $rawResponse = null,
        public bool $isByok = false,
        public string $providerName = ''
    ) {}

    public static function successful(
        string $rawText,
        ?array $structuredData,
        int $promptTokens,
        int $completionTokens,
        string $modelUsed,
        array $rawResponse = [],
        bool $isByok = false,
        string $providerName = ''
    ): self {
        return new self(
            success: true,
            rawText: $rawText,
            structuredData: $structuredData,
            promptTokens: $promptTokens,
            completionTokens: $completionTokens,
            modelUsed: $modelUsed,
            rawResponse: $rawResponse,
            isByok: $isByok,
            providerName: $providerName
        );
    }

    public static function failure(
        string $errorMessage,
        string $modelUsed = '',
        array $rawResponse = [],
        string $providerName = ''
    ): self {
        return new self(
            success: false,
            modelUsed: $modelUsed,
            errorMessage: $errorMessage,
            rawResponse: $rawResponse,
            providerName: $providerName
        );
    }
}
