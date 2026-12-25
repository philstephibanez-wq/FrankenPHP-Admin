<?php

declare(strict_types=1);

namespace App\Runtime\Distribution;

final readonly class VerifiedDistributionExtraction
{
    /**
     * @param array<string, string> $fileDigests Map of relative file names to SHA-256 digests.
     */
    public function __construct(
        public string $sourceArtifactDigest,
        public string $directory,
        public string $executablePath,
        public string $executableDigest,
        public array $fileDigests,
    ) {
    }
}
