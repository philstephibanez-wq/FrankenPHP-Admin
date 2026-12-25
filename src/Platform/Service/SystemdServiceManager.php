<?php

declare(strict_types=1);

namespace App\Platform\Service;

use App\Platform\Process\ExecutableResolver;
use App\Platform\Process\ProcessExecutorInterface;

final class SystemdServiceManager implements ServiceManagerInterface
{
    public function __construct(
        private readonly ExecutableResolver $resolver,
        private readonly ProcessExecutorInterface $process,
    ) {
    }

    public function inspect(string $serviceName): ServiceInspection
    {
        if (!preg_match('/^[a-zA-Z0-9_.@:-]+(?:\.service)?$/', $serviceName)) {
            return new ServiceInspection($serviceName, ServiceRegistrationState::ERROR, ServiceExecutionState::ERROR, 'Nom de service invalide.');
        }

        $binary = $this->resolver->resolve('systemctl');
        if ($binary === null) {
            return new ServiceInspection($serviceName, ServiceRegistrationState::UNKNOWN, ServiceExecutionState::UNKNOWN, 'systemctl indisponible.');
        }

        $unit = str_ends_with($serviceName, '.service') ? $serviceName : $serviceName . '.service';
        $result = $this->process->run([
            $binary, 'show', '--no-pager', '--property=LoadState',
            '--property=ActiveState', '--property=SubState', $unit,
        ]);

        if (!$result->isSuccessful()) {
            return new ServiceInspection($unit, ServiceRegistrationState::ERROR, ServiceExecutionState::ERROR, trim($result->stderr) ?: 'Erreur systemd.');
        }

        $properties = [];
        foreach (preg_split('/\r?\n/', trim($result->stdout)) ?: [] as $line) {
            if (str_contains($line, '=')) {
                [$key, $value] = explode('=', $line, 2);
                $properties[$key] = $value;
            }
        }

        $load = $properties['LoadState'] ?? null;
        $active = $properties['ActiveState'] ?? null;
        if ($load === null || $active === null) {
            return new ServiceInspection($unit, ServiceRegistrationState::UNKNOWN, ServiceExecutionState::UNKNOWN, 'Réponse systemd incomplète.');
        }
        if ($load === 'not-found') {
            return new ServiceInspection($unit, ServiceRegistrationState::NOT_REGISTERED, ServiceExecutionState::UNKNOWN, 'Unité systemd introuvable.');
        }

        $execution = match ($active) {
            'active' => ServiceExecutionState::RUNNING,
            'inactive' => ServiceExecutionState::STOPPED,
            'activating' => ServiceExecutionState::STARTING,
            'deactivating' => ServiceExecutionState::STOPPING,
            'failed' => ServiceExecutionState::ERROR,
            default => ServiceExecutionState::UNKNOWN,
        };

        $startupResult = $this->process->run([$binary, 'is-enabled', $unit]);
        $startupOutput = trim($startupResult->stdout);
        if ($startupOutput === '') {
            $startupOutput = trim($startupResult->stderr);
        }

        $startup = match ($startupOutput) {
            'enabled', 'enabled-runtime', 'linked', 'linked-runtime' => ServiceStartupState::ENABLED,
            'disabled' => ServiceStartupState::DISABLED,
            'static', 'indirect' => ServiceStartupState::STATIC,
            'masked', 'masked-runtime' => ServiceStartupState::MASKED,
            'bad' => ServiceStartupState::ERROR,
            default => ServiceStartupState::UNKNOWN,
        };

        return new ServiceInspection(
            $unit,
            ServiceRegistrationState::REGISTERED,
            $execution,
            sprintf('LoadState=%s; ActiveState=%s; SubState=%s', $load, $active, $properties['SubState'] ?? 'unknown'),
            $startup
        );
    }
}
