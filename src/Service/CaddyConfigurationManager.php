<?php

declare(strict_types=1);

namespace App\Service;

use RuntimeException;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

final class CaddyConfigurationManager
{
    public function __construct(
        private readonly SiteRegistryService $registry,
        private readonly SiteConfigurationBuilder $builder,
        #[Autowire('%kernel.project_dir%')]
        private readonly string $projectDir,
        #[Autowire('%env(CADDY_DEPLOY_PATH)%')]
        private readonly string $deployPath,
    ) {
    }

    public function prepare(string $siteId, string $state): array
    {
        if (!in_array($state, ['ON', 'OFF', 'MAINTENANCE'], true)) {
            throw new RuntimeException('État demandé invalide.');
        }

        $sites = $this->registry->listSites();
        $found = false;

        foreach ($sites as &$site) {
            if ($site['id'] !== $siteId) {
                continue;
            }

            $found = true;

            if ($site['protected'] && $state !== 'ON') {
                throw new RuntimeException('Le site est protégé.');
            }

            $site['state'] = $state;
        }
        unset($site);

        if (!$found) {
            throw new RuntimeException('Site inconnu : ' . $siteId);
        }

        $configuration = $this->builder->build($sites);

        if (!is_dir($this->deployPath) || !is_writable($this->deployPath)) {
            throw new RuntimeException('Répertoire de déploiement inaccessible.');
        }

        $candidate = $this->deployPath . '/candidate.Caddyfile';
        $temporary = $candidate . '.' . bin2hex(random_bytes(6)) . '.tmp';

        try {
            if (file_put_contents($temporary, $configuration, LOCK_EX) === false) {
                throw new RuntimeException('Écriture de la configuration candidate impossible.');
            }

            if (!rename($temporary, $candidate)) {
                throw new RuntimeException('Installation de la configuration candidate impossible.');
            }
        } finally {
            if (is_file($temporary)) {
                @unlink($temporary);
            }
        }

        $command = [
            '/usr/bin/frankenphp',
            'validate',
            '--config',
            $candidate,
            '--adapter',
            'caddyfile',
        ];

        $process = new \Symfony\Component\Process\Process($command);
        $process->run();

        if (!$process->isSuccessful()) {
            throw new RuntimeException(
                "Configuration Caddy invalide :\n" . $process->getErrorOutput()
            );
        }

        return [
            'site_id' => $siteId,
            'requested_state' => $state,
            'candidate' => $candidate,
            'validated' => true,
            'applied' => false,
        ];
    }
}
