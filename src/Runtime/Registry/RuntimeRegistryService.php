<?php

declare(strict_types=1);

namespace App\Runtime\Registry;

use App\Runtime\Distribution\RuntimeInspection;
use App\Runtime\Distribution\DistributionVerificationState;
use DateTimeImmutable;
use JsonException;
use RuntimeException;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

final readonly class RuntimeRegistryService
{
    private const SCHEMA_VERSION = 1;

    public function __construct(
        #[Autowire('%kernel.project_dir%/var/runtime-registry/runtimes.json')]
        private string $registryPath,
    ) {
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function listRuntimes(): array
    {
        $lock = $this->acquireLock(LOCK_SH);
        try {
            return $this->readRegistry()['runtimes'];
        } finally {
            $this->releaseLock($lock);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function getRuntime(string $runtimeId): array
    {
        foreach ($this->listRuntimes() as $runtime) {
            if (($runtime['id'] ?? null) === $runtimeId) {
                return $runtime;
            }
        }

        throw new RuntimeException(sprintf('Runtime inconnu : %s', $runtimeId));
    }

    /**
     * @return array<string, mixed>
     */
    public function register(RuntimeInspection $inspection, string $candidateId): array
    {
        if ($inspection->verification !== DistributionVerificationState::ATTESTATION_VERIFIED) {
            throw new RuntimeException('Enregistrement refusé : le runtime doit provenir d’un artefact attesté.');
        }

        if (trim($candidateId) === '') {
            throw new RuntimeException('L’identifiant du candidat de distribution est obligatoire.');
        }

        $executablePath = realpath($inspection->executablePath);
        if ($executablePath === false || !is_file($executablePath) || !is_readable($executablePath)) {
            throw new RuntimeException('Le binaire FrankenPHP inspecté est absent ou illisible.');
        }

        $actualExecutableDigest = 'sha256:' . hash_file('sha256', $executablePath);
        if (!hash_equals($inspection->executableDigest, $actualExecutableDigest)) {
            throw new RuntimeException('Le binaire FrankenPHP a changé depuis son inspection ; enregistrement refusé.');
        }

        if (preg_match('/\A[0-9]+\.[0-9]+\.[0-9]+\z/', $inspection->phpVersion) !== 1
            || preg_match('/\A[0-9]+\.[0-9]+\.[0-9]+\z/', $inspection->frankenPhpVersion) !== 1
            || preg_match('/\Asha256:[a-f0-9]{64}\z/', $inspection->artifactDigest) !== 1) {
            throw new RuntimeException('Les métadonnées de runtime inspectées sont invalides.');
        }

        $runtimeId = 'runtime-' . substr(hash('sha256', implode('|', [
            $inspection->artifactDigest,
            $inspection->executableDigest,
            $inspection->operatingSystem->value,
            $inspection->architecture->value,
            $inspection->phpVersion,
        ])), 0, 32);

        $runtime = [
            'id' => $runtimeId,
            'schema_version' => self::SCHEMA_VERSION,
            'candidate_id' => $candidateId,
            'distribution_kind' => 'native_binary',
            'frankenphp_version' => $inspection->frankenPhpVersion,
            'php_version' => $inspection->phpVersion,
            'php_version_id' => $inspection->phpVersionId,
            'thread_safe' => $inspection->threadSafe,
            'php_sapi' => $inspection->phpSapi,
            'operating_system' => $inspection->operatingSystem->value,
            'architecture' => $inspection->architecture->value,
            'executable_path' => $executablePath,
            'artifact_digest' => $inspection->artifactDigest,
            'executable_digest' => $inspection->executableDigest,
            'verification' => 'attestation_verified',
            'extensions' => array_values(array_unique(array_map('strtolower', $inspection->extensions))),
            'registered_at' => (new DateTimeImmutable())->format(DATE_ATOM),
        ];

        sort($runtime['extensions'], SORT_STRING);

        $lock = $this->acquireLock(LOCK_EX);
        try {
            $registry = $this->readRegistry();
            foreach ($registry['runtimes'] as $existing) {
                if (($existing['id'] ?? null) !== $runtimeId) {
                    continue;
                }

                $existingComparable = $existing;
                $runtimeComparable = $runtime;
                unset($existingComparable['registered_at'], $runtimeComparable['registered_at']);
                if ($existingComparable !== $runtimeComparable) {
                    throw new RuntimeException('Collision d’identité runtime : les métadonnées existantes diffèrent.');
                }

                return $existing;
            }

            $registry['runtimes'][] = $runtime;
            $this->writeRegistry($registry);

            return $runtime;
        } finally {
            $this->releaseLock($lock);
        }
    }

    /**
     * @return resource
     */
    private function acquireLock(int $mode)
    {
        $this->ensureRegistryDirectory();
        $lockPath = $this->registryPath . '.lock';
        $handle = fopen($lockPath, 'c');
        if ($handle === false) {
            throw new RuntimeException('Ouverture du verrou du registre runtime impossible.');
        }

        if (!flock($handle, $mode)) {
            fclose($handle);
            throw new RuntimeException('Verrouillage du registre runtime impossible.');
        }

        return $handle;
    }

    /**
     * @param resource $handle
     */
    private function releaseLock($handle): void
    {
        flock($handle, LOCK_UN);
        fclose($handle);
    }

    /**
     * @return array{schema_version: int, runtimes: list<array<string, mixed>>}
     */
    private function readRegistry(): array
    {
        if (!is_file($this->registryPath)) {
            return ['schema_version' => self::SCHEMA_VERSION, 'runtimes' => []];
        }

        if (!is_readable($this->registryPath)) {
            throw new RuntimeException('Registre runtime inaccessible en lecture.');
        }

        try {
            $registry = json_decode((string) file_get_contents($this->registryPath), true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new RuntimeException('Registre runtime JSON invalide.', 0, $exception);
        }

        if (!is_array($registry)
            || ($registry['schema_version'] ?? null) !== self::SCHEMA_VERSION
            || !is_array($registry['runtimes'] ?? null)) {
            throw new RuntimeException('Structure ou version du registre runtime invalide.');
        }

        foreach ($registry['runtimes'] as $runtime) {
            if (!is_array($runtime) || !is_string($runtime['id'] ?? null)) {
                throw new RuntimeException('Entrée invalide dans le registre runtime.');
            }
        }

        return [
            'schema_version' => self::SCHEMA_VERSION,
            'runtimes' => array_values($registry['runtimes']),
        ];
    }

    /**
     * @param array{schema_version: int, runtimes: list<array<string, mixed>>} $registry
     */
    private function writeRegistry(array $registry): void
    {
        try {
            $json = json_encode(
                $registry,
                JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR,
            ) . PHP_EOL;
        } catch (JsonException $exception) {
            throw new RuntimeException('Encodage du registre runtime impossible.', 0, $exception);
        }

        $temporaryPath = $this->registryPath . '.' . bin2hex(random_bytes(12)) . '.tmp';
        try {
            $handle = fopen($temporaryPath, 'xb');
            if ($handle === false) {
                throw new RuntimeException('Création du fichier temporaire runtime impossible.');
            }

            try {
                @chmod($temporaryPath, 0600);
                $offset = 0;
                $length = strlen($json);
                while ($offset < $length) {
                    $written = fwrite($handle, substr($json, $offset));
                    if ($written === false || $written === 0) {
                        throw new RuntimeException('Écriture incomplète du registre runtime.');
                    }
                    $offset += $written;
                }

                if (!fflush($handle)) {
                    throw new RuntimeException('Vidage du registre runtime impossible.');
                }
                if (function_exists('fsync')) {
                    fsync($handle);
                }
            } finally {
                fclose($handle);
            }

            if (!rename($temporaryPath, $this->registryPath)) {
                throw new RuntimeException('Remplacement atomique du registre runtime impossible.');
            }
        } finally {
            if (is_file($temporaryPath)) {
                unlink($temporaryPath);
            }
        }
    }

    private function ensureRegistryDirectory(): string
    {
        $directory = dirname($this->registryPath);
        if (!is_dir($directory) && !mkdir($directory, 0700, true) && !is_dir($directory)) {
            throw new RuntimeException('Création du répertoire du registre runtime impossible.');
        }

        $realDirectory = realpath($directory);
        if ($realDirectory === false || !is_dir($realDirectory) || !is_writable($realDirectory)) {
            throw new RuntimeException('Répertoire du registre runtime inaccessible en écriture.');
        }

        return $realDirectory;
    }
}
