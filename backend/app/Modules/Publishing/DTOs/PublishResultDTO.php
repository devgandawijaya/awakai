<?php

namespace App\Modules\Publishing\DTOs;

class PublishResultDTO
{
    public function __construct(
        public bool $success,
        public ?string $platformPostId = null,
        public ?string $externalUrl = null,
        public ?string $errorMessage = null,
        public ?int $httpStatusCode = null,
        public ?array $rawResponse = null
    ) {}

    public static function successful(string $platformPostId, ?string $externalUrl = null, array $rawResponse = []): self
    {
        return new self(
            success: true,
            platformPostId: $platformPostId,
            externalUrl: $externalUrl,
            rawResponse: $rawResponse
        );
    }

    public static function failure(string $errorMessage, ?int $httpStatusCode = null, array $rawResponse = []): self
    {
        return new self(
            success: false,
            errorMessage: $errorMessage,
            httpStatusCode: $httpStatusCode,
            rawResponse: $rawResponse
        );
    }
}
