<?php

declare(strict_types=1);

namespace App\Runtime\Distribution;

use App\Platform\Model\OperatingSystem;
use RuntimeException;

final readonly class RuntimeInstallationService
{
    public function install(
        RuntimeInspection $inspection,
        string $runtimeRoot,
        ?VerifiedDistributionExtraction $extraction = null,
    ): InstalledRuntimeDistribution {
        if ($inspection->verification !== DistributionVerificationState::ATTESTATION_VERIFIED) {
            throw new RuntimeException('Installation refusée : le runtime doit provenir d’un artefact attesté.');
        }

        $root = realpath($runtimeRoot);
        if ($root === false || !is_dir($root) || !is_writable($root)) {
            throw new RuntimeException('Le répertoire racine des runtimes doit exister et être accessible en écriture.');
        }

        $sourceExecutable = realpath($inspection->executablePath);
        if ($sourceExecutable === false || !is_file($sourceExecutable) || !is_readable($sourceExecutable)) {
            throw new RuntimeException('Le binaire inspecté est absent ou illisible.');
        }

        $sourceExecutableDigest = 'sha256:' . hash_file('sha256', $sourceExecutable);
        if (!hash_equals($inspection->executableDigest, $sourceExecutableDigest)) {
            throw new RuntimeException('Le binaire inspecté a changé ; installation refusée.');
        }

        $isWindows = $inspection->operatingSystem === OperatingSystem::WINDOWS;
        if ($isWindows) {
            if ($extraction === null
                || realpath($extraction->executablePath) !== $sourceExecutable
                || !hash_equals($inspection->artifactDigest, $extraction->sourceArtifactDigest)
                || !hash_equals($inspection->executableDigest, $extraction->executableDigest)) {
                throw new RuntimeException('Installation Windows refusée : extraction attestée incohérente ou absente.');
            }
            $sourceDirectory = realpath($extraction->directory);
            if ($sourceDirectory === false || !is_dir($sourceDirectory)
                || !str_starts_with($sourceExecutable, rtrim($sourceDirectory, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR)) {
                throw new RuntimeException('Répertoire source Windows invalide.');
            }
            $fileDigests = $extraction->fileDigests;
            if (!isset($fileDigests['frankenphp.exe'])) {
                throw new RuntimeException('Manifeste Windows sans frankenphp.exe.');
            }
        } else {
            if ($extraction !== null || $sourceExecutable !== realpath($inspection->executablePath)) {
                throw new RuntimeException('Extraction inattendue pour une distribution native.');
            }
            $sourceDirectory = null;
            $fileDigests = [basename($sourceExecutable) => $sourceExecutableDigest];
        }

        foreach ($fileDigests as $name => $digest) {
            if (preg_match('/\A[A-Za-z0-9][A-Za-z0-9._+-]{0,127}\z/', $name) !== 1
                || str_contains($name, '..')
                || preg_match('/\Asha256:[a-f0-9]{64}\z/', $digest) !== 1) {
                throw new RuntimeException('Manifeste de distribution invalide.');
            }
            $sourcePath = $isWindows
                ? $sourceDirectory . DIRECTORY_SEPARATOR . $name
                : $sourceExecutable;
            if (!is_file($sourcePath) || is_link($sourcePath) || !is_readable($sourcePath)
                || !hash_equals($digest, 'sha256:' . hash_file('sha256', $sourcePath))) {
                throw new RuntimeException('Un fichier source ne correspond plus au manifeste vérifié.');
            }
        }

        $identity = substr(hash('sha256', implode('|', [
            $inspection->artifactDigest,
            $inspection->executableDigest,
            $inspection->operatingSystem->value,
            $inspection->architecture->value,
            $inspection->phpVersion,
        ])), 0, 32);
        $targetDirectory = $root . DIRECTORY_SEPARATOR . 'runtime-' . $identity;

        if (is_link($targetDirectory)) {
            throw new RuntimeException('La cible runtime est un lien symbolique ; installation refusée.');
        }
        if (is_dir($targetDirectory)) {
            return $this->verifyExisting($targetDirectory, $fileDigests, $isWindows, $inspection->artifactDigest);
        }
        if (file_exists($targetDirectory)) {
            throw new RuntimeException('La cible runtime existe et n’est pas un répertoire ; aucune modification effectuée.');
        }

        $temporaryDirectory = $root . DIRECTORY_SEPARATOR . '.runtime-' . bin2hex(random_bytes(16)) . '.part';
        if (!mkdir($temporaryDirectory, 0700)) {
            throw new RuntimeException('Création du répertoire temporaire runtime impossible.');
        }

        $promoted = false;
        try {
            foreach ($fileDigests as $name => $digest) {
                $sourcePath = $isWindows
                    ? $sourceDirectory . DIRECTORY_SEPARATOR . $name
                    : $sourceExecutable;
                $targetPath = $temporaryDirectory . DIRECTORY_SEPARATOR . $name;
                if (!copy($sourcePath, $targetPath)) {
                    throw new RuntimeException('Copie d’un fichier runtime impossible.');
                }
                if (!$isWindows && !chmod($targetPath, 0755)) {
                    throw new RuntimeException('Impossible de rendre le binaire runtime exécutable.');
                }
                if (!hash_equals($digest, 'sha256:' . hash_file('sha256', $targetPath))) {
                    throw new RuntimeException('Le fichier copié ne correspond pas au digest source.');
                }
            }

            if (!rename($temporaryDirectory, $targetDirectory)) {
                throw new RuntimeException('Promotion runtime impossible ; la cible existe peut-être déjà.');
            }
            $promoted = true;

            $executableName = $isWindows ? 'frankenphp.exe' : array_key_first($fileDigests);
            $installedExecutable = $targetDirectory . DIRECTORY_SEPARATOR . $executableName;
            $installedDigest = 'sha256:' . hash_file('sha256', $installedExecutable);

            return new InstalledRuntimeDistribution(
                directory: $targetDirectory,
                executablePath: $installedExecutable,
                executableDigest: $installedDigest,
                sourceArtifactDigest: $inspection->artifactDigest,
                fileDigests: $fileDigests,
            );
        } finally {
            if (!$promoted && is_dir($temporaryDirectory)) {
                $this->removeDirectory($temporaryDirectory);
            }
        }
    }

    /**
     * @param array<string, string> $expectedDigests
     */
    private function verifyExisting(
        string $directory,
        array $expectedDigests,
        bool $isWindows,
        string $artifactDigest,
    ): InstalledRuntimeDistribution {
        $actualNames = [];
        foreach (new \FilesystemIterator($directory, \FilesystemIterator::SKIP_DOTS) as $entry) {
            if (!$entry->isFile() || $entry->isLink()) {
                throw new RuntimeException('Runtime déjà installé contenant un élément inattendu ; aucune modification effectuée.');
            }
            $actualNames[] = $entry->getFilename();
        }
        sort($actualNames, SORT_STRING);
        $expectedNames = array_keys($expectedDigests);
        sort($expectedNames, SORT_STRING);
        if ($actualNames !== $expectedNames) {
            throw new RuntimeException('Runtime déjà installé différent du manifeste ; aucune modification effectuée.');
        }

        foreach ($expectedDigests as $name => $digest) {
            if (!hash_equals($digest, 'sha256:' . hash_file('sha256', $directory . DIRECTORY_SEPARATOR . $name))) {
                throw new RuntimeException('Runtime déjà installé altéré ; aucune modification effectuée.');
            }
        }

        $executableName = $isWindows ? 'frankenphp.exe' : array_key_first($expectedDigests);
        return new InstalledRuntimeDistribution(
            directory: $directory,
            executablePath: $directory . DIRECTORY_SEPARATOR . $executableName,
            executableDigest: $expectedDigests[$executableName],
            sourceArtifactDigest: $artifactDigest,
            fileDigests: $expectedDigests,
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
