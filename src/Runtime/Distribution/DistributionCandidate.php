<?php

declare(strict_types=1);

namespace App\Runtime\Distribution;

use App\Platform\Model\Architecture;
use App\Platform\Model\OperatingSystem;
use InvalidArgumentException;

final readonly class DistributionCandidate
{
    public function __construct(
        public string $id,
        public DistributionKind $kind,
        public string $frankenPhpVersion,
        public ?string $phpVersion,
        public OperatingSystem $operatingSystem,
        public Architecture $architecture,
        public string $sourceUri,
        public string $reference,
        public ?string $digest,
        public DistributionVerificationState $verification,
        public bool $canAcquire,
        public bool $canInstall,
    ) {
        if (trim($this->id) === '' || trim($this->reference) === '') {
            throw new InvalidArgumentException('L’identifiant et la référence de distribution sont obligatoires.');
        }

        if (filter_var($this->sourceUri, FILTER_VALIDATE_URL) === false) {
            throw new InvalidArgumentException('L’URI source de la distribution est invalide.');
        }

        if ($this->digest !== null && preg_match('/^sha256:[a-f0-9]{64}$/', $this->digest) !== 1) {
            throw new InvalidArgumentException('Le digest de distribution doit être un SHA-256 normalisé.');
        }

        if ($this->phpVersion !== null && preg_match('/^[0-9]+\.[0-9]+\.[0-9]+$/', $this->phpVersion) !== 1) {
            throw new InvalidArgumentException('La version PHP embarquée est invalide.');
        }
    }

    public function isSelectableForPhpVersion(string $phpVersion): bool
    {
        return $this->canAcquire
            && $this->canInstall
            && $this->phpVersion === $phpVersion
            && $this->verification->isVerified()
            && $this->digest !== null;
    }
}
