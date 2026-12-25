<?php

declare(strict_types=1);

namespace App\Runtime\Distribution;

enum DistributionVerificationState: string
{
    case UNVERIFIED = 'unverified';
    case CHECKSUM_VERIFIED = 'checksum_verified';
    case ATTESTATION_VERIFIED = 'attestation_verified';
    case SIGNATURE_VERIFIED = 'signature_verified';
    case FAILED = 'failed';

    public function isVerified(): bool
    {
        return match ($this) {
            self::CHECKSUM_VERIFIED,
            self::ATTESTATION_VERIFIED,
            self::SIGNATURE_VERIFIED => true,
            self::UNVERIFIED,
            self::FAILED => false,
        };
    }
}
