<?php

declare(strict_types=1);

namespace App\Tests\Runtime\Distribution;

use App\Platform\Model\Architecture;
use App\Platform\Model\OperatingSystem;
use App\Runtime\Distribution\DistributionAcquisitionService;
use App\Runtime\Distribution\DistributionCandidate;
use App\Runtime\Distribution\DistributionKind;
use App\Runtime\Distribution\DistributionVerificationState;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class DistributionAcquisitionServiceTest extends TestCase
{
    private const SOURCE_URL = 'https://github.com/php/frankenphp/releases/download/v1.14.2/frankenphp-linux-x86_64';

    private string $stagingDirectory;

    protected function setUp(): void
    {
        $this->stagingDirectory = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'frankenphp-acquisition-' . bin2hex(random_bytes(8));
        self::assertTrue(mkdir($this->stagingDirectory, 0700, true));
    }

    protected function tearDown(): void
    {
        $paths = array_merge(
            glob($this->stagingDirectory . DIRECTORY_SEPARATOR . '*') ?: [],
            glob($this->stagingDirectory . DIRECTORY_SEPARATOR . '.*') ?: [],
        );
        foreach (array_unique($paths) as $path) {
            if (is_file($path)) {
                unlink($path);
            }
        }

        if (is_dir($this->stagingDirectory)) {
            rmdir($this->stagingDirectory);
        }
    }

    public function testAcquisitionPersistsOnlyAnArtifactWithMatchingSha256(): void
    {
        $payload = 'frankenphp-test-binary';
        $digest = 'sha256:' . hash('sha256', $payload);
        $client = new MockHttpClient(new MockResponse($payload, [
            'http_code' => 200,
            'url' => self::SOURCE_URL,
        ]));
        $service = new DistributionAcquisitionService($client);

        $result = $service->acquire($this->candidate($digest), $this->stagingDirectory);

        self::assertSame($digest, $result->digest);
        self::assertSame(strlen($payload), $result->size);
        self::assertSame(DistributionVerificationState::CHECKSUM_VERIFIED, $result->verification);
        self::assertSame($payload, file_get_contents($result->path));
        self::assertSame([], glob($this->stagingDirectory . DIRECTORY_SEPARATOR . '*.part') ?: []);
    }

    public function testDigestMismatchDeletesTemporaryArtifact(): void
    {
        $client = new MockHttpClient(new MockResponse('unexpected-content', [
            'http_code' => 200,
            'url' => self::SOURCE_URL,
        ]));
        $service = new DistributionAcquisitionService($client);

        try {
            $service->acquire($this->candidate('sha256:' . str_repeat('a', 64)), $this->stagingDirectory);
            self::fail('A digest mismatch must reject the acquisition.');
        } catch (RuntimeException $exception) {
            self::assertStringContainsString('Échec du contrôle SHA-256', $exception->getMessage());
        }

        $remainingEntries = array_values(array_filter(
            scandir($this->stagingDirectory) ?: [],
            static fn (string $entry): bool => !in_array($entry, ['.', '..'], true),
        ));
        self::assertSame([], $remainingEntries);
    }

    public function testCandidateWithoutOfficialDigestIsRejectedBeforeNetworkRequest(): void
    {
        $client = new MockHttpClient(static function (): never {
            throw new RuntimeException('The HTTP client must not be called.');
        });
        $service = new DistributionAcquisitionService($client);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('sans digest SHA-256 officiel');
        $service->acquire($this->candidate(null), $this->stagingDirectory);
    }

    public function testUnexpectedRedirectHostIsRejected(): void
    {
        $client = new MockHttpClient(new MockResponse('payload', [
            'http_code' => 200,
            'url' => 'https://attacker.example/payload',
        ]));
        $service = new DistributionAcquisitionService($client);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('hôte final non autorisé');
        $service->acquire($this->candidate('sha256:' . hash('sha256', 'payload')), $this->stagingDirectory);
    }

    private function candidate(?string $digest): DistributionCandidate
    {
        return new DistributionCandidate(
            id: 'github-release:v1.14.2:frankenphp-linux-x86_64',
            kind: DistributionKind::NATIVE_BINARY,
            frankenPhpVersion: '1.14.2',
            phpVersion: null,
            operatingSystem: OperatingSystem::LINUX,
            architecture: Architecture::X86_64,
            sourceUri: self::SOURCE_URL,
            reference: 'v1.14.2:frankenphp-linux-x86_64',
            digest: $digest,
            verification: DistributionVerificationState::UNVERIFIED,
            canAcquire: true,
            canInstall: false,
        );
    }
}
