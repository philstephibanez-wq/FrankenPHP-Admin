<?php

declare(strict_types=1);

namespace App\Tests\Runtime\Distribution;

use App\Platform\Model\Architecture;
use App\Platform\Model\OperatingSystem;
use App\Platform\Model\PlatformInfo;
use App\Platform\Process\ProcessExecutorInterface;
use App\Platform\Process\ProcessResult;
use App\Runtime\Distribution\DistributionVerificationState;
use App\Runtime\Distribution\RuntimeInspection;
use App\Runtime\Distribution\RuntimeInstallationService;
use App\Runtime\Distribution\FrankenPhpRuntimeInspector;
use App\Runtime\Distribution\RuntimeInstallationWorkflow;
use App\Runtime\Registry\RuntimeRegistryService;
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


    public function testWorkflowInstallsReinspectsAndRegistersInstalledExecutable(): void
    {
        $runtimeRoot = $this->root . DIRECTORY_SEPARATOR . 'runtimes';
        mkdir($runtimeRoot);
        $registryPath = $this->root . DIRECTORY_SEPARATOR . 'registry' . DIRECTORY_SEPARATOR . 'runtimes.json';

        $phpInfo = json_encode([
            'version' => '8.5.14',
            'version_id' => 80514,
            'zts' => true,
            'sapi' => 'cli',
            'extensions' => ['Core', 'PDO', 'pdo_sqlite', 'intl'],
        ], JSON_THROW_ON_ERROR);
        $executor = new class($phpInfo) implements ProcessExecutorInterface {
            private int $calls = 0;
            public function __construct(private string $phpInfo)
            {
            }
            public function run(
                array $command,
                ?string $workingDirectory = null,
                array $environment = [],
                ?float $timeout = 30.0,
            ): ProcessResult {
                $this->calls++;
                return $this->calls === 1
                    ? new ProcessResult(0, 'FrankenPHP v1.14.2 PHP 8.5.14', '')
                    : new ProcessResult(0, $this->phpInfo, '');
            }
        };

        $workflow = new RuntimeInstallationWorkflow(
            new RuntimeInstallationService(),
            new FrankenPhpRuntimeInspector($executor),
            new RuntimeRegistryService($registryPath),
        );
        $sourceInspection = $this->inspection();
        $result = $workflow->installInspectAndRegister(
            $sourceInspection,
            'candidate-linux-1.14.2-php-8.5.14',
            '1.14.2',
            $runtimeRoot,
            new PlatformInfo(OperatingSystem::LINUX, Architecture::X86_64, PHP_BINARY, DIRECTORY_SEPARATOR, null),
        );

        self::assertSame($result['installation']->executablePath, $result['inspection']->executablePath);
        self::assertSame($result['installation']->executablePath, $result['registry_entry']['executable_path']);
        self::assertSame('8.5.14', $result['registry_entry']['php_version']);
        self::assertSame('attestation_verified', $result['registry_entry']['verification']);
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
            extensions: ['core', 'intl', 'pdo', 'pdo_sqlite'],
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
