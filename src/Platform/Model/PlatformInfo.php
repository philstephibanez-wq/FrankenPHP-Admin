<?php

declare(strict_types=1);

namespace App\Platform\Model;

final readonly class PlatformInfo
{
    public function __construct(
        public OperatingSystem $operatingSystem,
        public Architecture $architecture,
        public string $phpBinary,
        public string $directorySeparator,
        public ?string $serviceManager,
    ) {
    }

    public function supportsServiceManagement(): bool
    {
        return $this->serviceManager !== null;
    }
}
