<?php

declare(strict_types=1);

namespace App\Service;

use App\Message\ChangeSiteConfiguration;
use DateTimeImmutable;
use DateTimeZone;
use Doctrine\DBAL\Connection;
use RuntimeException;
use Symfony\Component\Messenger\MessageBusInterface;
use Throwable;

final class OperationQueueService
{
    private const ALLOWED_SITE = 'demo';
    private const AVAILABILITIES = ['ON', 'OFF'];

    public function __construct(
        private readonly Connection $connection,
        private readonly MessageBusInterface $bus,
        private readonly OperationStore $store,
        private readonly SiteRegistryService $registry,
    ) {
    }

    public function enqueueAvailability(string $siteId, string $availability): string
    {
        if (!in_array($availability, self::AVAILABILITIES, true)) {
            throw new RuntimeException('Disponibilité demandée invalide.');
        }
        return $this->enqueue($siteId, $availability, null);
    }

    public function enqueueMaintenance(string $siteId, bool $enabled): string
    {
        return $this->enqueue($siteId, null, $enabled);
    }

    private function enqueue(string $siteId, ?string $availability, ?bool $maintenance): string
    {
        if ($siteId !== self::ALLOWED_SITE) {
            throw new RuntimeException('Ce site ne fait pas partie du périmètre autorisé.');
        }
        $site = $this->registry->getSite($siteId);
        if (($site['protected'] ?? false) === true) {
            throw new RuntimeException('Le site est protégé.');
        }
        $previousAvailability = (string) ($site['availability'] ?? 'OFF');
        $previousMaintenance = (bool) ($site['maintenance_enabled'] ?? false);
        $requestedAvailability = $availability ?? $previousAvailability;
        $requestedMaintenance = $maintenance ?? $previousMaintenance;
        if ($requestedAvailability === $previousAvailability && $requestedMaintenance === $previousMaintenance) {
            throw new RuntimeException('La configuration demandée est déjà active.');
        }

        $operationId = bin2hex(random_bytes(16));
        $createdAt = (new DateTimeImmutable('now', new DateTimeZone('UTC')))->format(DATE_ATOM);
        $this->connection->beginTransaction();
        try {
            if ($this->store->hasActiveForSite($siteId)) {
                throw new RuntimeException('Une opération est déjà en attente ou en cours pour ce site.');
            }
            $this->store->createPendingConfiguration(
                $operationId,
                $siteId,
                $previousAvailability,
                $previousMaintenance,
                $requestedAvailability,
                $requestedMaintenance,
                $createdAt,
            );
            $this->bus->dispatch(new ChangeSiteConfiguration(
                $operationId,
                $siteId,
                $requestedAvailability,
                $requestedMaintenance,
            ));
            $this->connection->commit();
            return $operationId;
        } catch (Throwable $exception) {
            if ($this->connection->isTransactionActive()) {
                $this->connection->rollBack();
            }
            throw $exception;
        }
    }
}
