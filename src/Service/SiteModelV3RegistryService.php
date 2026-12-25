<?php

declare(strict_types=1);

namespace App\Service;

use JsonException;
use RuntimeException;
use stdClass;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Opt-in, independent persistence boundary for Site Model V3 documents.
 *
 * The legacy sites registry is never read, migrated, or overwritten here.
 */
final readonly class SiteModelV3RegistryService
{
    private const REGISTRY_VERSION = 1;

    public function __construct(
        #[Autowire('%kernel.project_dir%/var/sites-v3/registry.json')]
        private string $registryPath,
        private SiteModelV3DomainValidator $validator,
    ) {
    }

    /** @return list<stdClass> */
    public function listDocuments(): array
    {
        $lock = $this->acquireLock(LOCK_SH);
        try {
            return $this->readRegistry()['sites'];
        } finally {
            $this->releaseLock($lock);
        }
    }

    public function getDocument(string $siteId): stdClass
    {
        foreach ($this->listDocuments() as $document) {
            if (($document->site->id ?? null) === $siteId) {
                return $document;
            }
        }

        throw new RuntimeException(sprintf('Site Model V3 inconnu : %s.', $siteId));
    }

    /** @return array<string, bool> Site ID => desired maintenance state. */
    public function listMaintenanceStates(): array
    {
        $lock = $this->acquireLock(LOCK_SH);
        try {
            return $this->readRegistry()['maintenance_states'];
        } finally {
            $this->releaseLock($lock);
        }
    }

    public function setMaintenanceState(string $siteId, bool $enabled): void
    {
        $lock = $this->acquireLock(LOCK_EX);
        try {
            $registry = $this->readRegistry();
            $found = false;
            foreach ($registry['sites'] as $document) {
                if (($document->site->id ?? null) !== $siteId) {
                    continue;
                }
                $found = true;
                if (($document->site->protected ?? false) === true && $enabled) {
                    throw new RuntimeException('Un Site V3 protégé ne peut pas être mis en maintenance.');
                }
                break;
            }
            if (!$found) {
                throw new RuntimeException(sprintf('Site Model V3 inconnu : %s.', $siteId));
            }

            $registry['maintenance_states'][$siteId] = $enabled;
            $this->writeRegistry($registry);
        } finally {
            $this->releaseLock($lock);
        }
    }

    /**
     * Create or update one Site Model V3 document without replacing other Sites.
     */
    public function saveDocument(stdClass $document): void
    {
        $this->assertValidDocument($document);

        $lock = $this->acquireLock(LOCK_EX);
        try {
            $registry = $this->readRegistry();
            $siteId = $document->site->id;
            $updated = false;

            foreach ($registry['sites'] as $index => $existing) {
                if ($existing->site->id !== $siteId) {
                    continue;
                }
                if (($existing->site->protected ?? false) === true
                    && ($document->site->protected ?? false) !== true) {
                    throw new RuntimeException('Un Site V3 protégé ne peut pas perdre sa protection.');
                }
                $registry['sites'][$index] = $document;
                $updated = true;
                break;
            }

            if (!$updated) {
                $registry['sites'][] = $document;
            }

            $this->writeRegistry($registry);
        } finally {
            $this->releaseLock($lock);
        }
    }

    /**
     * Delete one Site Model V3 document and its desired maintenance state.
     *
     * Protected Sites cannot be deleted through this service.
     */
    public function deleteDocument(string $siteId): void
    {
        $lock = $this->acquireLock(LOCK_EX);
        try {
            $registry = $this->readRegistry();
            $found = false;

            foreach ($registry['sites'] as $index => $document) {
                if ($document->site->id !== $siteId) {
                    continue;
                }
                if (($document->site->protected ?? false) === true) {
                    throw new RuntimeException('Un Site V3 protégé ne peut pas être supprimé.');
                }

                array_splice($registry['sites'], $index, 1);
                unset($registry['maintenance_states'][$siteId]);
                $found = true;
                break;
            }

            if (!$found) {
                throw new RuntimeException(sprintf('Site Model V3 inconnu : %s.', $siteId));
            }

            $this->writeRegistry($registry);
        } finally {
            $this->releaseLock($lock);
        }
    }

    private function assertValidDocument(stdClass $document): void
    {
        if (($document->schema_version ?? null) !== 3
            || !is_string($document->site->id ?? null)
            || $document->site->id === '') {
            throw new RuntimeException('Chaque entrée doit être un document Site Model V3 avec un identifiant Site.');
        }

        $errors = $this->validator->validate($document);
        if ($errors !== []) {
            throw new RuntimeException('Site Model V3 invalide : ' . implode(' ', $errors));
        }
    }

    /**
     * Replace the V3 document collection as one atomic operation.
     *
     * @param list<stdClass> $documents
     */
    public function replaceDocuments(array $documents): void
    {
        $lock = $this->acquireLock(LOCK_EX);
        try {
            $current = $this->readRegistry();
            $validated = [];
            $ids = [];
            foreach ($documents as $document) {
                if (!$document instanceof stdClass) {
                    throw new RuntimeException('Chaque entrée du registre doit être un document Site Model V3.');
                }
                $this->assertValidDocument($document);

                $siteId = $document->site->id;
                if (isset($ids[$siteId])) {
                    throw new RuntimeException(sprintf('Identifiant Site dupliqué dans le registre V3 : %s.', $siteId));
                }
                $ids[$siteId] = true;
                $validated[] = $document;
            }

            foreach ($current['sites'] as $existing) {
                if (($existing->site->protected ?? false) !== true) {
                    continue;
                }
                $protectedId = $existing->site->id;
                if (!isset($ids[$protectedId])) {
                    throw new RuntimeException(sprintf('Le Site V3 protégé ne peut pas être supprimé : %s.', $protectedId));
                }
                foreach ($validated as $replacement) {
                    if ($replacement->site->id === $protectedId
                        && ($replacement->site->protected ?? false) !== true) {
                        throw new RuntimeException(sprintf('Le Site V3 protégé ne peut pas perdre sa protection : %s.', $protectedId));
                    }
                }
            }

            $states = [];
            foreach ($current['maintenance_states'] as $siteId => $enabled) {
                if (isset($ids[$siteId])) {
                    $states[$siteId] = $enabled;
                }
            }

            $this->writeRegistry([
                'version' => self::REGISTRY_VERSION,
                'sites' => $validated,
                'maintenance_states' => $states,
            ]);
        } finally {
            $this->releaseLock($lock);
        }
    }

    /** @return array{version:int, sites:list<stdClass>, maintenance_states:array<string,bool>} */
    private function readRegistry(): array
    {
        if (!is_file($this->registryPath)) {
            return ['version' => self::REGISTRY_VERSION, 'sites' => [], 'maintenance_states' => []];
        }
        if (!is_readable($this->registryPath)) {
            throw new RuntimeException('Registre Site Model V3 illisible.');
        }

        try {
            $registry = json_decode(
                (string) file_get_contents($this->registryPath),
                false,
                512,
                JSON_THROW_ON_ERROR,
            );
        } catch (JsonException $exception) {
            throw new RuntimeException('Registre Site Model V3 JSON invalide.', 0, $exception);
        }

        if (!$registry instanceof stdClass
            || ($registry->version ?? null) !== self::REGISTRY_VERSION
            || !is_array($registry->sites ?? null)
            || !(($registry->maintenance_states ?? null) instanceof stdClass)) {
            throw new RuntimeException('Structure ou version du registre Site Model V3 invalide.');
        }

        $sites = [];
        $ids = [];
        foreach ($registry->sites as $document) {
            if (!$document instanceof stdClass || ($document->schema_version ?? null) !== 3
                || !is_string($document->site->id ?? null)) {
                throw new RuntimeException('Document invalide dans le registre Site Model V3.');
            }
            $siteId = $document->site->id;
            if (isset($ids[$siteId])) {
                throw new RuntimeException(sprintf('Identifiant Site dupliqué dans le registre V3 : %s.', $siteId));
            }
            $errors = $this->validator->validate($document);
            if ($errors !== []) {
                throw new RuntimeException('Document Site Model V3 corrompu : ' . implode(' ', $errors));
            }
            $ids[$siteId] = true;
            $sites[] = $document;
        }

        $states = [];
        foreach (get_object_vars($registry->maintenance_states) as $siteId => $enabled) {
            if (!isset($ids[$siteId]) || !is_bool($enabled)) {
                throw new RuntimeException('État de maintenance orphelin ou invalide dans le registre V3.');
            }
            $states[$siteId] = $enabled;
        }

        return ['version' => self::REGISTRY_VERSION, 'sites' => $sites, 'maintenance_states' => $states];
    }

    /** @param array{version:int, sites:list<stdClass>, maintenance_states:array<string,bool>} $registry */
    private function writeRegistry(array $registry): void
    {
        $directory = dirname($this->registryPath);
        if (!is_dir($directory) && !mkdir($directory, 0700, true) && !is_dir($directory)) {
            throw new RuntimeException('Création du répertoire du registre Site Model V3 impossible.');
        }

        try {
            $json = json_encode([
                'version' => $registry['version'],
                'sites' => $registry['sites'],
                'maintenance_states' => (object) $registry['maintenance_states'],
            ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . PHP_EOL;
        } catch (JsonException $exception) {
            throw new RuntimeException('Sérialisation du registre Site Model V3 impossible.', 0, $exception);
        }

        $temporary = $this->registryPath . '.' . bin2hex(random_bytes(8)) . '.tmp';
        try {
            $handle = fopen($temporary, 'xb');
            if ($handle === false) {
                throw new RuntimeException('Création du fichier temporaire V3 impossible.');
            }
            try {
                $length = strlen($json);
                $offset = 0;
                while ($offset < $length) {
                    $written = fwrite($handle, substr($json, $offset));
                    if ($written === false || $written === 0) {
                        throw new RuntimeException('Écriture incomplète du registre Site Model V3.');
                    }
                    $offset += $written;
                }
                if (!fflush($handle)) {
                    throw new RuntimeException('Synchronisation du registre Site Model V3 impossible.');
                }
                if (function_exists('fsync') && !fsync($handle)) {
                    throw new RuntimeException('Synchronisation disque du registre Site Model V3 impossible.');
                }
            } finally {
                fclose($handle);
            }
            if (!rename($temporary, $this->registryPath)) {
                throw new RuntimeException('Remplacement atomique du registre Site Model V3 impossible.');
            }
        } finally {
            if (is_file($temporary)) {
                @unlink($temporary);
            }
        }
    }

    /** @return resource */
    private function acquireLock(int $mode): mixed
    {
        $directory = dirname($this->registryPath);
        if (!is_dir($directory) && !mkdir($directory, 0700, true) && !is_dir($directory)) {
            throw new RuntimeException('Création du répertoire de verrouillage V3 impossible.');
        }
        $handle = fopen($this->registryPath . '.lock', 'c');
        if ($handle === false) {
            throw new RuntimeException('Ouverture du verrou du registre Site Model V3 impossible.');
        }
        if (!flock($handle, $mode)) {
            fclose($handle);
            throw new RuntimeException('Verrouillage du registre Site Model V3 impossible.');
        }

        return $handle;
    }

    /** @param resource $handle */
    private function releaseLock(mixed $handle): void
    {
        flock($handle, LOCK_UN);
        fclose($handle);
    }
}
