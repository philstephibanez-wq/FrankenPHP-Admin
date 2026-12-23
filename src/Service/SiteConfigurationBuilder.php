<?php

declare(strict_types=1);

namespace App\Service;

use RuntimeException;

final class SiteConfigurationBuilder
{
    private const SCHEMES = ['http', 'https'];
    private const AVAILABILITIES = ['ON', 'OFF'];

    public function build(array $sites): string
    {
        if ($sites === []) {
            throw new RuntimeException('Aucun site déclaré.');
        }
        $ids = [];
        $endpoints = [];
        foreach ($sites as $site) {
            $this->validateSite($site);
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

    private function validateSite(array $site): void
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
            || strpbrk($site['root'], "\"\\\r\n{};") !== false
            || preg_match('~(?:^|/)\.\.(?:/|$)~', $site['root'])) {
            throw new RuntimeException('Chemin racine invalide.');
        }
        if ($site['availability'] === 'ON' && !$site['maintenance_enabled'] && !is_dir($site['root'])) {
            throw new RuntimeException('Répertoire racine inexistant.');
        }
    }

    private function quote(string $value): string
    {
        return '"' . $value . '"';
    }
}
