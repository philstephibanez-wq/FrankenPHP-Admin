<?php

declare(strict_types=1);

namespace App\Service;

use stdClass;

/**
 * Validates cross-document invariants for the Site Model V3.
 *
 * JSON Schema validation remains responsible for shape and scalar constraints.
 * This validator handles references and uniqueness across collections.
 */
final class SiteModelV3DomainValidator
{
    /**
     * @return list<string>
     */
    public function validate(stdClass $document): array
    {
        $errors = [];

        if (property_exists($document, 'mode') || property_exists($document, 'components')) {
            $errors[] = 'Le modèle V3 ne prend pas en charge mode ni components.';
        }

        $site = $document->site ?? null;
        if (!$site instanceof stdClass) {
            $errors[] = 'site: objet absent ou invalide.';
        } elseif (!is_string($site->id ?? null) || trim($site->id) === '') {
            $errors[] = 'site.id: identifiant absent ou invalide.';
        }

        $virtualHosts = $this->objects($document->virtual_hosts ?? null);
        $runtimeTargets = $this->objects($document->runtime_targets ?? null);

        $this->collectIds($virtualHosts, 'virtual_hosts', $errors);
        $runtimeIds = $this->collectIds($runtimeTargets, 'runtime_targets', $errors);

        $this->validateHostBindings($virtualHosts, $errors);
        $this->validateDocumentRoots($virtualHosts, $errors);
        $this->validateRuntimeReferences($runtimeTargets, $errors);
        $this->validateVirtualHostTargets($virtualHosts, $runtimeIds, $errors);
        $this->validateMaintenance($document->maintenance ?? null, $errors);

        return $errors;
    }

    /**
     * @return list<stdClass>
     */
    private function objects(mixed $value): array
    {
        if (!is_array($value)) {
            return [];
        }

        return array_values(array_filter(
            $value,
            static fn (mixed $item): bool => $item instanceof stdClass
        ));
    }

    /**
     * @param list<stdClass> $items
     * @param list<string> $errors
     * @return array<string, true>
     */
    private function collectIds(array $items, string $collection, array &$errors): array
    {
        $ids = [];

        foreach ($items as $index => $item) {
            $id = $item->id ?? null;
            if (!is_string($id) || trim($id) === '') {
                $errors[] = sprintf('%s[%d].id: identifiant absent ou invalide.', $collection, $index);
                continue;
            }

            if (isset($ids[$id])) {
                $errors[] = sprintf('%s: identifiant dupliqué "%s".', $collection, $id);
                continue;
            }

            $ids[$id] = true;
        }

        return $ids;
    }

    /**
     * @param list<stdClass> $virtualHosts
     * @param list<string> $errors
     */
    private function validateHostBindings(array $virtualHosts, array &$errors): void
    {
        $bindings = [];

        foreach ($virtualHosts as $index => $virtualHost) {
            $hostnames = $virtualHost->hostnames ?? null;
            $scheme = $virtualHost->scheme ?? null;
            $bind = $virtualHost->bind ?? null;
            $port = $virtualHost->port ?? null;

            if (!is_array($hostnames) || !is_string($scheme) || !is_string($bind) || !is_int($port)) {
                continue;
            }

            foreach ($hostnames as $hostname) {
                if (!is_string($hostname) || trim($hostname) === '') {
                    continue;
                }

                $key = strtolower($scheme . '|' . trim($bind) . '|' . $port . '|' . trim($hostname));
                if (isset($bindings[$key])) {
                    $errors[] = sprintf(
                        'virtual_hosts[%d]: liaison hostname déjà déclarée sur le même listener ("%s").',
                        $index,
                        $hostname
                    );
                    continue;
                }

                $bindings[$key] = true;
            }
        }
    }

    /**
     * @param list<stdClass> $virtualHosts
     * @param list<string> $errors
     */
    private function validateDocumentRoots(array $virtualHosts, array &$errors): void
    {
        foreach ($virtualHosts as $index => $virtualHost) {
            $path = $virtualHost->document_root ?? null;
            if (!is_string($path) || trim($path) === '' || str_contains($path, chr(0))) {
                $errors[] = sprintf('virtual_hosts[%d].document_root: chemin absent ou invalide.', $index);
                continue;
            }

            $normalized = str_replace('\\', '/', trim($path));
            $absolute = str_starts_with($normalized, '/')
                || preg_match('/\\A[A-Za-z]:\\//', $normalized) === 1;
            if (!$absolute || preg_match('~(?:^|/)\\.\\.(?:/|$)~', $normalized) === 1
                || strpbrk($normalized, "\";{}" . chr(13) . chr(10)) !== false) {
                $errors[] = sprintf('virtual_hosts[%d].document_root: chemin absolu natif requis, sans traversal ni syntaxe Caddy.', $index);
            }
        }
    }

    /**
     * @param list<stdClass> $runtimeTargets
     * @param list<string> $errors
     */
    private function validateRuntimeReferences(array $runtimeTargets, array &$errors): void
    {
        foreach ($runtimeTargets as $index => $runtime) {
            if (($runtime->type ?? null) !== 'frankenphp') {
                $errors[] = sprintf('runtime_targets[%d].type: seul le type frankenphp est pris en charge.', $index);
            }

            if (!is_string($runtime->reference ?? null) || trim($runtime->reference) === '') {
                $errors[] = sprintf('runtime_targets[%d].reference: référence FrankenPHP absente ou invalide.', $index);
            }
        }
    }

    /**
     * @param list<stdClass> $virtualHosts
     * @param array<string, true> $runtimeIds
     * @param list<string> $errors
     */
    private function validateVirtualHostTargets(array $virtualHosts, array $runtimeIds, array &$errors): void
    {
        foreach ($virtualHosts as $index => $virtualHost) {
            $target = $virtualHost->target ?? null;
            if (!$target instanceof stdClass) {
                $errors[] = sprintf('virtual_hosts[%d].target: cible absente ou invalide.', $index);
                continue;
            }

            if (($target->type ?? null) !== 'runtime') {
                $errors[] = sprintf('virtual_hosts[%d].target.type: seul le type runtime est accepté.', $index);
                continue;
            }

            $id = $target->id ?? null;
            if (!is_string($id) || !isset($runtimeIds[$id])) {
                $errors[] = sprintf(
                    'virtual_hosts[%d]: runtime cible inconnu "%s".',
                    $index,
                    is_scalar($id) ? (string) $id : '[type invalide]'
                );
            }
        }
    }

    /**
     * @param list<string> $errors
     */
    private function validateMaintenance(mixed $maintenance, array &$errors): void
    {
        if (!$maintenance instanceof stdClass) {
            $errors[] = 'maintenance: objet absent ou invalide.';
            return;
        }

        if (($maintenance->contract ?? null) !== 'frankenphp-admin-maintenance-v1') {
            $errors[] = 'maintenance.contract: contrat HTTP obligatoire absent ou non pris en charge.';
        }

        if (($maintenance->endpoint ?? null) !== '/.well-known/frankenphp-admin/maintenance') {
            $errors[] = 'maintenance.endpoint: endpoint standard absent ou invalide.';
        }

        foreach (['scope', 'adapter', 'authentication', 'aggregation', 'timeout_seconds'] as $legacyField) {
            if (property_exists($maintenance, $legacyField)) {
                $errors[] = sprintf('maintenance.%s: propriété legacy interdite dans le modèle V3.', $legacyField);
            }
        }
    }
}
