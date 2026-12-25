<?php

declare(strict_types=1);

namespace App\Service;

use App\Platform\Filesystem\ApplicationPathResolver;
use DateTimeImmutable;
use DateTimeZone;
use RuntimeException;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Process\Process;
use Throwable;

final class SiteDeploymentService
{
    private const ALLOWED_SITE = 'demo';
    private const AVAILABILITIES = ['ON', 'OFF'];

    private readonly string $deployPath;

    public function __construct(
        private readonly SiteRegistryService $registry,
        #[Autowire('%env(CADDY_DEPLOY_PATH)%')]
        string $deployPath,
        ApplicationPathResolver $pathResolver,
    ) {
        $this->deployPath = $pathResolver->resolve($deployPath);
    }

    public function applyConfiguration(string $siteId, string $availability, bool $maintenanceEnabled): array
    {
        if ($siteId !== self::ALLOWED_SITE) {
            throw new RuntimeException('Ce site ne fait pas partie du périmètre de déploiement autorisé.');
        }
        if (!in_array($availability, self::AVAILABILITIES, true)) {
            throw new RuntimeException('Disponibilité demandée non autorisée.');
        }

        $lock = fopen(rtrim($this->deployPath, '/\\') . DIRECTORY_SEPARATOR . 'application.lock', 'c');
        if ($lock === false) {
            throw new RuntimeException('Verrou de déploiement inaccessible.');
        }
        if (!flock($lock, LOCK_EX)) {
            fclose($lock);
            throw new RuntimeException('Verrouillage du déploiement impossible.');
        }
        try {
            return $this->executeConfiguration($siteId, $availability, $maintenanceEnabled);
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    /** Compatibilité des anciens messages Messenger déjà sérialisés. */
    public function transition(string $siteId, string $state): array
    {
        $current = $this->registry->getSite($siteId);
        $maintenance = (bool) ($current['maintenance_enabled'] ?? false);
        if ($state === 'MAINTENANCE') {
            return $this->applyConfiguration($siteId, 'ON', true);
        }
        if (!in_array($state, self::AVAILABILITIES, true)) {
            throw new RuntimeException('Ancien état demandé non autorisé.');
        }
        return $this->applyConfiguration($siteId, $state, $maintenance);
    }

    private function executeConfiguration(string $siteId, string $availability, bool $maintenanceEnabled): array
    {
        $site = $this->registry->getSite($siteId);
        $previousAvailability = (string) ($site['availability'] ?? 'OFF');
        $previousMaintenance = (bool) ($site['maintenance_enabled'] ?? false);
        if (($site['protected'] ?? false) === true) {
            throw new RuntimeException('Le site est protégé.');
        }
        if ($previousAvailability === $availability && $previousMaintenance === $maintenanceEnabled) {
            return [
                'success' => true,
                'changed' => false,
                'site_id' => $siteId,
                'previous_availability' => $previousAvailability,
                'availability' => $availability,
                'previous_maintenance_enabled' => $previousMaintenance,
                'maintenance_enabled' => $maintenanceEnabled,
            ];
        }

        $applied = false;
        $registryUpdated = false;
        try {
            $output = $this->runInstaller($availability, $maintenanceEnabled);
            $applied = true;
            $updatedSite = $this->registry->setConfiguration($siteId, $availability, $maintenanceEnabled);
            $registryUpdated = true;
            $this->appendJournal([
                'timestamp' => $this->timestamp(),
                'site_id' => $siteId,
                'previous_state' => $this->describe($previousAvailability, $previousMaintenance),
                'requested_state' => $this->describe($availability, $maintenanceEnabled),
                'previous_availability' => $previousAvailability,
                'requested_availability' => $availability,
                'previous_maintenance_enabled' => $previousMaintenance,
                'requested_maintenance_enabled' => $maintenanceEnabled,
                'result' => 'SUCCESS',
            ]);
            return [
                'success' => true,
                'changed' => true,
                'site' => $updatedSite,
                'previous_availability' => $previousAvailability,
                'availability' => $availability,
                'previous_maintenance_enabled' => $previousMaintenance,
                'maintenance_enabled' => $maintenanceEnabled,
                'output' => $output,
            ];
        } catch (Throwable $exception) {
            $rollbackErrors = [];
            if ($registryUpdated) {
                try {
                    $this->registry->setConfiguration($siteId, $previousAvailability, $previousMaintenance);
                } catch (Throwable $rollbackException) {
                    $rollbackErrors[] = 'Registre : ' . $rollbackException->getMessage();
                }
            }
            if ($applied) {
                try {
                    $this->runInstaller($previousAvailability, $previousMaintenance);
                } catch (Throwable $rollbackException) {
                    $rollbackErrors[] = 'Caddy : ' . $rollbackException->getMessage();
                }
            }
            try {
                $this->appendJournal([
                    'timestamp' => $this->timestamp(),
                    'site_id' => $siteId,
                    'previous_state' => $this->describe($previousAvailability, $previousMaintenance),
                    'requested_state' => $this->describe($availability, $maintenanceEnabled),
                    'previous_availability' => $previousAvailability,
                    'requested_availability' => $availability,
                    'previous_maintenance_enabled' => $previousMaintenance,
                    'requested_maintenance_enabled' => $maintenanceEnabled,
                    'result' => 'FAILED',
                    'error' => $exception->getMessage(),
                    'rollback_errors' => $rollbackErrors,
                ]);
            } catch (Throwable $journalException) {
                $rollbackErrors[] = 'Journal : ' . $journalException->getMessage();
            }
            $message = 'Transition échouée : ' . $exception->getMessage();
            if ($rollbackErrors !== []) {
                $message .= ' | Anomalies de rollback : ' . implode(' ; ', $rollbackErrors);
            }
            throw new RuntimeException($message, 0, $exception);
        }
    }

    private function runInstaller(string $availability, bool $maintenanceEnabled): string
    {
        $process = new Process([
            '/usr/bin/sudo',
            '-n',
            '/usr/local/lib/frankenphp-admin/apply-demo',
            $availability,
            $maintenanceEnabled ? 'ACTIVE' : 'INACTIVE',
        ]);
        $process->setTimeout(60);
        $process->run();
        if (!$process->isSuccessful()) {
            throw new RuntimeException(trim($process->getErrorOutput() . "\n" . $process->getOutput()));
        }
        return trim($process->getOutput());
    }

    private function appendJournal(array $event): void
    {
        $path = rtrim($this->deployPath, '/\\') . DIRECTORY_SEPARATOR . 'operations.jsonl';
        $json = json_encode($event, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . PHP_EOL;
        $written = file_put_contents($path, $json, FILE_APPEND | LOCK_EX);
        if ($written !== strlen($json)) {
            throw new RuntimeException('Écriture du journal JSONL incomplète.');
        }
        @chmod($path, 0660);
    }

    private function describe(string $availability, bool $maintenance): string
    {
        return $availability . ' · maintenance ' . ($maintenance ? 'ACTIVE' : 'INACTIVE');
    }

    private function timestamp(): string
    {
        return (new DateTimeImmutable('now', new DateTimeZone('UTC')))->format(DATE_ATOM);
    }
}
