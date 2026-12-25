<?php

declare(strict_types=1);

namespace App\Runtime\Instance;

use App\Platform\Process\ProcessExecutorInterface;
use App\Runtime\Registry\RuntimeRegistryService;
use DateTimeImmutable;
use JsonException;

final readonly class WindowsScmRuntimeInstanceObserver implements RuntimeInstanceObserverInterface
{
    public function __construct(
        private RuntimeRegistryService $runtimeRegistry,
        private ProcessExecutorInterface $process,
        private string $scExecutable = 'sc.exe',
        private string $powershellExecutable = 'powershell.exe',
    ) {
    }

    public function inspect(RuntimeServiceInstance $instance): RuntimeInstanceObservation
    {
        $now = new DateTimeImmutable();
        if ($instance->adapter !== 'windows_scm'
            || trim($instance->locator) === ''
            || preg_match('/\A[a-zA-Z0-9_. -]{1,256}\z/', $instance->locator) !== 1) {
            return $this->unknown($instance, $now);
        }

        $runtime = $this->runtimeRegistry->getRuntime($instance->runtimeId);
        $expectedDigest = $runtime['executable_digest'] ?? null;
        if (!is_string($expectedDigest) || preg_match('/\Asha256:[a-f0-9]{64}\z/', $expectedDigest) !== 1) {
            return $this->unknown($instance, $now);
        }

        $service = $this->process->run([
            $this->scExecutable,
            'queryex',
            $instance->locator,
        ], null, [], 5.0);
        if (!$service->isSuccessful()
            || preg_match('/STATE\s*:\s*(\d+)/i', $service->stdout, $stateMatch) !== 1
            || preg_match('/PID\s*:\s*(\d+)/i', $service->stdout, $pidMatch) !== 1) {
            return $this->unknown($instance, $now);
        }

        $state = match ((int) $stateMatch[1]) {
            1 => RuntimeServiceInstanceState::STOPPED,
            2 => RuntimeServiceInstanceState::STARTING,
            3 => RuntimeServiceInstanceState::STOPPING,
            4 => RuntimeServiceInstanceState::RUNNING,
            default => RuntimeServiceInstanceState::UNKNOWN,
        };
        $pid = (int) $pidMatch[1];
        if ($state !== RuntimeServiceInstanceState::RUNNING || $pid < 1) {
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

        $script = '$ErrorActionPreference = "Stop"; '
            . '$p = Get-CimInstance -ClassName Win32_Process -Filter "ProcessId = ' . $pid . '"; '
            . 'if ($null -eq $p -or [string]::IsNullOrWhiteSpace($p.ExecutablePath)) { throw "Process executable unavailable" }; '
            . '$listeners = @(Get-NetTCPConnection -State Listen -OwningProcess ' . $pid
            . ' | Select-Object LocalAddress, LocalPort); '
            . '[pscustomobject]@{ executable_path = $p.ExecutablePath; listeners = $listeners } '
            . '| ConvertTo-Json -Compress -Depth 4';

        $inspection = $this->process->run([
            $this->powershellExecutable,
            '-NoLogo',
            '-NoProfile',
            '-NonInteractive',
            '-Command',
            $script,
        ], null, [], 8.0);
        if (!$inspection->isSuccessful()) {
            return $this->unknown($instance, $now);
        }

        try {
            $document = json_decode(trim($inspection->stdout), true, 32, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return $this->unknown($instance, $now);
        }
        if (!is_array($document)
            || !is_string($document['executable_path'] ?? null)
            || !is_array($document['listeners'] ?? null)) {
            return $this->unknown($instance, $now);
        }

        $executablePath = $document['executable_path'];
        if (!is_file($executablePath) || !is_readable($executablePath)) {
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

        $endpoints = [];
        foreach ($document['listeners'] as $listener) {
            if (!is_array($listener)
                || !is_string($listener['LocalAddress'] ?? null)
                || (!is_int($listener['LocalPort'] ?? null) && !is_string($listener['LocalPort'] ?? null))) {
                continue;
            }
            $host = $listener['LocalAddress'];
            $port = filter_var($listener['LocalPort'], FILTER_VALIDATE_INT);
            if ($port === false || $port < 1 || $port > 65535
                || filter_var($host, FILTER_VALIDATE_IP) === false
                || in_array($host, ['0.0.0.0', '::'], true)) {
                continue;
            }
            $endpoints[$host . ':' . $port] = [$host, $port];
        }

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

        [$host, $port] = array_values($endpoints)[0];

        // Re-query SCM to reject PID reuse or a concurrent service restart.
        $confirmation = $this->process->run([
            $this->scExecutable,
            'queryex',
            $instance->locator,
        ], null, [], 5.0);
        if (!$confirmation->isSuccessful()
            || preg_match('/STATE\\s*:\\s*(\\d+)/i', $confirmation->stdout, $confirmedState) !== 1
            || preg_match('/PID\\s*:\\s*(\\d+)/i', $confirmation->stdout, $confirmedPid) !== 1
            || (int) $confirmedState[1] !== 4
            || (int) $confirmedPid[1] !== $pid) {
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
