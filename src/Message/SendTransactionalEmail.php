<?php

declare(strict_types=1);

namespace App\Message;

final readonly class SendTransactionalEmail
{
    /**
     * @param array<string, scalar|null> $context
     */
    public function __construct(
        public string $deliveryId,
        public string $recipient,
        public string $subject,
        public string $template,
        public string $purpose,
        public array $context,
    ) {
    }
}
