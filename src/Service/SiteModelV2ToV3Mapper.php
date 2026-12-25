<?php

declare(strict_types=1);

namespace App\Service;

use InvalidArgumentException;
use stdClass;

/**
 * Explicit, loss-aware conversion from the legacy Site Model V2 to V3.
 *
 * Legacy maintenance control settings are replaced only after explicit caller
 * confirmation. The caller must verify the Site-owned page on every VirtualHost.
 * The input object is never mutated. Ambiguous component routing is rejected.
 */
final class SiteModelV2ToV3Mapper
{
    /**
     * @param array<string, string> $documentRoots VirtualHost ID => explicitly approved absolute document root.
     */
    public function map(
        stdClass $document,
        bool $acceptLegacyMaintenanceMigration = false,
        array $documentRoots = [],
    ): stdClass
    {
        if (($document->schema_version ?? null) !== 2) {
            throw new InvalidArgumentException('Seul un document Site Model V2 peut être migré.');
        }

        $site = $this->cloneObject($document->site ?? null, 'site');
        $maintenance = $this->cloneObject($document->maintenance ?? null, 'maintenance');
        $virtualHosts = $this->objectList($document->virtual_hosts ?? null, 'virtual_hosts');
        $components = $this->objectList($document->components ?? null, 'components');
        $runtimeTargets = $this->objectList($document->runtime_targets ?? null, 'runtime_targets');

        unset($site->mode);

        if (!$acceptLegacyMaintenanceMigration) {
            throw new InvalidArgumentException(
                'Migration de maintenance V2 non confirmée. Vérifiez la page statique sur chaque VirtualHost, puis confirmez explicitement la suppression de l’ancienne configuration.'
            );
        }

        if (($maintenance->scope ?? null) !== 'site') {
            throw new InvalidArgumentException('La maintenance V2 doit déjà être portée par le Site.');
        }

        if (!in_array($maintenance->adapter ?? null, ['http', 'local', 'caddy', 'none'], true)) {
            throw new InvalidArgumentException('Adaptateur de maintenance V2 absent ou non pris en charge.');
        }

        $maintenance = (object) [
            'contract' => 'frankenphp-admin-maintenance-v1',
            'endpoint' => '/.well-known/frankenphp-admin/maintenance',
        ];

        $runtimeIds = $this->indexById($runtimeTargets, 'runtime_targets');
        $componentsById = $this->indexById($components, 'components');

        $virtualHosts = array_map(
            static fn (stdClass $virtualHost): stdClass => clone $virtualHost,
            $virtualHosts
        );

        foreach ($virtualHosts as $index => $virtualHost) {
            $target = $this->cloneObject($virtualHost->target ?? null, sprintf('virtual_hosts[%d].target', $index));
            $type = $target->type ?? null;
            $targetId = $target->id ?? null;

            if (!is_string($targetId) || $targetId === '') {
                throw new InvalidArgumentException(sprintf('virtual_hosts[%d] : cible invalide.', $index));
            }

            if ($type === 'component') {
                $component = $componentsById[$targetId] ?? null;
                if (!$component instanceof stdClass) {
                    throw new InvalidArgumentException(sprintf(
                        'virtual_hosts[%d] : composant cible inconnu "%s".',
                        $index,
                        $targetId
                    ));
                }

                $references = $component->runtime_targets ?? null;
                if (!is_array($references) || count($references) !== 1) {
                    throw new InvalidArgumentException(sprintf(
                        'Migration ambiguë : le composant "%s" ciblé par virtual_hosts[%d] doit référencer exactement un runtime.',
                        $targetId,
                        $index
                    ));
                }

                $targetId = $references[0];
                if (!is_string($targetId) || !isset($runtimeIds[$targetId])) {
                    throw new InvalidArgumentException(sprintf(
                        'Le composant "%s" référence un runtime inexistant.',
                        $component->id
                    ));
                }
            } elseif ($type !== 'runtime') {
                throw new InvalidArgumentException(sprintf('virtual_hosts[%d] : type de cible non pris en charge.', $index));
            }

            if (!isset($runtimeIds[$targetId])) {
                throw new InvalidArgumentException(sprintf(
                    'virtual_hosts[%d] : runtime cible inconnu "%s".',
                    $index,
                    $targetId
                ));
            }

            $virtualHostId = $virtualHost->id ?? null;
            if (!is_string($virtualHostId) || !isset($documentRoots[$virtualHostId])
                || !is_string($documentRoots[$virtualHostId]) || trim($documentRoots[$virtualHostId]) === '') {
                throw new InvalidArgumentException(sprintf(
                    'Migration du VirtualHost "%s" impossible : document_root doit être fourni explicitement.',
                    is_string($virtualHostId) ? $virtualHostId : '[identifiant invalide]'
                ));
            }

            $virtualHost->document_root = $documentRoots[$virtualHostId];
            $target->type = 'runtime';
            $target->id = $targetId;
            $virtualHost->target = $target;
        }

        $result = clone $document;
        $result->schema_version = 3;
        $result->site = $site;
        $result->virtual_hosts = $virtualHosts;
        $result->runtime_targets = $runtimeTargets;
        $result->maintenance = $maintenance;
        unset($result->components);

        return $result;
    }

    private function cloneObject(mixed $value, string $field): stdClass
    {
        if (!$value instanceof stdClass) {
            throw new InvalidArgumentException(sprintf('%s : objet absent ou invalide.', $field));
        }

        return clone $value;
    }

    /**
     * @return list<stdClass>
     */
    private function objectList(mixed $value, string $field): array
    {
        if (!is_array($value)) {
            throw new InvalidArgumentException(sprintf('%s : collection absente ou invalide.', $field));
        }

        foreach ($value as $item) {
            if (!$item instanceof stdClass) {
                throw new InvalidArgumentException(sprintf('%s : élément invalide.', $field));
            }
        }

        return array_values($value);
    }

    /**
     * @param list<stdClass> $items
     * @return array<string, stdClass>
     */
    private function indexById(array $items, string $field): array
    {
        $indexed = [];

        foreach ($items as $item) {
            $id = $item->id ?? null;
            if (!is_string($id) || trim($id) === '') {
                throw new InvalidArgumentException(sprintf('%s : identifiant absent ou invalide.', $field));
            }
            if (isset($indexed[$id])) {
                throw new InvalidArgumentException(sprintf('%s : identifiant dupliqué "%s".', $field, $id));
            }
            $indexed[$id] = $item;
        }

        return $indexed;
    }
}
