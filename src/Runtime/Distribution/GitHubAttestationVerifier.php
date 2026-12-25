<?php

declare(strict_types=1);

namespace App\Runtime\Distribution;

use App\Platform\Model\OperatingSystem;
use App\Platform\Process\ExecutableResolver;
use App\Platform\Process\ProcessExecutorInterface;
use JsonException;
use RuntimeException;

final readonly class GitHubAttestationVerifier
{
    private const PUBLISHER_REPOSITORY = 'php/frankenphp';
    private const SLSA_PROVENANCE_V1 = 'https://slsa.dev/provenance/v1';

    public function __construct(
        private ExecutableResolver $executableResolver,
        private ProcessExecutorInterface $processExecutor,
        private ?string $ghExecutable = null,
    ) {
    }

    public function verify(AcquiredDistribution $distribution): AcquiredDistribution
    {
        if ($distribution->verification !== DistributionVerificationState::CHECKSUM_VERIFIED) {
            throw new RuntimeException('La vérification d’attestation exige un artefact dont le SHA-256 a déjà été contrôlé.');
        }

        if (!is_file($distribution->path) || !is_readable($distribution->path)) {
            throw new RuntimeException('Le fichier staging est absent ou illisible.');
        }

        $actualDigest = 'sha256:' . hash_file('sha256', $distribution->path);
        if (!hash_equals($distribution->digest, $actualDigest)) {
            throw new RuntimeException('Le fichier staging a changé depuis le contrôle SHA-256.');
        }

        $gh = $this->ghExecutable ?? $this->executableResolver->resolve('gh');
        if ($gh === null) {
            throw new RuntimeException('GitHub CLI (gh) est requis pour vérifier les attestations.');
        }

        $versionResult = $this->processExecutor->run([$gh, '--version'], timeout: 10.0);
        if (!$versionResult->isSuccessful()
            || preg_match('/\\bgh version ([0-9]+\\.[0-9]+\\.[0-9]+)/', $versionResult->stdout, $versionMatches) !== 1
            || version_compare($versionMatches[1], '2.102.0', '<')) {
            throw new RuntimeException('GitHub CLI >= 2.102.0 est requis pour une vérification sûre du workflow signataire.');
        }

        $process = $this->processExecutor->run([
            $gh,
            'attestation',
            'verify',
            $distribution->path,
            '--repo',
            self::PUBLISHER_REPOSITORY,
            '--signer-workflow',
            $this->signerWorkflow($distribution->operatingSystem),
            '--predicate-type',
            self::SLSA_PROVENANCE_V1,
            '--format',
            'json',
        ], timeout: 120.0);

        if (!$process->isSuccessful()) {
            throw new RuntimeException(sprintf(
                'Échec de la vérification cryptographique GitHub : %s',
                trim($process->stderr) !== '' ? trim($process->stderr) : 'aucun détail fourni par gh.'
            ));
        }

        try {
            $attestations = json_decode($process->stdout, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new RuntimeException('GitHub CLI a retourné un résultat JSON invalide.', 0, $exception);
        }

        if (!is_array($attestations) || $attestations === []) {
            throw new RuntimeException('Aucune attestation vérifiée n’a été retournée par GitHub CLI.');
        }

        $matchingSubjectFound = false;
        foreach ($attestations as $entry) {
            if (!is_array($entry)) {
                continue;
            }

            $statement = $entry['verificationResult']['statement'] ?? null;
            $subjects = is_array($statement) ? ($statement['subject'] ?? null) : null;
            if (!is_array($subjects)) {
                continue;
            }

            foreach ($subjects as $subject) {
                $sha256 = is_array($subject) ? ($subject['digest']['sha256'] ?? null) : null;
                if (is_string($sha256) && hash_equals(substr($distribution->digest, 7), strtolower($sha256))) {
                    $matchingSubjectFound = true;
                    break 2;
                }
            }
        }

        if (!$matchingSubjectFound) {
            throw new RuntimeException('L’attestation vérifiée ne référence pas le digest exact de l’artefact staging.');
        }

        return $distribution->withVerification(DistributionVerificationState::ATTESTATION_VERIFIED);
    }

    private function signerWorkflow(OperatingSystem $operatingSystem): string
    {
        return match ($operatingSystem) {
            OperatingSystem::LINUX,
            OperatingSystem::MACOS => 'php/frankenphp/.github/workflows/static.yaml',
            OperatingSystem::WINDOWS => 'php/frankenphp/.github/workflows/windows.yaml',
            OperatingSystem::UNKNOWN => throw new RuntimeException('Impossible de vérifier une attestation pour une plateforme inconnue.'),
        };
    }
}
