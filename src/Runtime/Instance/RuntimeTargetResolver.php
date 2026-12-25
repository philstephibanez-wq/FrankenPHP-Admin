<?php

declare(strict_types=1);

namespace App\Runtime\Instance;

use App\Runtime\Distribution\DistributionVerificationState;
use App\Runtime\Registry\RuntimeRegistryService;
use App\Service\SiteModelV3DomainValidator;
use DateTimeImmutable;
use RuntimeException;
use stdClass;

final readonly class RuntimeTargetResolver
{
    public function __construct(
        private RuntimeRegistryService $runtimeRegistry,
        private RuntimeServiceInstanceRegistry $instanceRegistry,
        private RuntimeInstanceObserverInterface $observer,
        private SiteModelV3DomainValidator $siteValidator,
        private int $maximumObservationAgeSeconds = 30,
    ) {
        if ($maximumObservationAgeSeconds < 1 || $maximumObservationAgeSeconds > 3600) {
            throw new RuntimeException('La durée maximale d’observation runtime doit être comprise entre 1 et 3600 secondes.');
        }
    }

    /**
     * Resolve only targets actually referenced by VirtualHosts.
     *
     * @return array<string, string> Runtime Target ID => verified TCP upstream.
     */
    public function resolveSite(stdClass $siteDocument): array
    {
        $errors = $this->siteValidator->validate($siteDocument);
        if ($errors !== []) {
            throw new RuntimeException('Site Model V3 invalide : ' . implode(' ', $errors));
        }

        $targets = [];
        foreach ($siteDocument->runtime_targets as $target) {
            if (!$target instanceof stdClass
                || !is_string($target->id ?? null)
                || !is_string($target->reference ?? null)
                || ($target->type ?? null) !== 'frankenphp') {
                throw new RuntimeException('Déclaration Runtime Target invalide.');
            }
            $targets[$target->id] = $target;
        }

        $usedTargetIds = [];
        foreach ($siteDocument->virtual_hosts as $virtualHost) {
            $targetId = $virtualHost->target->id ?? null;
            if (is_string($targetId)) {
                $usedTargetIds[$targetId] = true;
            }
        }

        $instances = $this->instanceRegistry->listInstances();
        $resolved = [];
        foreach (array_keys($usedTargetIds) as $targetId) {
            $target = $targets[$targetId] ?? null;
            if (!$target instanceof stdClass) {
                throw new RuntimeException(sprintf('Runtime Target inconnu : %s.', $targetId));
            }

            $matches = array_values(array_filter(
                $instances,
                static fn (RuntimeServiceInstance $instance): bool =>
                    $instance->runtimeTargetId === $targetId
                    && $instance->runtimeTargetReference === $target->reference,
            ));
            if (count($matches) !== 1) {
                throw new RuntimeException(sprintf(
                    'Le Runtime Target "%s" doit correspondre à exactement une Service Instance ; %d trouvée(s).',
                    $targetId,
                    count($matches),
                ));
            }

            $instance = $matches[0];
            $runtime = $this->runtimeRegistry->getRuntime($instance->runtimeId);
            if (($runtime['verification'] ?? null) !== DistributionVerificationState::ATTESTATION_VERIFIED->value
                || !is_string($runtime['executable_path'] ?? null)
                || !is_string($runtime['executable_digest'] ?? null)
                || !is_file($runtime['executable_path'])
                || !is_readable($runtime['executable_path'])) {
                throw new RuntimeException(sprintf('Distribution runtime non vérifiée ou inaccessible pour "%s".', $targetId));
            }

            $realExecutable = realpath($runtime['executable_path']);
            if ($realExecutable === false || !is_file($realExecutable)) {
                throw new RuntimeException(sprintf('Exécutable runtime absent pour "%s".', $targetId));
            }
            $actualDigest = hash_file('sha256', $realExecutable);
            if (!is_string($actualDigest) || !hash_equals($runtime['executable_digest'], 'sha256:' . $actualDigest)) {
                throw new RuntimeException(sprintf('Digest de l’exécutable runtime modifié pour "%s".', $targetId));
            }

            $observation = $this->observer->inspect($instance);
            if ($observation->state !== RuntimeServiceInstanceState::RUNNING || !$observation->ready) {
                throw new RuntimeException(sprintf('Service Instance "%s" non disponible ou non prête.', $instance->id));
            }
            if ($observation->runtimeTargetId !== $targetId
                || $observation->runtimeId !== $instance->runtimeId
                || !is_string($observation->executableDigest)
                || !hash_equals($runtime['executable_digest'], $observation->executableDigest)) {
                throw new RuntimeException(sprintf('Identité runtime observée incohérente pour "%s".', $targetId));
            }

            $now = new DateTimeImmutable();
            $age = $now->getTimestamp() - $observation->observedAt->getTimestamp();
            if ($age < -5 || $age > $this->maximumObservationAgeSeconds) {
                throw new RuntimeException(sprintf('Observation runtime périmée ou datée dans le futur pour "%s".', $targetId));
            }

            if (!is_string($observation->host) || $observation->host === '' || !is_int($observation->port)) {
                throw new RuntimeException(sprintf('Endpoint réseau observé absent pour "%s".', $targetId));
            }

            $host = $observation->host;
            if (filter_var($host, FILTER_VALIDATE_IP) === false
                && preg_match('/\A(?:[a-zA-Z0-9](?:[a-zA-Z0-9-]{0,61}[a-zA-Z0-9])?)(?:\.(?:[a-zA-Z0-9](?:[a-zA-Z0-9-]{0,61}[a-zA-Z0-9])?))*\z/', $host) !== 1) {
                throw new RuntimeException(sprintf('Hôte TCP observé invalide pour "%s".', $targetId));
            }

            $formattedHost = str_contains($host, ':') ? '[' . $host . ']' : $host;
            $resolved[$targetId] = new RuntimeTargetResolution(
                $targetId,
                $instance->runtimeId,
                $instance->id,
                $formattedHost . ':' . $observation->port,
                $runtime['executable_digest'],
            );
        }

        return array_map(
            static fn (RuntimeTargetResolution $resolution): string => $resolution->upstream,
            $resolved,
        );
    }

    /**
     * @return array<string, RuntimeTargetResolution>
     */
    public function resolveSiteDetails(stdClass $siteDocument): array
    {
        $upstreams = $this->resolveSite($siteDocument);
        $details = [];
        foreach ($upstreams as $targetId => $upstream) {
            $target = null;
            foreach ($siteDocument->runtime_targets as $candidate) {
                if ($candidate instanceof stdClass && ($candidate->id ?? null) === $targetId) {
                    $target = $candidate;
                    break;
                }
            }
            if (!$target instanceof stdClass) {
                throw new RuntimeException(sprintf('Runtime Target perdu pendant la résolution : %s.', $targetId));
            }

            foreach ($this->instanceRegistry->listInstances() as $instance) {
                if ($instance->runtimeTargetId !== $targetId || $instance->runtimeTargetReference !== $target->reference) {
                    continue;
                }
                $runtime = $this->runtimeRegistry->getRuntime($instance->runtimeId);
                $details[$targetId] = new RuntimeTargetResolution(
                    $targetId,
                    $instance->runtimeId,
                    $instance->id,
                    $upstream,
                    (string) $runtime['executable_digest'],
                );
                break;
            }
        }

        return $details;
    }
}
