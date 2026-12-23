<?php

declare(strict_types=1);

namespace App\Service;

use DateTimeImmutable;
use DateTimeZone;
use Doctrine\DBAL\Connection;

final class OperationStore
{
    public function __construct(private readonly Connection $connection)
    {
    }

    public function createPendingConfiguration(
        string $id,
        string $siteId,
        string $previousAvailability,
        bool $previousMaintenance,
        string $requestedAvailability,
        bool $requestedMaintenance,
        string $createdAt,
    ): void {
        $this->connection->insert('admin_site_operations', [
            'id' => $id,
            'site_id' => $siteId,
            'previous_state' => $this->describe($previousAvailability, $previousMaintenance),
            'requested_state' => $this->describe($requestedAvailability, $requestedMaintenance),
            'previous_availability' => $previousAvailability,
            'requested_availability' => $requestedAvailability,
            'previous_maintenance_enabled' => $previousMaintenance ? 1 : 0,
            'requested_maintenance_enabled' => $requestedMaintenance ? 1 : 0,
            'status' => 'PENDING',
            'created_at' => $createdAt,
        ]);
    }

    public function getActiveForSite(string $siteId): ?array
    {
        $row = $this->connection->fetchAssociative(
            "SELECT id, site_id, previous_availability, requested_availability, "
            . "previous_maintenance_enabled, requested_maintenance_enabled, status, created_at, started_at "
            . "FROM admin_site_operations "
            . "WHERE site_id = ? AND status IN ('PENDING', 'RUNNING') "
            . "ORDER BY created_at DESC, id DESC LIMIT 1",
            [$siteId],
        );

        if (!is_array($row)) {
            return null;
        }

        $row['previous_maintenance_enabled'] = (bool) $row['previous_maintenance_enabled'];
        $row['requested_maintenance_enabled'] = (bool) $row['requested_maintenance_enabled'];

        return $row;
    }

    public function hasActiveForSite(string $siteId): bool
    {
        return (bool) $this->connection->fetchOne(
            "SELECT 1 FROM admin_site_operations WHERE site_id = ? AND status IN ('PENDING', 'RUNNING') LIMIT 1",
            [$siteId],
        );
    }

    public function markRunning(string $id): bool
    {
        $now = $this->now();
        $updated = $this->connection->executeStatement(
            "UPDATE admin_site_operations SET status = 'RUNNING', started_at = COALESCE(started_at, ?), error_message = NULL WHERE id = ? AND status = 'PENDING'",
            [$now, $id],
        );
        return $updated === 1;
    }

    public function markSuccess(string $id): void
    {
        $this->connection->executeStatement(
            "UPDATE admin_site_operations SET status = 'SUCCESS', finished_at = ?, error_message = NULL WHERE id = ?",
            [$this->now(), $id],
        );
    }

    public function markFailed(string $id, string $error): void
    {
        $this->connection->executeStatement(
            "UPDATE admin_site_operations SET status = 'FAILED', finished_at = ?, error_message = ? WHERE id = ?",
            [$this->now(), substr($error, 0, 10000), $id],
        );
    }

    public function getRecent(int $limit = 20): array
    {
        $limit = max(1, min($limit, 100));
        $rows = $this->connection->fetchAllAssociative(
            'SELECT id, site_id, previous_state, requested_state, previous_availability, requested_availability, '
            . 'previous_maintenance_enabled, requested_maintenance_enabled, status, created_at, started_at, finished_at, error_message '
            . 'FROM admin_site_operations ORDER BY created_at DESC, id DESC LIMIT ' . $limit,
        );
        foreach ($rows as &$row) {
            if ($row['previous_availability'] !== null) {
                $row['previous_state'] = $this->describe(
                    (string) $row['previous_availability'],
                    (bool) $row['previous_maintenance_enabled'],
                );
                $row['requested_state'] = $this->describe(
                    (string) $row['requested_availability'],
                    (bool) $row['requested_maintenance_enabled'],
                );
            }
            $row['timestamp'] = $row['created_at'];
            $row['result'] = $row['status'];
            $row['error'] = $row['error_message'];
        }
        unset($row);
        return $rows;
    }

    private function describe(string $availability, bool $maintenance): string
    {
        return $availability . ' · maintenance ' . ($maintenance ? 'ACTIVE' : 'INACTIVE');
    }

    private function now(): string
    {
        return (new DateTimeImmutable('now', new DateTimeZone('UTC')))->format(DATE_ATOM);
    }
}
