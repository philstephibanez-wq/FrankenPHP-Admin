<?php

declare(strict_types=1);

namespace App\Service;

use RuntimeException;
use stdClass;

/**
 * Builds deterministic Caddy configuration from validated Site Model V3 documents.
 *
 * Runtime target IDs are resolved to loopback/network upstreams by an infrastructure
 * adapter before this builder is called. The builder never discovers or starts runtimes.
 */
final class SiteConfigurationBuilder
{
    private const SCHEMES = ['http', 'https'];
    private const AVAILABILITIES = ['ON', 'OFF'];

    private const MAINTENANCE_PATH = '/.well-known/frankenphp-admin/maintenance';
    private const MAINTENANCE_FILE = '/.well-known/frankenphp-admin/maintenance.html';
    private const MAINTENANCE_CONTRACT = 'frankenphp-admin-maintenance-v1';

    /**
     * Legacy registry adapter retained while SiteRegistryService is migrated to Site Model V3.
     *
     * @deprecated New configuration must use buildSiteModelV3().
     */
    public function build(array $sites): string
    {
        if ($sites === []) {
            throw new RuntimeException('Aucun site déclaré.');
        }
        $ids = [];
        $endpoints = [];
        foreach ($sites as $site) {
            $this->validateLegacySite($site);
            $id = $site['id'];
            $endpoint = ($site['scheme'] ?? 'http') . '|' . $site['host'] . ':' . $site['port'];
            if (isset($ids[$id])) {
                throw new RuntimeException("Identifiant de site dupliqué : {$id}");
            }
            if (isset($endpoints[$endpoint])) {
                throw new RuntimeException("Adresse d'écoute dupliquée : {$endpoint}");
            }
            $ids[$id] = true;
            $endpoints[$endpoint] = true;
        }

        $lines = [
            '# Configuration générée par FrankenPHP Admin',
            '# Disponibilité et maintenance sont deux paramètres indépendants.',
            '',
            '{',
            '    frankenphp',
            '}',
            '',
        ];

        foreach ($sites as $site) {
            $scheme = $site['scheme'] ?? 'http';
            $host = $site['host'];
            $port = $site['port'];
            $bind = $site['bind'] ?? '127.0.0.1';

            if ($scheme === 'https') {
                $lines[] = 'http://' . $host . ' {';
                $lines[] = '    bind ' . $bind;
                $lines[] = '    redir https://' . $host . '{uri} 308';
                $lines[] = '}';
                $lines[] = '';
            }

            if ($host === '*') {
                $address = ':' . $port;
            } else {
                $defaultPort = $scheme === 'https' ? 443 : 80;
                $address = $scheme . '://' . $host . ($port === $defaultPort ? '' : ':' . $port);
            }

            $lines[] = $address . ' {';
            $lines[] = '    bind ' . $bind;
            if ($scheme === 'https' && ($site['tls_internal'] ?? false) === true) {
                $lines[] = '    tls internal';
            }

            if ($site['availability'] === 'OFF') {
                $lines[] = '    error 404';
                $lines[] = '    handle_errors 404 {';
                $lines[] = '        root * "/usr/local/share/frankenphp-admin/error-pages"';
                $lines[] = '        rewrite * /off.html';
                $lines[] = '        header Cache-Control "no-store"';
                $lines[] = '        file_server';
                $lines[] = '    }';
            } elseif ($site['maintenance_enabled']) {
                $lines[] = '    error 503';
                $lines[] = '    handle_errors 503 {';
                $lines[] = '        root * "/usr/local/share/frankenphp-admin/error-pages"';
                $lines[] = '        rewrite * /maintenance.html';
                $lines[] = '        header Cache-Control "no-store"';
                $lines[] = '        file_server';
                $lines[] = '    }';
            } else {
                $lines[] = '    root * ' . $this->quote($site['root']);
                $lines[] = '    encode zstd br gzip';
                $lines[] = '    php_server';
            }
            $lines[] = '}';
            $lines[] = '';
        }
        return implode("\n", $lines);
    }

