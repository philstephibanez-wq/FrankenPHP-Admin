<?php

declare(strict_types=1);

namespace App\Platform\Service;

use App\Platform\Process\ExecutableResolver;
use App\Platform\Process\ProcessExecutorInterface;

final class WindowsServiceManager implements ServiceManagerInterface
{
    public function __construct(
        private readonly ExecutableResolver $resolver,
        private readonly ProcessExecutorInterface $process,
        private readonly ?string $scExecutable = null,
    ) {
    }

    public function inspect(string $serviceName): ServiceInspection
    {
        if (trim($serviceName) === '' || !preg_match('/^[a-zA-Z0-9_. -]{1,256}$/', $serviceName)) {
            return new ServiceInspection($serviceName, ServiceRegistrationState::ERROR, ServiceExecutionState::ERROR, 'Nom de service Windows invalide.');
        }

        $binary = $this->scExecutable ?? $this->resolver->resolve('sc.exe');
        if ($binary === null) {
            return new ServiceInspection($serviceName, ServiceRegistrationState::UNKNOWN, ServiceExecutionState::UNKNOWN, 'sc.exe indisponible.');
        }

        $query = $this->process->run([$binary, 'query', $serviceName]);
        $queryOutput = $query->stdout . "\n" . $query->stderr;

        if (preg_match('/(?:OpenService|EnumQueryServicesStatus).*?1060/s', $queryOutput) || $query->exitCode === 1060) {
            return new ServiceInspection($serviceName, ServiceRegistrationState::NOT_REGISTERED, ServiceExecutionState::UNKNOWN, 'Service Windows inexistant.');
        }
        if (!$query->isSuccessful()) {
            return new ServiceInspection($serviceName, ServiceRegistrationState::ERROR, ServiceExecutionState::ERROR, trim($queryOutput) ?: 'Erreur de lecture SCM.');
        }
        if (!preg_match('/STATE\s*:\s*(\d+)/i', $queryOutput, $matches)) {
            return new ServiceInspection($serviceName, ServiceRegistrationState::UNKNOWN, ServiceExecutionState::UNKNOWN, 'État SCM non reconnu.');
        }

        $execution = match ((int) $matches[1]) {
            1 => ServiceExecutionState::STOPPED,
            2, 5 => ServiceExecutionState::STARTING,
            3 => ServiceExecutionState::STOPPING,
            4 => ServiceExecutionState::RUNNING,
            default => ServiceExecutionState::UNKNOWN,
        };

        $configuration = $this->process->run([$binary, 'qc', $serviceName]);
        if (!$configuration->isSuccessful()) {
            return new ServiceInspection($serviceName, ServiceRegistrationState::REGISTERED, $execution, 'Configuration de démarrage illisible : ' . trim($configuration->stdout . "\n" . $configuration->stderr), ServiceStartupState::UNKNOWN);
        }
        if (!preg_match('/START_TYPE\s*:\s*(\d+)/i', $configuration->stdout, $matches)) {
            return new ServiceInspection($serviceName, ServiceRegistrationState::REGISTERED, $execution, 'Type de démarrage SCM non reconnu.', ServiceStartupState::UNKNOWN);
        }

        $startup = match ((int) $matches[1]) {
            0, 1, 2 => ServiceStartupState::ENABLED,
            3 => ServiceStartupState::MANUAL,
            4 => ServiceStartupState::DISABLED,
            default => ServiceStartupState::UNKNOWN,
        };

        return new ServiceInspection($serviceName, ServiceRegistrationState::REGISTERED, $execution, 'Inspection Windows SCM.', $startup);
    }
}
