<?php

declare(strict_types=1);

namespace App\Runtime\Distribution;

use App\Platform\Model\Architecture;
use App\Platform\Model\OperatingSystem;

final readonly class RuntimeInspection
{
    public DistributionVerificationState $verification;
    /**
     * @param list<string> $extensions
     */
    public function __construct(
        public string $frankenPhpVersion,
        public string $phpVersion,
        public int $phpVersionId,
        public bool $threadSafe,
        public string $phpSapi,
        public OperatingSystem $operatingSystem,
        public Architecture $architecture,
        public array $extensions,
        public string $artifactDigest,
        public string $executableDigest,
        public string $executablePath,
        DistributionVerificationState $verification = DistributionVerificationState::ATTESTATION_VERIFIED,
    ) {
        $this->verification = $verification;
    }
}