    /**
     * @param array<string, mixed> $site
     */
    private function validateLegacySite(array $site): void
    {
        foreach (['id', 'host', 'port', 'root', 'availability', 'maintenance_enabled', 'protected'] as $field) {
            if (!array_key_exists($field, $site)) {
                throw new RuntimeException("Champ obligatoire absent : {$field}");
            }
        }
        if (!is_string($site['id']) || !preg_match('/^[a-zA-Z0-9_-]+$/', $site['id'])) {
            throw new RuntimeException('Identifiant de site invalide.');
        }
        $host = $site['host'];
        $validHost = is_string($host) && (
            $host === '*'
            || filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false
            || filter_var($host, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME) !== false
        );
        if (!$validHost) {
            throw new RuntimeException('Nom d’hôte invalide.');
        }
        if (!is_int($site['port']) || $site['port'] < 1 || $site['port'] > 65535) {
            throw new RuntimeException('Port invalide.');
        }
        $scheme = $site['scheme'] ?? 'http';
        if (!in_array($scheme, self::SCHEMES, true)) {
            throw new RuntimeException('Schéma HTTP invalide.');
        }
        if ($host === '*' && ($scheme !== 'http' || $site['port'] !== 80)) {
            throw new RuntimeException('L’hôte catch-all est réservé au HTTP sur le port 80.');
        }
        $bind = $site['bind'] ?? '127.0.0.1';
        if (!is_string($bind) || filter_var($bind, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) === false) {
            throw new RuntimeException('Adresse de binding IPv4 invalide.');
        }
        if (!in_array($site['availability'], self::AVAILABILITIES, true)) {
            throw new RuntimeException('Disponibilité de site invalide.');
        }
        if (!is_bool($site['maintenance_enabled']) || !is_bool($site['protected'])) {
            throw new RuntimeException('Indicateur maintenance/protection invalide.');
        }
        if (($site['protected'] && ($site['availability'] !== 'ON' || $site['maintenance_enabled']))) {
            throw new RuntimeException('Un site protégé doit rester ON et hors maintenance.');
        }
        if (($site['tls_internal'] ?? false) === true && $scheme !== 'https') {
            throw new RuntimeException('tls_internal nécessite le schéma HTTPS.');
        }
        if (!is_string($site['root']) || !str_starts_with($site['root'], '/')
            || strpbrk($site['root'], "\";{}" . chr(13) . chr(10)) !== false
            || preg_match('~(?:^|/)\\.\\.(?:/|$)~', $site['root'])) {
            throw new RuntimeException('Chemin racine invalide.');
        }
        if ($site['availability'] === 'ON' && !$site['maintenance_enabled'] && !is_dir($site['root'])) {
            throw new RuntimeException('Répertoire racine inexistant.');
        }
    }

