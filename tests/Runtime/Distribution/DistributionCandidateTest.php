<?php

declare(strict_types=1);

namespace App\Tests\Runtime\Distribution;

use App\Platform\Model\Architecture;
use App\Platform\Model\OperatingSystem;
use App\Runtime\Distribution\DistributionCandidate;
use App\Runtime\Distribution\DistributionKind;
use App\Runtime\Distribution\DistributionVerificationState;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class DistributionCandidateTest extends TestCase
{
    private const VALID_DIGEST = 'sha256:aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa';

    private function candidate(
        ?string $phpVersion = '8.5.14',
        DistributionVerificationState $verification = DistributionVerificationState::ATTESTATION_VERIFIED,
        ?string $digest = self::VALID_DIGEST,
        string $sourceUri = 'https://github.com/php/frankenphp/releases',
    ): DistributionCandidate {
        return new DistributionCandidate(
            'frankenphp-linux-x86_64-1.14.2',
            DistributionKind::NATIVE_BINARY,
            '1.14.2',
            $phpVersion,
            OperatingSystem::LINUX,
            Architecture::X86_64,
            $sourceUri,
            'frankenphp-linux-x86_64',
            $digest,
            $verification,
            true,
            true,
        );
    }

    public function testVerifiedCandidateCanBeSelectedForMatchingPhpVersion(): void
    {
        self::assertTrue($this->candidate()->isSelectableForPhpVersion('8.5.14'));
        self::assertFalse($this->candidate()->isSelectableForPhpVersion('8.6.1'));
    }

    public function testUnknownPhpVersionCannotBeSelected(): void
    {
        self::assertFalse($this->candidate(null)->isSelectableForPhpVersion('8.5.14'));
    }

    public function testUnverifiedCandidateCannotBeSelected(): void
    {
        self::assertFalse($this->candidate(verification: DistributionVerificationState::UNVERIFIED)->isSelectableForPhpVersion('8.5.14'));
    }

    public function testMissingDigestCannotBeSelected(): void
    {
        self::assertFalse($this->candidate(digest: null)->isSelectableForPhpVersion('8.5.14'));
    }

    public function testInvalidDigestIsRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->candidate(digest: 'sha256:invalid');
    }

    public function testNonHttpsSourceIsRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->candidate(sourceUri: 'http://example.test/distribution');
    }
}
