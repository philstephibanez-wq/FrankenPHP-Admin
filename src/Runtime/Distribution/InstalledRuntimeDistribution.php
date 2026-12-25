<?php

declare(strict_types=1);

namespace App\Runtime\Distribution;

use App\Platform\Model\OperatingSystem;
use RuntimeException;

final readonly class InstalledRuntimeDistribution
{
    /**
     * @param array<string, string> $fileDigests
     */
    public function __construct(
        public string $directory,
        public string $executablePath,
        public string $executableDigest,
        public string $sourceArtifactDigest,
        public array $fileDigests,
    ) {
    }
}
