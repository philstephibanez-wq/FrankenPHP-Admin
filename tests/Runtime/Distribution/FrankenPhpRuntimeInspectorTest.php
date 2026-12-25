<?php

declare(strict_types=1);

namespace App\Tests\Runtime\Distribution;

use App\Platform\Model\Architecture;
use App\Platform\Model\OperatingSystem;
use App\Platform\Model\PlatformInfo;
use App\Platform\Process\ProcessExecutorInterface;
use App\Platform\Process\ProcessResult;
use App\Runtime\Distribution\AcquiredDistribution;
use App\Runtime\Distribution\DistributionVerificationState;
use App\Runtime\Distribution\FrankenPhpRuntimeInspector;
use App\Runtime\Distribution\VerifiedDistributionExtraction;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class FrankenPhpRuntimeInspectorTest extends TestCase
{
    private string $artifactPath = '';
    private string $digest = '';

    protected function setUp(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'frankenphp-inspector-');
        self::assertIsString($path);
        $this->artifactPath = $path;
        file_put_contents($this->artifactPath, 'attested-frankenphp-binary');
        chmod($this->artifactPath, 0700);
        $this->digest = 'sha256:' . hash_file('sha256', $this->artifactPath);
    }

    protected function tearDown(): void
    {
        if (is_file($this->artifactPath)) {
            unlink($this->artifactPath);
        }
    }

    public function testInspectsFrankenPhpAndEmbeddedPhpVersionsAndExtensions(): void
    {
        $phpInfo = json_encode([
            'version' => '8.5.14',
            'version_id' => 80514,
            'zts' => true,
            'sapi' => 'cli',
            'extensions' => ['Core', 'PDO', 'pdo_sqlite', 'intl'],
        ], JSON_THROW_ON_ERROR);
        $inspector = $this->inspector([
            new ProcessResult(0, 'FrankenPHP v1.14.2 PHP 8.5.14', ''),
            new ProcessResult(0, $phpInfo, ''),
        ]);

        $inspection = $inspector->inspect(
            $this->distribution(),
            $this->artifactPath,
            '1.14.2',
            new PlatformInfo(OperatingSystem::LINUX, Architecture::X86_64, PHP_BINARY, DIRECTORY_SEPARATOR, null),
        );

        self::assertSame('1.14.2', $inspection->frankenPhpVersion);
        self::assertSame('8.5.14', $inspection->phpVersion);
        self::assertSame(80514, $inspection->phpVersionId);
        self::assertTrue($inspection->threadSafe);
        self::assertSame(['core', 'intl', 'pdo', 'pdo_sqlite'], $inspection->extensions);
        self::assertSame($this->digest, $inspection->artifactDigest);
    }

    public function testInspectsWindowsExecutableOnlyWhenBoundToAttestedExtraction(): void
    {
        $directory = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'frankenphp-inspector-windows-' . bin2hex(random_bytes(8));
        self::assertTrue(mkdir($directory, 0700, true));
        $executablePath = $directory . DIRECTORY_SEPARATOR . 'frankenphp.exe';
        file_put_contents($executablePath, 'extracted-windows-binary');
        $executableDigest = 'sha256:' . hash_file('sha256', $executablePath);

        try {
            $phpInfo = json_encode([
                'version' => '8.6.1',
                'version_id' => 80601,
                'zts' => true,
                'sapi' => 'cli',
                'extensions' => ['Core', 'PDO'],
            ], JSON_THROW_ON_ERROR);
            $inspector = $this->inspector([
                new ProcessResult(0, 'FrankenPHP v1.14.2 PHP 8.6.1', ''),
                new ProcessResult(0, $phpInfo, ''),
            ]);
            $extraction = new VerifiedDistributionExtraction(
                sourceArtifactDigest: $this->digest,
                directory: $directory,
                executablePath: $executablePath,
                executableDigest: $executableDigest,
                fileDigests: ['frankenphp.exe' => $executableDigest],
            );

            $inspection = $inspector->inspect(
                $this->distribution(OperatingSystem::WINDOWS),
                $executablePath,
                '1.14.2',
                new PlatformInfo(OperatingSystem::WINDOWS, Architecture::X86_64, PHP_BINARY, DIRECTORY_SEPARATOR, null),
                $extraction,
            );

            self::assertSame('8.6.1', $inspection->phpVersion);
            self::assertSame($executablePath, $inspection->executablePath);
        } finally {
            if (is_file($executablePath)) {
                unlink($executablePath);
            }
            if (is_dir($directory)) {
                rmdir($directory);
            }
        }
    }

    public function testRejectsUnexpectedFrankenPhpVersion(): void
    {
        $inspector = $this->inspector([
            new ProcessResult(0, 'FrankenPHP v1.14.3 PHP 8.5.14', ''),
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Version FrankenPHP inattendue');
        $inspector->inspect(
            $this->distribution(),
            $this->artifactPath,
            '1.14.2',
            new PlatformInfo(OperatingSystem::LINUX, Architecture::X86_64, PHP_BINARY, DIRECTORY_SEPARATOR, null),
        );
    }

    public function testRejectsArtifactChangedAfterAttestation(): void
    {
        file_put_contents($this->artifactPath, 'modified');

        $inspector = $this->inspector([]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('modifié après vérification');
        $inspector->inspect(
            $this->distribution(),
            $this->artifactPath,
            '1.14.2',
            new PlatformInfo(OperatingSystem::LINUX, Architecture::X86_64, PHP_BINARY, DIRECTORY_SEPARATOR, null),
        );
    }

    /**
     * @param list<ProcessResult> $results
     */
    private function inspector(array $results): FrankenPhpRuntimeInspector
    {
        $executor = new class($results) implements ProcessExecutorInterface {
            /** @param list<ProcessResult> $results */
            public function __construct(private array $results)
            {
            }

            public function run(
                array $command,
                ?string $workingDirectory = null,
                array $environment = [],
                ?float $timeout = 30.0,
            ): ProcessResult {
                if ($this->results === []) {
                    throw new RuntimeException('Unexpected process invocation during runtime inspection.');
                }

                $result = array_shift($this->results);
                if (!$result instanceof ProcessResult) {
                    throw new RuntimeException('The process fixture must return a ProcessResult.');
                }

                return $result;
            }
        };

        return new FrankenPhpRuntimeInspector($executor);
    }

    private function distribution(OperatingSystem $os = OperatingSystem::LINUX): AcquiredDistribution
    {
        return new AcquiredDistribution(
            'github-release:test',
            $this->artifactPath,
            $this->digest,
            (int) filesize($this->artifactPath),
            $os,
            DistributionVerificationState::ATTESTATION_VERIFIED,
        );
    }
}
