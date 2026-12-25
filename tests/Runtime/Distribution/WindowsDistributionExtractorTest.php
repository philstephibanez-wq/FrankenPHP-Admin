<?php

declare(strict_types=1);

namespace App\Tests\Runtime\Distribution;

use App\Platform\Model\OperatingSystem;
use App\Runtime\Distribution\AcquiredDistribution;
use App\Runtime\Distribution\DistributionVerificationState;
use App\Runtime\Distribution\WindowsDistributionExtractor;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use ZipArchive;

final class WindowsDistributionExtractorTest extends TestCase
{
    private string $root = '';
    private string $archivePath = '';

    protected function setUp(): void
    {
        if (!class_exists(ZipArchive::class)) {
            self::markTestSkipped('ext-zip is required for Windows archive extraction tests.');
        }

        $this->root = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'frankenphp-windows-extract-' . bin2hex(random_bytes(8));
        self::assertTrue(mkdir($this->root, 0700, true));
        $this->archivePath = $this->root . DIRECTORY_SEPARATOR . 'frankenphp-windows.zip';
    }

    protected function tearDown(): void
    {
        if ($this->root !== '' && is_dir($this->root)) {
            $this->removeDirectory($this->root);
        }
    }

    public function testExtractsOnlySafeRootFilesAndReturnsExecutableDigest(): void
    {
        $this->createArchive([
            'frankenphp.exe' => 'fake-windows-executable',
            'pthreadVC3.dll' => 'fake-runtime-library',
        ]);

        $distribution = $this->distribution();
        $result = (new WindowsDistributionExtractor())->extract($distribution, $this->root);

        self::assertFileExists($result->executablePath);
        self::assertSame('sha256:' . hash('sha256', 'fake-windows-executable'), $result->executableDigest);
        self::assertSame($distribution->digest, $result->sourceArtifactDigest);
        self::assertArrayHasKey('pthreadVC3.dll', $result->fileDigests);
        self::assertSame('fake-runtime-library', file_get_contents($result->directory . DIRECTORY_SEPARATOR . 'pthreadVC3.dll'));
    }

    public function testRejectsPathTraversalEntryAndRemovesPartialExtraction(): void
    {
        $this->createArchive([
            'frankenphp.exe' => 'fake-windows-executable',
            '../outside.txt' => 'must-not-escape',
        ]);

        try {
            (new WindowsDistributionExtractor())->extract($this->distribution(), $this->root);
            self::fail('Path traversal entries must be rejected.');
        } catch (RuntimeException $exception) {
            self::assertStringContainsString('Nom ou taille de fichier refusé', $exception->getMessage());
        }

        self::assertFileDoesNotExist(dirname($this->root) . DIRECTORY_SEPARATOR . 'outside.txt');
        self::assertSame([], glob($this->root . DIRECTORY_SEPARATOR . '.frankenphp-extract-*') ?: []);
    }

    public function testRejectsLinuxArtifact(): void
    {
        $this->createArchive(['frankenphp.exe' => 'fake']);
        $distribution = $this->distribution(OperatingSystem::LINUX);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('réservée aux distributions Windows');
        (new WindowsDistributionExtractor())->extract($distribution, $this->root);
    }

    private function createArchive(array $files): void
    {
        $zip = new ZipArchive();
        self::assertSame(true, $zip->open($this->archivePath, ZipArchive::CREATE | ZipArchive::OVERWRITE));
        foreach ($files as $name => $contents) {
            self::assertTrue($zip->addFromString($name, $contents));
        }
        self::assertTrue($zip->close());
    }

    private function distribution(OperatingSystem $os = OperatingSystem::WINDOWS): AcquiredDistribution
    {
        return new AcquiredDistribution(
            'github-release:test-windows',
            $this->archivePath,
            'sha256:' . hash_file('sha256', $this->archivePath),
            (int) filesize($this->archivePath),
            $os,
            DistributionVerificationState::ATTESTATION_VERIFIED,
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
