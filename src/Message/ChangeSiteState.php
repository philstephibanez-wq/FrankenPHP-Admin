<?php

declare(strict_types=1);

namespace App\Message;

final readonly class ChangeSiteState
{
    public function __construct(
        public string $operationId,
        public string $siteId,
        public string $requestedState,
    ) {
    }
}
