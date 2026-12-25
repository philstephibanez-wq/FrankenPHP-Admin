<?php

declare(strict_types=1);

namespace App\Platform\Service;

final readonly class ServiceInspection
{
    public function __construct(
        public string $serviceName,
        public ServiceRegistrationState $registration,
        public ServiceExecutionState $execution,
        public ?string $details = null,
        public ServiceStartupState $startup = ServiceStartupState::UNKNOWN,
    ) {
    }
}
