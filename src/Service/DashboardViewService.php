<?php

declare(strict_types=1);

namespace App\Service;

final class DashboardViewService
{
    public function __construct(
        private readonly FrankenPhpAdminService $frankenPhp,
        private readonly OperationJournalService $journal,
        private readonly OperationStore $operationStore,
        private readonly SiteRegistryService $registry,
    ) {
    }

    public function build(): array
    {
        $sites = $this->registry->listSites();
        $dashboard = $this->frankenPhp->getDashboardData();
        $counts = ['ON' => 0, 'OFF' => 0, 'MAINTENANCE' => 0];
        $pendingOperations = [];

        foreach ($sites as $site) {
            $siteId = (string) ($site['id'] ?? '');
            if ($siteId !== '') {
                $pendingOperations[$siteId] = $this->operationStore->getActiveForSite($siteId);
            }

            $availability = $site['availability'] ?? null;
            if ($availability === 'ON' || $availability === 'OFF') {
                ++$counts[$availability];
            }
            if (($site['maintenance_enabled'] ?? false) === true) {
                ++$counts['MAINTENANCE'];
            }
        }

        $demoSite = null;
        foreach ($sites as $site) {
            if (($site['id'] ?? null) === 'demo') {
                $demoSite = $site;
                break;
            }
        }

        if ($demoSite !== null) {
            $expectedDemoStatus = ($demoSite['availability'] ?? 'OFF') === 'OFF'
                ? 404
                : ((bool) ($demoSite['maintenance_enabled'] ?? false) ? 503 : 200);
            $dashboard['demo']['expected_status_code'] = $expectedDemoStatus;
            $dashboard['demo']['matches_expected'] =
                (int) ($dashboard['demo']['status_code'] ?? 0) === $expectedDemoStatus;
        } else {
            $dashboard['demo']['matches_expected'] = false;
        }

        $storedOperations = $this->operationStore->getRecent(20);
        $legacyOperations = $this->journal->getRecent(100);
        if ($storedOperations !== []) {
            $oldestStored = $storedOperations[array_key_last($storedOperations)]['timestamp'];
            $legacyOperations = array_values(array_filter(
                $legacyOperations,
                static fn (array $operation): bool => (string) ($operation['timestamp'] ?? '') < (string) $oldestStored,
            ));
        }

        $operations = array_merge($storedOperations, $legacyOperations);
        usort($operations, static fn (array $a, array $b): int => strcmp(
            (string) ($b['timestamp'] ?? ''),
            (string) ($a['timestamp'] ?? ''),
        ));
        $operations = array_slice($operations, 0, 20);

        return [
            'sites' => $sites,
            'counts' => $counts,
            'dashboard' => $dashboard,
            'operations' => $operations,
            'pending_operations' => $pendingOperations,
        ];
    }
}
