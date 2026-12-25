<?php

declare(strict_types=1);

namespace App\Service;

use RuntimeException;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

final class CaddyConfigurationManager
{
    public function __construct(
        private readonly SiteRegistryService $registry,
        private readonly SiteModelV3RegistryService $siteModelV3Registry,
        private readonly SiteConfigurationBuilder $builder,
        private readonly \\App\\Runtime\\Instance\\RuntimeTargetResolver $runtimeTargetResolver,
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

    /**
     * Build an isolated V3 candidate without applying or validating it.
     *
     * The legacy prepare() path remains unchanged. V3 target IDs are scoped by Site
     * because the domain contract guarantees uniqueness only inside one Site document.
     *
     * @return array{site_id:string,candidate:string,validated:false,applied:false,validation_required:true}
     */
    public function prepareSiteModelV3(string $siteId): array
    {
        $documents = $this->siteModelV3Registry->listDocuments();
        $found = false;
        foreach ($documents as $document) {
            if (($document->site->id ?? null) === $siteId) {
                $found = true;
                break;
            }
        }
        if (!$found) {
            throw new RuntimeException(sprintf('Site Model V3 inconnu : %s.', $siteId));
        }

        $upstreams = [];
        foreach ($documents as $document) {
            $documentSiteId = $document->site->id;
            foreach ($this->runtimeTargetResolver->resolveUpstreams($document) as $targetId => $upstream) {
                $key = $documentSiteId . ':' . $targetId;
                if (isset($upstreams[$key])) {
                    throw new RuntimeException(sprintf('Résolution Runtime Target dupliquée : %s.', $key));
                }
                $upstreams[$key] = $upstream;
            }
        }

        $configuration = $this->builder->buildSiteModelV3(
            $documents,
            $upstreams,
            $this->siteModelV3Registry->listMaintenanceStates(),
        );

        if (!is_dir($this->deployPath) || !is_writable($this->deployPath)) {
            throw new RuntimeException('Répertoire de préparation Caddy inaccessible.');
        }

        $candidate = rtrim($this->deployPath, '/\\') . DIRECTORY_SEPARATOR . 'candidate-v3.Caddyfile';
        $temporary = $candidate . '.' . bin2hex(random_bytes(6)) . '.tmp';
        try {
            if (file_put_contents($temporary, $configuration, LOCK_EX) !== strlen($configuration)) {
                throw new RuntimeException('Écriture complète de la configuration V3 candidate impossible.');
            }
            if (!rename($temporary, $candidate)) {
                throw new RuntimeException('Installation de la configuration V3 candidate impossible.');
            }
        } finally {
            if (is_file($temporary)) {
                @unlink($temporary);
            }
        }

        return [
            'site_id' => $siteId,
            'candidate' => $candidate,
            'validated' => false,
            'applied' => false,
            'validation_required' => true,
        ];
    }

}
