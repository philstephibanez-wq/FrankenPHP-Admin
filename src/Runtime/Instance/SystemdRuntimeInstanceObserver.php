<?php

declare(strict_types=1);

namespace App\Runtime\Instance;

use App\Platform\Process\ExecutableResolver;
use App\Platform\Process\ProcessExecutorInterface;
use App\Runtime\Registry\RuntimeRegistryService;
use DateTimeImmutable;
use RuntimeException;

final readonly class SystemdRuntimeInstanceObserver implements RuntimeInstanceObserverInterface
{
    public function __construct(
        private RuntimeRegistryService $runtimeRegistry,
        private ProcessExecutorInterface $process,
        private ExecutableResolver $executables,
        private string $procRoot = '/proc',
        private ?string $systemctlExecutable = null,
        private ?string $ssExecutable = null,
    ) {
    }

    public function inspect(RuntimeServiceInstance $instance): RuntimeInstanceObservation
    {
        $now = new DateTimeImmutable();
        if ($instance->adapter !== 'systemd' || !$this->isValidUnit($instance->locator)) {
            return $this->unknown($instance, $now);
        }

        $runtime = $this->runtimeRegistry->getRuntime($instance->runtimeId);
        $expectedDigest = $runtime['executable_digest'] ?? null;
        if (!is_string($expectedDigest) || preg_match('/\Asha256:[a-f0-9]{64}\z/', $expectedDigest) !== 1) {
            return $this->unknown($instance, $now);
        }

        $unit = str_ends_with($instance->locator, '.service')
            ? $instance->locator
            : $instance->locator . '.service';
        $systemctl = $this->systemctlExecutable ?? $this->executables->resolve('systemctl');
        if ($systemctl === null) {
            return $this->unknown($instance, $now);
        }

        $result = $this->process->run([
            $systemctl,
            'show',
            '--no-pager',
            '--property=LoadState',
            '--property=ActiveState',
            '--property=MainPID',
            $unit,
        ], null, [], 5.0);

        if (!$result->isSuccessful()) {
            return $this->unknown($instance, $now);
        }

        $properties = $this->parseProperties($result->stdout);
        if (($properties['LoadState'] ?? null) !== 'loaded') {
            return $this->unknown($instance, $now);
        }

        $activeState = $properties['ActiveState'] ?? null;
        $state = match ($activeState) {
            'active' => RuntimeServiceInstanceState::RUNNING,
            'inactive' => RuntimeServiceInstanceState::STOPPED,
            'activating' => RuntimeServiceInstanceState::STARTING,
            'deactivating' => RuntimeServiceInstanceState::STOPPING,
            'failed' => RuntimeServiceInstanceState::DEGRADED,
            default => RuntimeServiceInstanceState::UNKNOWN,
        };
        $pidValue = $properties['MainPID'] ?? null;
        if ($state !== RuntimeServiceInstanceState::RUNNING
            || !is_string($pidValue)
            || preg_match('/\A[1-9][0-9]{0,8}\z/', $pidValue) !== 1) {
            return new RuntimeInstanceObservation(
                $state,
                $instance->runtimeTargetId,
                $instance->runtimeId,
                null,
                null,
                null,
                false,
                $now,
            );
        }

        $pid = (int) $pidValue;
        $executableLink = $this->procRoot . DIRECTORY_SEPARATOR . $pid . DIRECTORY_SEPARATOR . 'exe';
        $executablePath = realpath($executableLink);
        if ($executablePath === false || !is_file($executablePath) || !is_readable($executablePath)) {
            return $this->unknown($instance, $now);
        }
        $actualDigest = hash_file('sha256', $executablePath);
        if (!is_string($actualDigest) || !hash_equals($expectedDigest, 'sha256:' . $actualDigest)) {
            return new RuntimeInstanceObservation(
                RuntimeServiceInstanceState::DEGRADED,
                $instance->runtimeTargetId,
                $instance->runtimeId,
                is_string($actualDigest) ? 'sha256:' . $actualDigest : null,
                null,
                null,
                false,
                $now,
            );
        }

        $ss = $this->ssExecutable ?? $this->executables->resolve('ss');
        if ($ss === null) {
            return $this->unknown($instance, $now);
        }
        $listeners = $this->process->run([
            $ss,
            '-H',
            '-ltnp',
        ], null, [], 5.0);
        if (!$listeners->isSuccessful()) {
            return $this->unknown($instance, $now);
        }

        $endpoints = $this->findProcessEndpoints($listeners->stdout, $pid);
        if (count($endpoints) !== 1) {
            return new RuntimeInstanceObservation(
                RuntimeServiceInstanceState::RUNNING,
                $instance->runtimeTargetId,
                $instance->runtimeId,
                $expectedDigest,
                null,
                null,
                false,
                $now,
            );
        }

        [$host, $port] = $endpoints[0];

        // Re-read the unit after process/socket inspection to reject PID reuse or a concurrent restart.
        $confirmation = $this->process->run([
            $systemctl,
            'show',
            '--no-pager',
            '--property=ActiveState',
            '--property=MainPID',
            $unit,
        ], null, [], 5.0);
        if (!$confirmation->isSuccessful()) {
            return $this->unknown($instance, new DateTimeImmutable());
        }
        $confirmedProperties = $this->parseProperties($confirmation->stdout);
        if (($confirmedProperties['ActiveState'] ?? null) !== 'active'
            || ($confirmedProperties['MainPID'] ?? null) !== $pidValue) {
            return $this->unknown($instance, new DateTimeImmutable());
        }

        return new RuntimeInstanceObservation(
            RuntimeServiceInstanceState::RUNNING,
            $instance->runtimeTargetId,
            $instance->runtimeId,
            $expectedDigest,
            $host,
            $port,
            true,
            $now,
        );
    }

    /** @return array<string, string> */
    private function parseProperties(string $output): array
    {
        $properties = [];
        foreach (preg_split('/\r?\n/', trim($output)) ?: [] as $line) {
            if (str_contains($line, '=')) {
                [$key, $value] = explode('=', $line, 2);
                $properties[$key] = $value;
            }
        }

        return $properties;
    }

    /**
     * @return list<array{0: string, 1: int}>
     */
    private function findProcessEndpoints(string $output, int $pid): array
    {
        $endpoints = [];
        foreach (preg_split('/\r?\n/', trim($output)) ?: [] as $line) {
            if (preg_match('/\bpid=' . preg_quote((string) $pid, '/') . '(?:,|\))/i', $line) !== 1) {
                continue;
            }
            if (preg_match('/^\S+\s+\S+\s+\S+\s+(\S+)/', trim($line), $matches) !== 1) {
                continue;
            }

            $endpoint = $this->parseEndpoint($matches[1]);
            if ($endpoint !== null) {
                $endpoints[$endpoint[0] . ':' . $endpoint[1]] = $endpoint;
            }
        }

        return array_values($endpoints);
    }

    /** @return array{0: string, 1: int}|null */
    private function parseEndpoint(string $value): ?array
    {
        if (preg_match('/\A\[([^]]+)\]:(\d{1,5})\z/', $value, $matches) === 1) {
            $host = $matches[1];
            $port = (int) $matches[2];
        } elseif (preg_match('/\A(.+):(\d{1,5})\z/', $value, $matches) === 1) {
            $host = $matches[1];
            $port = (int) $matches[2];
        } else {
            return null;
        }

        if ($port < 1 || $port > 65535
            || filter_var($host, FILTER_VALIDATE_IP) === false
            || in_array($host, ['0.0.0.0', '::'], true)) {
            return null;
        }

        return [$host, $port];
    }

    private function isValidUnit(string $unit): bool
    {
        return preg_match('/\A[a-zA-Z0-9_.@:-]{1,200}(?:\.service)?\z/', $unit) === 1;
    }

    private function unknown(RuntimeServiceInstance $instance, DateTimeImmutable $at): RuntimeInstanceObservation
    {
        return new RuntimeInstanceObservation(
            RuntimeServiceInstanceState::UNKNOWN,
            $instance->runtimeTargetId,
            $instance->runtimeId,
            null,
            null,
            null,
            false,
            $at,
        );
    }
}
