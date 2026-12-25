<?php

declare(strict_types=1);

namespace App\Runtime\Distribution;

use App\Platform\Model\PlatformInfo;
use App\Platform\Model\OperatingSystem;
use App\Platform\Process\ProcessExecutorInterface;
use JsonException;
use RuntimeException;

final readonly class FrankenPhpRuntimeInspector
{
    public function __construct(
        private ProcessExecutorInterface $processExecutor,
    ) {
    }

    public function inspect(
        AcquiredDistribution $distribution,
        string $executablePath,
        string $expectedFrankenPhpVersion,
        PlatformInfo $platform,
        ?VerifiedDistributionExtraction $extraction = null,
    ): RuntimeInspection {
        if ($distribution->verification !== DistributionVerificationState::ATTESTATION_VERIFIED) {
            throw new RuntimeException('Inspection refusée : l’attestation de l’artefact doit être vérifiée.');
        }
        if (!is_file($distribution->path) || !is_readable($distribution->path)) {
            throw new RuntimeException('L’artefact staging est absent ou illisible.');
        }

        $artifactDigest = 'sha256:' . hash_file('sha256', $distribution->path);
        if (!hash_equals($distribution->digest, $artifactDigest)) {
            throw new RuntimeException('L’artefact staging a été modifié après vérification.');
        }

        $artifactRealPath = realpath($distribution->path);
        $executablePath = realpath($executablePath);
        if ($artifactRealPath === false || $executablePath === false) {
            throw new RuntimeException('Le chemin de l’artefact ou du binaire FrankenPHP est invalide.');
        }

        if ($platform->operatingSystem === OperatingSystem::WINDOWS) {
            $this->assertWindowsExtraction($distribution, $executablePath, $extraction);
        } elseif ($executablePath !== $artifactRealPath || $extraction !== null) {
            throw new RuntimeException('Sur cette plateforme, le binaire inspecté doit être exactement l’artefact attesté.');
        }

        return $this->probeExecutable(
            $executablePath,
            $expectedFrankenPhpVersion,
            $platform,
            $artifactDigest,
        );
    }

    public function inspectInstalled(
        InstalledRuntimeDistribution $installed,
        RuntimeInspection $sourceInspection,
        string $expectedFrankenPhpVersion,
        PlatformInfo $platform,
    ): RuntimeInspection {
        if ($sourceInspection->verification !== DistributionVerificationState::ATTESTATION_VERIFIED
            || !hash_equals($sourceInspection->artifactDigest, $installed->sourceArtifactDigest)) {
            throw new RuntimeException('Inspection post-installation refusée : provenance attestée incohérente.');
        }

        $directory = realpath($installed->directory);
        $executable = realpath($installed->executablePath);
        if ($directory === false || $executable === false || !is_dir($directory)
            || !str_starts_with($executable, rtrim($directory, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR)
            || !is_file($executable) || !is_readable($executable)) {
            throw new RuntimeException('Le runtime installé est absent ou sort de son répertoire.');
        }

        $isWindows = $platform->operatingSystem === OperatingSystem::WINDOWS;
        if ($isWindows && basename($executable) !== 'frankenphp.exe') {
            throw new RuntimeException('Le runtime Windows installé ne contient pas le binaire attendu.');
        }
        if (!$isWindows && !is_executable($executable)) {
            throw new RuntimeException('Le binaire Unix installé ne possède pas le droit d’exécution.');
        }

        $actualNames = [];
        foreach (new \FilesystemIterator($directory, \FilesystemIterator::SKIP_DOTS) as $entry) {
            if (!$entry->isFile() || $entry->isLink()) {
                throw new RuntimeException('Le runtime installé contient un élément inattendu.');
            }
            $actualNames[] = $entry->getFilename();
        }
        sort($actualNames, SORT_STRING);
        $expectedNames = array_keys($installed->fileDigests);
        sort($expectedNames, SORT_STRING);
        if ($actualNames !== $expectedNames) {
            throw new RuntimeException('Le contenu du runtime installé diffère du manifeste validé.');
        }

        foreach ($installed->fileDigests as $name => $digest) {
            if (preg_match('/\A[A-Za-z0-9][A-Za-z0-9._+-]{0,127}\z/', $name) !== 1
                || str_contains($name, '..')
                || preg_match('/\Asha256:[a-f0-9]{64}\z/', $digest) !== 1) {
                throw new RuntimeException('Manifeste du runtime installé invalide.');
            }
            $path = $directory . DIRECTORY_SEPARATOR . $name;
            if (!is_file($path) || is_link($path)
                || !hash_equals($digest, 'sha256:' . hash_file('sha256', $path))) {
                throw new RuntimeException('Un fichier du runtime installé ne correspond plus au manifeste.');
            }
        }

        $executableDigest = 'sha256:' . hash_file('sha256', $executable);
        if (!hash_equals($installed->executableDigest, $executableDigest)
            || !hash_equals($sourceInspection->executableDigest, $executableDigest)
            || $sourceInspection->operatingSystem !== $platform->operatingSystem
            || $sourceInspection->architecture !== $platform->architecture) {
            throw new RuntimeException('Le binaire installé ne correspond pas au binaire ou à la plateforme inspectée avant installation.');
        }

        $installedInspection = $this->probeExecutable(
            $executable,
            $expectedFrankenPhpVersion,
            $platform,
            $sourceInspection->artifactDigest,
        );
        if ($installedInspection->phpVersion !== $sourceInspection->phpVersion
            || $installedInspection->phpVersionId !== $sourceInspection->phpVersionId
            || $installedInspection->threadSafe !== $sourceInspection->threadSafe
            || $installedInspection->phpSapi !== $sourceInspection->phpSapi
            || $installedInspection->extensions !== $sourceInspection->extensions) {
            throw new RuntimeException('Le runtime installé ne reproduit pas les caractéristiques PHP vérifiées avant installation.');
        }

        return $installedInspection;
    }

    private function assertWindowsExtraction(
        AcquiredDistribution $distribution,
        string $executablePath,
        ?VerifiedDistributionExtraction $extraction,
    ): void {
        $extractionDirectory = $extraction !== null ? realpath($extraction->directory) : false;
        if ($extraction === null
            || $extractionDirectory === false
            || !is_dir($extractionDirectory)
            || !hash_equals($distribution->digest, $extraction->sourceArtifactDigest)
            || realpath($extraction->executablePath) !== $executablePath
            || basename($executablePath) !== 'frankenphp.exe'
            || !str_starts_with($executablePath, rtrim($extractionDirectory, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR)
            || !isset($extraction->fileDigests['frankenphp.exe'])
            || !hash_equals($extraction->fileDigests['frankenphp.exe'], $extraction->executableDigest)) {
            throw new RuntimeException('Inspection Windows refusée : extraction attestée absente ou incohérente.');
        }

        foreach ($extraction->fileDigests as $name => $digest) {
            $path = $extractionDirectory . DIRECTORY_SEPARATOR . $name;
            if (!is_file($path) || is_link($path)
                || !hash_equals($digest, 'sha256:' . hash_file('sha256', $path))) {
                throw new RuntimeException('Le manifeste de l’extraction Windows ne correspond plus aux fichiers.');
            }
        }
    }

    private function probeExecutable(
        string $executablePath,
        string $expectedFrankenPhpVersion,
        PlatformInfo $platform,
        string $artifactDigest,
    ): RuntimeInspection {
        if (!is_file($executablePath) || !is_readable($executablePath)) {
            throw new RuntimeException('Le binaire FrankenPHP à inspecter est absent ou illisible.');
        }

        if ($platform->operatingSystem->value !== 'windows' && !is_executable($executablePath)) {
            throw new RuntimeException('Le binaire FrankenPHP n’est pas exécutable.');
        }

        $executableDigest = 'sha256:' . hash_file('sha256', $executablePath);

        $versionResult = $this->processExecutor->run([$executablePath, 'version'], timeout: 20.0);
        if (!$versionResult->isSuccessful()) {
            throw new RuntimeException('La commande FrankenPHP version a échoué : ' . trim($versionResult->stderr));
        }

        $versionOutput = trim($versionResult->stdout . "\n" . $versionResult->stderr);
        if (preg_match('/FrankenPHP\s+v?([0-9]+\.[0-9]+\.[0-9]+)/i', $versionOutput, $versionMatches) !== 1) {
            throw new RuntimeException('La version FrankenPHP ne peut pas être identifiée dans la sortie du binaire.');
        }

        $frankenPhpVersion = $versionMatches[1];
        if ($frankenPhpVersion !== $expectedFrankenPhpVersion) {
            throw new RuntimeException(sprintf(
                'Version FrankenPHP inattendue : attendue %s, détectée %s.',
                $expectedFrankenPhpVersion,
                $frankenPhpVersion
            ));
        }

        $phpProbe = 'echo json_encode(['
            . "'version' => PHP_VERSION,"
            . "'version_id' => PHP_VERSION_ID,"
            . "'zts' => PHP_ZTS,"
            . "'sapi' => PHP_SAPI,"
            . "'extensions' => get_loaded_extensions(),"
            . '], JSON_THROW_ON_ERROR);';

        $phpResult = $this->processExecutor->run(
            [$executablePath, 'php-cli', '-r', $phpProbe],
            timeout: 20.0,
        );

        if (!$phpResult->isSuccessful()) {
            throw new RuntimeException('La commande FrankenPHP php-cli a échoué : ' . trim($phpResult->stderr));
        }

        try {
            $phpData = json_decode(trim($phpResult->stdout), true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new RuntimeException('La sonde PHP embarquée a retourné un JSON invalide.', 0, $exception);
        }

        if (!is_array($phpData)
            || !is_string($phpData['version'] ?? null)
            || !is_int($phpData['version_id'] ?? null)
            || !is_bool($phpData['zts'] ?? null)
            || !is_string($phpData['sapi'] ?? null)
            || !is_array($phpData['extensions'] ?? null)) {
            throw new RuntimeException('La sonde PHP embarquée ne respecte pas le contrat attendu.');
        }

        $extensions = [];
        foreach ($phpData['extensions'] as $extension) {
            if (is_string($extension)) {
                $extensions[] = strtolower($extension);
            }
        }

        sort($extensions, SORT_STRING);

        return new RuntimeInspection(
            frankenPhpVersion: $frankenPhpVersion,
            phpVersion: $phpData['version'],
            phpVersionId: $phpData['version_id'],
            threadSafe: $phpData['zts'],
            phpSapi: $phpData['sapi'],
            operatingSystem: $platform->operatingSystem,
            architecture: $platform->architecture,
            extensions: array_values(array_unique($extensions)),
            artifactDigest: $artifactDigest,
            executableDigest: $executableDigest,
            executablePath: $executablePath,
        );
    }
}
