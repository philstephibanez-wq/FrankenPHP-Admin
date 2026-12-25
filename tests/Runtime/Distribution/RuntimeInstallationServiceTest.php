<?php

declare(strict_types=1);

namespace App\Tests\Runtime\Distribution;

use App\Platform\Model\Architecture;
use App\Platform\Model\OperatingSystem;
use App\Runtime\Distribution\DistributionVerificationState;
use App\Runtime\Distribution\RuntimeInspection;
use App\Runtime\Distribution\RuntimeInstallationService;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class RuntimeInstallationServiceTest extends TestCase
{
    private string $root = '';
    private string $sourcePath = '';

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'frankenphp-runtime-install-' . bin2hex(random_bytes(8));
        self::assertTrue(mkdir($this->root, 0700, true));
        $this->sourcePath = $this->root . DIRECTORY_SEPARATOR . 'staging-frankenphp';
        file_put_contents($this->sourcePath, 'attested-native-runtime');
        chmod($this->sourcePath, 0600);
    }

    protected function tearDown(): void
    {
        if (is_dir($this->root)) {
            $this->removeDirectory($this->root);
        }
    }

    public function testInstallsVerifiedNativeRuntimeAndMakesItExecutable(): void
    {
        $runtimeRoot = $this->root . DIRECTORY_SEPARATOR . 'runtimes';
        mkdir($runtimeRoot);
        $installed = (new RuntimeInstallationService())->install($this->inspection(), $runtimeRoot);

        self::assertFileExists($installed->executablePath);
        self::assertSame('sha256:' . hash_file('sha256', $this->sourcePath), $installed->executableDigest);
        self::assertTrue(is_executable($installed->executablePath));
        self::assertSame('attested-native-runtime', file_get_contents($installed->executablePath));
    }

    public function testInstallationIsIdempotentWhenExistingFilesMatch(): void
    {
        $runtimeRoot = $this->root . DIRECTORY_SEPARATOR . 'runtimes';
        mkdir($runtimeRoot);
        $service = new RuntimeInstallationService();
        $first = $service->install($this->inspection(), $runtimeRoot);
        $second = $service->install($this->inspection(), $runtimeRoot);

        self::assertSame($first->directory, $second->directory);
        self::assertSame($first->executableDigest, $second->executableDigest);
    }

    public function testRefusesSourceChangedAfterInspection(): void
    {
        $inspection = $this->inspection();
        file_put_contents($this->sourcePath, 'tampered-runtime');
        $runtimeRoot = $this->root . DIRECTORY_SEPARATOR . 'runtimes';
        mkdir($runtimeRoot);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('a changé');
        (new RuntimeInstallationService())->install($inspection, $runtimeRoot);
    }

    public function testRefusesAlteredExistingRuntimeWithoutOverwritingIt(): void
    {
        $runtimeRoot = $this->root . DIRECTORY_SEPARATOR . 'runtimes';
        mkdir($runtimeRoot);
        $service = new RuntimeInstallationService();
        $installed = $service->install($this->inspection(), $runtimeRoot);
        file_put_contents($installed->executablePath, 'local-modification');

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('altéré');
        $service->install($this->inspection(), $runtimeRoot);
    }

    private function inspection(): RuntimeInspection
    {
        return new RuntimeInspection(
            frankenPhpVersion: '1.14.2',
            phpVersion: '8.5.14',
            phpVersionId: 80514,
            threadSafe: true,
            phpSapi: 'cli',
            operatingSystem: OperatingSystem::LINUX,
            architecture: Architecture::X86_64,
            extensions: ['pdo_sqlite', 'intl'],
            artifactDigest: 'sha256:' . hash('sha256', 'attested-native-runtime'),
            executableDigest: 'sha256:' . hash_file('sha256', $this->sourcePath),
            executablePath: $this->sourcePath,
            verification: DistributionVerificationState::ATTESTATION_VERIFIED,
        );
    }

    private function removeDirectory(string $directory): void
    {
        foreach (new \FilesystemIterator($directory, \FilesystemIterator::SKIP_DOTS) as $entry) {
            if ($entry->isDir() && !$entry->isLink()) {
                $this->removeDirectory($entry->getPathname());
                continue;
            }
            unlink($entry->getPathname());
        }
        rmdir($directory);
    }
}
