<?php

declare(strict_types=1);

namespace App\Runtime\Distribution;

final readonly class AcquiredDistribution
{
    public function __construct(
        public string $candidateId,
        public string $path,
        public string $digest,
        public int $size,
        public DistributionVerificationState $verification,
    ) {
    }
}
