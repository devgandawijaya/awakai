<?php

namespace App\Modules\Publishing\DTOs;

class ValidationResultDTO
{
    public function __construct(
        public bool $isValid,
        public array $errors = []
    ) {}

    public static function valid(): self
    {
        return new self(isValid: true, errors: []);
    }

    public static function invalid(array $errors): self
    {
        return new self(isValid: false, errors: $errors);
    }
}