    /**
     * @param list<stdClass> $siteDocuments
     * @param array<string, string> $runtimeUpstreams Site ID + ':' + Runtime Target ID => TCP upstream host:port.
     * @param array<string, bool> $maintenanceStates Site ID => desired maintenance state.
     */
    public function buildSiteModelV3(
        array $siteDocuments,
        array $runtimeUpstreams,
        array $maintenanceStates = [],
    ): string {
        if ($siteDocuments === []) {
            throw new RuntimeException('Aucun document Site V3 déclaré.');
        }

        $siteIds = [];
        $bindings = [];
        $lines = [
            '# Generated by FrankenPHP Admin from Site Model V3.',
            '# Runtime endpoints are resolved externally; this builder has no deployment side effects.',
            '',
            '{',
            '    frankenphp',
            '}',
            '',
        ];

        foreach ($siteDocuments as $document) {
            if (!$document instanceof stdClass) {
                throw new RuntimeException('Chaque entrée doit être un document Site V3.');
            }

            $site = $document->site ?? null;
            if (!$site instanceof stdClass || !is_string($site->id ?? null) || trim($site->id) === '') {
                throw new RuntimeException('Identité Site V3 absente ou invalide.');
            }

            $siteId = $site->id;
            if (isset($siteIds[$siteId])) {
                throw new RuntimeException(sprintf('Identifiant Site dupliqué : %s', $siteId));
            }
            $siteIds[$siteId] = true;

            $maintenanceEnabled = $maintenanceStates[$siteId] ?? false;
            if (!is_bool($maintenanceEnabled)) {
                throw new RuntimeException(sprintf('État de maintenance invalide pour le Site "%s".', $siteId));
            }
            if (($site->protected ?? false) === true && $maintenanceEnabled) {
                throw new RuntimeException(sprintf('Le Site protégé "%s" ne peut pas être mis en maintenance.', $siteId));
            }

            $maintenance = $document->maintenance ?? null;
            if (!$maintenance instanceof stdClass
                || ($maintenance->contract ?? null) !== self::MAINTENANCE_CONTRACT
                || ($maintenance->endpoint ?? null) !== self::MAINTENANCE_PATH) {
                throw new RuntimeException(sprintf('Contrat de maintenance V3 invalide pour le Site "%s".', $siteId));
            }

            $runtimeTargets = $this->indexRuntimeTargets($document->runtime_targets ?? null, $siteId);
            $virtualHosts = $document->virtual_hosts ?? null;
            if (!is_array($virtualHosts) || $virtualHosts === []) {
                throw new RuntimeException(sprintf('Le Site "%s" doit déclarer au moins un VirtualHost.', $siteId));
            }

            foreach ($virtualHosts as $virtualHost) {
                if (!$virtualHost instanceof stdClass) {
                    throw new RuntimeException(sprintf('VirtualHost invalide dans le Site "%s".', $siteId));
                }

                $hostnames = $virtualHost->hostnames ?? null;
                $scheme = $virtualHost->scheme ?? null;
                $bind = $virtualHost->bind ?? null;
                $port = $virtualHost->port ?? null;
                $documentRoot = $virtualHost->document_root ?? null;
                $target = $virtualHost->target ?? null;

                if (!is_array($hostnames) || $hostnames === []
                    || !is_string($scheme) || !in_array($scheme, ['http', 'https'], true)
                    || !is_string($bind) || filter_var($bind, FILTER_VALIDATE_IP) === false
                    || !is_int($port) || $port < 1 || $port > 65535
                    || !is_string($documentRoot)) {
                    throw new RuntimeException(sprintf('Déclaration VirtualHost incomplète dans le Site "%s".', $siteId));
                }

                $root = $this->normalizeDocumentRoot($documentRoot);
                if (!$target instanceof stdClass || ($target->type ?? null) !== 'runtime'
                    || !is_string($target->id ?? null)
                    || !isset($runtimeTargets[$target->id])) {
                    throw new RuntimeException(sprintf('Runtime Target invalide dans le Site "%s".', $siteId));
                }

                $runtimeId = $target->id;
                $upstream = $runtimeUpstreams[$siteId . ':' . $runtimeId] ?? $runtimeUpstreams[$runtimeId] ?? null;
                if (!is_string($upstream)) {
                    throw new RuntimeException(sprintf('Aucun upstream résolu pour le Runtime Target "%s".', $runtimeId));
                }
                $upstream = $this->validateUpstream($upstream, $runtimeId);

                $hostAddresses = [];
                foreach ($hostnames as $hostname) {
                    if (!is_string($hostname) || !$this->isValidHostname($hostname)) {
                        throw new RuntimeException(sprintf('Hostname invalide dans le Site "%s".', $siteId));
                    }

                    $binding = strtolower($scheme . '|' . $bind . '|' . $port . '|' . $hostname);
                    if (isset($bindings[$binding])) {
                        throw new RuntimeException(sprintf('VirtualHost dupliqué pour "%s".', $hostname));
                    }
                    $bindings[$binding] = true;

                    $hostAddresses[] = $this->formatSiteAddress($scheme, $hostname, $port);
                }

                $tls = $virtualHost->tls ?? null;
                if ($scheme === 'https') {
                    if (!$tls instanceof stdClass || !in_array($tls->mode ?? null, ['internal', 'automatic', 'provided'], true)) {
                        throw new RuntimeException(sprintf('Configuration TLS HTTPS absente pour le Site "%s".', $siteId));
                    }
                    if ($tls->mode === 'provided') {
                        throw new RuntimeException('TLS provided nécessite un résolveur de certificats ; cette génération refuse les références non résolues.');
                    }
                } elseif ($tls instanceof stdClass && ($tls->mode ?? 'off') !== 'off') {
                    throw new RuntimeException(sprintf('TLS incompatible avec HTTP pour le Site "%s".', $siteId));
                }

                $lines[] = implode(', ', $hostAddresses) . ' {';
                $lines[] = '    bind ' . $bind;
                if ($scheme === 'https' && $tls->mode === 'internal') {
                    $lines[] = '    tls internal';
                }
                $lines[] = '';
                $lines[] = '    @maintenanceEndpoint {';
                $lines[] = '        path ' . self::MAINTENANCE_PATH;
                $lines[] = '        method GET HEAD';
                $lines[] = '    }';
                $lines[] = '    handle @maintenanceEndpoint {';
                $lines[] = '        root * ' . $this->quote($root);
                $lines[] = '        rewrite * ' . self::MAINTENANCE_FILE;
                $lines[] = '        header Cache-Control "no-store"';
                $lines[] = '        header Content-Type "text/html; charset=utf-8"';
                $lines[] = '        file_server';
                $lines[] = '    }';

                if ($maintenanceEnabled) {
                    $lines[] = '';
                    $lines[] = '    @maintenanceHtml {';
                    $lines[] = '        method GET HEAD';
                    $lines[] = '        header Accept *text/html*';
                    $lines[] = '        not path ' . self::MAINTENANCE_PATH;
                    $lines[] = '    }';
                    $lines[] = '    handle @maintenanceHtml {';
                    $lines[] = '        header Cache-Control "no-store"';
                    $lines[] = '        redir ' . self::MAINTENANCE_PATH . ' 302';
                    $lines[] = '    }';
                    $lines[] = '    handle {';
                    $lines[] = '        header Cache-Control "no-store"';
                    $lines[] = '        respond "Service Unavailable" 503';
                    $lines[] = '    }';
                } else {
                    $lines[] = '';
                    $lines[] = '    handle {';
                    $lines[] = '        reverse_proxy ' . $upstream;
                    $lines[] = '    }';
                }

                $lines[] = '}';
                $lines[] = '';
            }
        }

        return implode("\n", $lines);
    }

