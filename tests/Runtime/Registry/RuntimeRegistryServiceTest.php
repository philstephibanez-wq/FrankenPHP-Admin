<?php

declare(strict_types=1);

namespace App\Tests\Runtime\Registry;

use App\Platform\Model\Architecture;
use App\Platform\Model\OperatingSystem;
use App\Runtime\Distribution\RuntimeInspection;
use App\Runtime\Registry\RuntimeRegistryService;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class RuntimeRegistryServiceTest extends TestCase
{
    private string $directory = '';
    private string $executablePath = '';
    private string $registryPath = '';

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'frankenphp-runtime-registry-' . bin2hex(random_bytes(8));
        self::assertTrue(mkdir($this->directory, 0700, true));
        $this->executablePath = $this->directory . DIRECTORY_SEPARATOR . 'frankenphp';
        $this->registryPath = $this->directory . DIRECTORY_SEPARATOR . 'registry' . DIRECTORY_SEPARATOR . 'runtimes.json';
        file_put_contents($this->executablePath, 'verified-frankenphp-executable');
    }

    protected function tearDown(): void
    {
        if (is_dir($this->directory)) {
            $this->removeDirectory($this->directory);
        }
    }

    public function testRegistersRuntimeAndReturnsItFromLocalRegistry(): void
    {
        $registry = new RuntimeRegistryService($this->registryPath);
        $runtime = $registry->register($this->inspection(), 'github-release:v1.14.2:linux-x86_64');

        self::assertSame('8.5.14', $runtime['php_version']);
        self::assertSame('1.14.2', $runtime['frankenphp_version']);
        self::assertSame('linux', $runtime['operating_system']);
        self::assertSame('attestation_verified', $runtime['verification']);
        self::assertSame($runtime, $registry->getRuntime($runtime['id']));
        self::assertCount(1, $registry->listRuntimes());

        $json = json_decode((string) file_get_contents($this->registryPath), true, 512, JSON_THROW_ON_ERROR);
        self::assertSame(1, $json['schema_version']);
    }

    public function testRegistrationIsIdempotentForSameVerifiedRuntime(): void
    {
        $registry = new RuntimeRegistryService($this->registryPath);
        $first = $registry->register($this->inspection(), 'candidate-1');
        $second = $registry->register($this->inspection(), 'candidate-1');

        self::assertSame($first, $second);
        self::assertCount(1, $registry->listRuntimes());
    }

    public function testRefusesExecutableChangedAfterInspection(): void
    {
        $inspection = $this->inspection();
        file_put_contents($this->executablePath, 'tampered-executable');
        $registry = new RuntimeRegistryService($this->registryPath);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('a changé depuis son inspection');
        $registry->register($inspection, 'candidate-1');
    }

    public function testRefusesInvalidRegistryInsteadOfOverwritingIt(): void
    {
        $directory = dirname($this->registryPath);
        mkdir($directory, 0700, true);
        file_put_contents($this->registryPath, '{"schema_version":99,"runtimes":[]}');
        $registry = new RuntimeRegistryService($this->registryPath);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Structure ou version du registre runtime invalide');
        $registry->register($this->inspection(), 'candidate-1');
    }

    private function inspection(): RuntimeInspection
    {
        $digest = 'sha256:' . hash('sha256', 'attested-release-archive');

        return new RuntimeInspection(
            frankenPhpVersion: '1.14.2',
            phpVersion: '8.5.14',
            phpVersionId: 80514,
            threadSafe: true,
            phpSapi: 'cli',
            operatingSystem: OperatingSystem::LINUX,
            architecture: Architecture::X86_64,
            extensions: ['PDO', 'pdo_sqlite', 'intl'],
            artifactDigest: $digest,
            executableDigest: 'sha256:' . hash_file('sha256', $this->executablePath),
            executablePath: $this->executablePath,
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
