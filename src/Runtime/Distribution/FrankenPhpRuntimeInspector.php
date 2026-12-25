<?php

declare(strict_types=1);

namespace App\Runtime\Distribution;

use App\Platform\Model\PlatformInfo;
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
        $executableRealPath = realpath($executablePath);
        if ($artifactRealPath === false || $executableRealPath === false) {
            throw new RuntimeException('Le chemin de l’artefact ou du binaire FrankenPHP est invalide.');
        }

        if ($platform->operatingSystem->value === 'windows') {
            $extractionDirectory = $extraction !== null ? realpath($extraction->directory) : false;
            if ($extraction === null
                || $extractionDirectory === false
                || !is_dir($extractionDirectory)
                || !hash_equals($distribution->digest, $extraction->sourceArtifactDigest)
                || realpath($extraction->executablePath) !== $executableRealPath
                || basename($executableRealPath) !== 'frankenphp.exe'
                || !str_starts_with($executableRealPath, rtrim($extractionDirectory, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR)
                || !isset($extraction->fileDigests['frankenphp.exe'])
                || !hash_equals($extraction->fileDigests['frankenphp.exe'], $extraction->executableDigest)) {
                throw new RuntimeException('Inspection Windows refusée : extraction attestée absente ou incohérente.');
            }

            $executableDigest = 'sha256:' . hash_file('sha256', $executableRealPath);
            if (!hash_equals($extraction->executableDigest, $executableDigest)) {
                throw new RuntimeException('Le binaire extrait a changé depuis la vérification de l’archive.');
            }
        } elseif ($executableRealPath !== $artifactRealPath || $extraction !== null) {
            throw new RuntimeException('Sur cette plateforme, le binaire inspecté doit être exactement l’artefact attesté.');
        }

        if (!is_file($executableRealPath) || !is_readable($executableRealPath)) {
            throw new RuntimeException('Le binaire FrankenPHP à inspecter est absent ou illisible.');
        }

        if ($platform->operatingSystem->value !== 'windows' && !is_executable($executableRealPath)) {
            throw new RuntimeException('Le binaire FrankenPHP n’est pas exécutable.');
        }

        $executableDigest = 'sha256:' . hash_file('sha256', $executableRealPath);

        $versionResult = $this->processExecutor->run([$executableRealPath, 'version'], timeout: 20.0);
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
            [$executableRealPath, 'php-cli', '-r', $phpProbe],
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
