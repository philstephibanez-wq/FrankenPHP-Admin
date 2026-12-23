<?php

declare(strict_types=1);

namespace App\Message;

final readonly class ChangeSiteConfiguration
{
    public function __construct(
        public string $operationId,
        public string $siteId,
        public string $requestedAvailability,
        public bool $requestedMaintenanceEnabled,
    ) {
    }
}
