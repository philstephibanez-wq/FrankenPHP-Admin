<?php

declare(strict_types=1);

namespace App\Service;

use App\Platform\Filesystem\ApplicationPathResolver;
use RuntimeException;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

final class SiteRegistryService
{
    private const AVAILABILITIES = ['ON', 'OFF'];

    private readonly string $registryPath;

    public function __construct(
        #[Autowire('%env(SITES_REGISTRY_PATH)%')]
        string $registryPath,
        ApplicationPathResolver $pathResolver,
    ) {
        $this->registryPath = $pathResolver->resolve($registryPath);
    }

    public function listSites(): array
    {
        $lock = $this->acquireLock(LOCK_SH);
        try {
            return $this->readRegistry()['sites'];
        } finally {
            $this->releaseLock($lock);
        }
    }

    public function getSite(string $id): array
    {
        foreach ($this->listSites() as $site) {
            if (($site['id'] ?? null) === $id) {
                return $site;
            }
        }
        throw new RuntimeException(sprintf('Site inconnu : %s', $id));
    }

    public function setConfiguration(string $id, string $availability, bool $maintenanceEnabled): array
    {
        if (!in_array($availability, self::AVAILABILITIES, true)) {
            throw new RuntimeException('Disponibilité non autorisée.');
        }

        $lock = $this->acquireLock(LOCK_EX);
        try {
            $registry = $this->readRegistry();
            $found = false;
            foreach ($registry['sites'] as &$site) {
                if (($site['id'] ?? null) !== $id) {
                    continue;
                }
                $found = true;
                if (($site['protected'] ?? false) === true
                    && ($availability !== 'ON' || $maintenanceEnabled)) {
                    throw new RuntimeException('Le site protégé doit rester ON, hors maintenance.');
                }
                $site['availability'] = $availability;
                $site['maintenance_enabled'] = $maintenanceEnabled;
                unset($site['state']);
                break;
            }
            unset($site);
            if (!$found) {
                throw new RuntimeException(sprintf('Site inconnu : %s', $id));
            }
            $this->writeRegistry($registry);
            foreach ($registry['sites'] as $site) {
                if (($site['id'] ?? null) === $id) {
                    return $site;
                }
            }
            throw new RuntimeException('Site introuvable après modification.');
        } finally {
            $this->releaseLock($lock);
        }
    }

    /** Compatibilité avec les anciens messages Messenger. */
    public function setState(string $id, string $state): array
    {
        $current = $this->getSite($id);
        $maintenance = (bool) ($current['maintenance_enabled'] ?? false);
        if ($state === 'MAINTENANCE') {
            return $this->setConfiguration($id, 'ON', true);
        }
        if (!in_array($state, self::AVAILABILITIES, true)) {
            throw new RuntimeException('Ancien état non autorisé.');
        }
        return $this->setConfiguration($id, $state, $maintenance);
    }

    private function acquireLock(int $mode)
    {
        $handle = fopen($this->registryPath . '.lock', 'c');
        if ($handle === false) {
            throw new RuntimeException('Ouverture du verrou du registre impossible.');
        }
        if (!flock($handle, $mode)) {
            fclose($handle);
            throw new RuntimeException('Verrouillage du registre impossible.');
        }
        return $handle;
    }

    private function releaseLock($handle): void
    {
        flock($handle, LOCK_UN);
        fclose($handle);
    }

    private function readRegistry(): array
    {
        if (!is_file($this->registryPath) || !is_readable($this->registryPath)) {
            throw new RuntimeException('Registre des sites inaccessible.');
        }
        try {
            $registry = json_decode((string) file_get_contents($this->registryPath), true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException $exception) {
            throw new RuntimeException('Registre JSON invalide.', 0, $exception);
        }
        if (!is_array($registry) || !isset($registry['version'], $registry['sites']) || !is_array($registry['sites'])) {
            throw new RuntimeException('Structure du registre invalide.');
        }
        return $registry;
    }

    private function writeRegistry(array $registry): void
    {
        try {
            $json = json_encode($registry, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . PHP_EOL;
        } catch (\JsonException $exception) {
            throw new RuntimeException('Encodage du registre impossible.', 0, $exception);
        }
        $temporary = $this->registryPath . '.' . bin2hex(random_bytes(8)) . '.tmp';
        try {
            if (file_put_contents($temporary, $json, LOCK_EX) === false) {
                throw new RuntimeException('Écriture temporaire du registre impossible.');
            }
            if (!rename($temporary, $this->registryPath)) {
                throw new RuntimeException('Remplacement atomique du registre impossible.');
            }
        } finally {
            if (is_file($temporary)) {
                @unlink($temporary);
            }
        }
    }
}
