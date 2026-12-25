<?php

declare(strict_types=1);

namespace App\Security;

final readonly class TurnstileVerificationResult
{
    public function __construct(
        public bool $valid,
        public string $reason,
    ) {
    }

    public static function accepted(): self
    {
        return new self(true, 'accepted');
    }

    public static function rejected(string $reason): self
    {
        return new self(false, $reason);
    }
}
