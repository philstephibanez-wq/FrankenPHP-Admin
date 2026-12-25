<?php

declare(strict_types=1);

namespace App\Runtime\Instance;

use JsonException;
use RuntimeException;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

final readonly class RuntimeServiceInstanceRegistry
{
    private const SCHEMA_VERSION = 1;

    public function __construct(
        #[Autowire('%kernel.project_dir%/var/runtime-registry/service-instances.json')]
        private string $registryPath,
    ) {
    }

    /** @return list<RuntimeServiceInstance> */
    public function listInstances(): array
    {
        $lock = $this->acquireLock(LOCK_SH);
        try {
            return $this->readRegistry();
        } finally {
            $this->releaseLock($lock);
        }
    }

    public function getInstance(string $instanceId): RuntimeServiceInstance
    {
        foreach ($this->listInstances() as $instance) {
            if ($instance->id === $instanceId) {
                return $instance;
            }
        }

        throw new RuntimeException(sprintf('Service Instance inconnue : %s.', $instanceId));
    }

    public function register(RuntimeServiceInstance $instance): RuntimeServiceInstance
    {
        $lock = $this->acquireLock(LOCK_EX);
        try {
            $instances = $this->readRegistry();
            foreach ($instances as $existing) {
                if ($existing->id === $instance->id) {
                    if ($existing->toArray() !== $instance->toArray()) {
                        throw new RuntimeException('Collision d’identité Service Instance : métadonnées différentes.');
                    }

                    return $existing;
                }
            }

            $instances[] = $instance;
            $this->writeRegistry($instances);

            return $instance;
        } finally {
            $this->releaseLock($lock);
        }
    }

    /** @return resource */
    private function acquireLock(int $mode)
    {
        $this->ensureRegistryDirectory();
        $handle = fopen($this->registryPath . '.lock', 'c');
        if ($handle === false) {
            throw new RuntimeException('Ouverture du verrou Service Instance impossible.');
        }
        if (!flock($handle, $mode)) {
            fclose($handle);
            throw new RuntimeException('Verrouillage du registre Service Instance impossible.');
        }

        return $handle;
    }

    /** @param resource $handle */
    private function releaseLock($handle): void
    {
        flock($handle, LOCK_UN);
        fclose($handle);
    }

    /** @return list<RuntimeServiceInstance> */
    private function readRegistry(): array
    {
        if (!is_file($this->registryPath)) {
            return [];
        }
        if (!is_readable($this->registryPath)) {
            throw new RuntimeException('Registre Service Instance inaccessible en lecture.');
        }

        try {
            $document = json_decode((string) file_get_contents($this->registryPath), true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new RuntimeException('Registre Service Instance JSON invalide.', 0, $exception);
        }

        if (!is_array($document)
            || array_diff(array_keys($document), ['schema_version', 'instances']) !== []
            || ($document['schema_version'] ?? null) !== self::SCHEMA_VERSION
            || !is_array($document['instances'] ?? null)
            || !array_is_list($document['instances'])) {
            throw new RuntimeException('Structure ou version du registre Service Instance invalide.');
        }

        $instances = [];
        $ids = [];
        foreach ($document['instances'] as $entry) {
            if (!is_array($entry)) {
                throw new RuntimeException('Entrée invalide dans le registre Service Instance.');
            }
            if (array_diff(
                array_keys($entry),
                ['id', 'runtime_target_id', 'runtime_target_reference', 'runtime_id', 'adapter', 'locator', 'registered_at'],
            ) !== []) {
                throw new RuntimeException('Propriété inconnue dans une entrée Service Instance.');
            }
            try {
                $instance = RuntimeServiceInstance::fromArray($entry);
            } catch (\InvalidArgumentException $exception) {
                throw new RuntimeException('Métadonnées Service Instance invalides.', 0, $exception);
            }
            if (isset($ids[$instance->id])) {
                throw new RuntimeException(sprintf('Identifiant Service Instance dupliqué : %s.', $instance->id));
            }
            $ids[$instance->id] = true;
            $instances[] = $instance;
        }

        return $instances;
    }

    /** @param list<RuntimeServiceInstance> $instances */
    private function writeRegistry(array $instances): void
    {
        $document = [
            'schema_version' => self::SCHEMA_VERSION,
            'instances' => array_map(
                static fn (RuntimeServiceInstance $instance): array => $instance->toArray(),
                $instances,
            ),
        ];

        try {
            $json = json_encode(
                $document,
                JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR,
            ) . PHP_EOL;
        } catch (JsonException $exception) {
            throw new RuntimeException('Encodage du registre Service Instance impossible.', 0, $exception);
        }

        $temporaryPath = $this->registryPath . '.' . bin2hex(random_bytes(12)) . '.tmp';
        try {
            $handle = fopen($temporaryPath, 'xb');
            if ($handle === false) {
                throw new RuntimeException('Création du fichier temporaire Service Instance impossible.');
            }
            try {
                @chmod($temporaryPath, 0600);
                $offset = 0;
                $length = strlen($json);
                while ($offset < $length) {
                    $written = fwrite($handle, substr($json, $offset));
                    if ($written === false || $written === 0) {
                        throw new RuntimeException('Écriture incomplète du registre Service Instance.');
                    }
                    $offset += $written;
                }
                if (!fflush($handle)) {
                    throw new RuntimeException('Vidage du registre Service Instance impossible.');
                }
                if (function_exists('fsync')) {
                    fsync($handle);
                }
            } finally {
                fclose($handle);
            }

            if (!rename($temporaryPath, $this->registryPath)) {
                throw new RuntimeException('Remplacement atomique du registre Service Instance impossible.');
            }
        } finally {
            if (is_file($temporaryPath)) {
                unlink($temporaryPath);
            }
        }
    }

    private function ensureRegistryDirectory(): void
    {
        $directory = dirname($this->registryPath);
        if (!is_dir($directory) && !mkdir($directory, 0700, true) && !is_dir($directory)) {
            throw new RuntimeException('Création du répertoire Service Instance impossible.');
        }
        $realDirectory = realpath($directory);
        if ($realDirectory === false || !is_dir($realDirectory) || !is_writable($realDirectory)) {
            throw new RuntimeException('Répertoire Service Instance inaccessible en écriture.');
        }
    }
}