    /**
     * @return array<string, true>
     */
    private function indexRuntimeTargets(mixed $value, string $siteId): array
    {
        if (!is_array($value)) {
            throw new RuntimeException(sprintf('Runtime Targets absents pour le Site "%s".', $siteId));
        }

        $targets = [];
        foreach ($value as $target) {
            if (!$target instanceof stdClass
                || !is_string($target->id ?? null)
                || trim($target->id) === ''
                || ($target->type ?? null) !== 'frankenphp'
                || !is_string($target->reference ?? null)
                || trim($target->reference) === '') {
                throw new RuntimeException(sprintf('Runtime Target invalide dans le Site "%s".', $siteId));
            }
            if (isset($targets[$target->id])) {
                throw new RuntimeException(sprintf('Runtime Target dupliqué : %s.', $target->id));
            }
            $targets[$target->id] = true;
        }

        return $targets;
    }

    private function normalizeDocumentRoot(string $path): string
    {
        $path = trim($path);
        if ($path === '' || str_contains($path, chr(0))) {
            throw new RuntimeException('Document root vide ou invalide.');
        }

        $normalized = str_replace('\\', '/', $path);
        if (strpbrk($normalized, "\";{}\r\n") !== false
            || preg_match('~(?:^|/)\.\.(?:/|$)~', $normalized) === 1) {
            throw new RuntimeException('Document root contenant une séquence interdite.');
        }

        $isUnixAbsolute = str_starts_with($normalized, '/');
        $isWindowsAbsolute = preg_match('/\A[A-Za-z]:\//', $normalized) === 1;
        if (!$isUnixAbsolute && !$isWindowsAbsolute) {
            throw new RuntimeException('Document root obligatoirement absolu (Unix, Windows ou UNC).');
        }

        return $normalized;
    }

    private function validateUpstream(string $upstream, string $runtimeId): string
    {
        $parts = parse_url('http://' . $upstream);
        if (!is_array($parts) || !isset($parts['host'], $parts['port'])
            || isset($parts['user']) || isset($parts['pass'])
            || isset($parts['path']) || isset($parts['query']) || isset($parts['fragment'])
            || $parts['port'] < 1 || $parts['port'] > 65535
            || strpbrk($upstream, " \t\r\n{};\"") !== false) {
            throw new RuntimeException(sprintf('Upstream TCP invalide pour le Runtime Target "%s".', $runtimeId));
        }

        $host = trim((string) $parts['host'], '[]');
        if (filter_var($host, FILTER_VALIDATE_IP) === false
            && preg_match('/\A(?:[a-zA-Z0-9](?:[a-zA-Z0-9-]{0,61}[a-zA-Z0-9])?)(?:\.(?:[a-zA-Z0-9](?:[a-zA-Z0-9-]{0,61}[a-zA-Z0-9])?))*\z/', $host) !== 1) {
            throw new RuntimeException(sprintf('Hôte upstream invalide pour le Runtime Target "%s".', $runtimeId));
        }

        return $upstream;
    }

    private function isValidHostname(string $hostname): bool
    {
        if (filter_var($hostname, FILTER_VALIDATE_IP) !== false) {
            return true;
        }

        $candidate = str_starts_with($hostname, '*.') ? substr($hostname, 2) : $hostname;
        if ($candidate === '' || strpbrk($candidate, " \t\r\n{};,/\\\"") !== false) {
            return false;
        }

        return preg_match('/\A(?:[a-zA-Z0-9](?:[a-zA-Z0-9-]{0,61}[a-zA-Z0-9])?)(?:\.(?:[a-zA-Z0-9](?:[a-zA-Z0-9-]{0,61}[a-zA-Z0-9])?))*\z/', $candidate) === 1;
    }

    private function formatSiteAddress(string $scheme, string $hostname, int $port): string
    {
        $formattedHost = str_contains($hostname, ':') && !str_starts_with($hostname, '[')
            ? '[' . $hostname . ']'
            : $hostname;

        return sprintf('%s://%s:%d', $scheme, $formattedHost, $port);
    }

    private function quote(string $value): string
    {
        return '"' . str_replace('"', '\\"', $value) . '"';
    }
}
