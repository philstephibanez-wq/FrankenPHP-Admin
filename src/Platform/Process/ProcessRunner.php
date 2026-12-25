<?php

declare(strict_types=1);

namespace App\Platform\Process;

use InvalidArgumentException;
use Symfony\Component\Process\Exception\ProcessTimedOutException;
use Symfony\Component\Process\Process;

final class ProcessRunner implements ProcessExecutorInterface
{
    public function run(
        array $command,
        ?string $workingDirectory = null,
        array $environment = [],
        ?float $timeout = 30.0,
    ): ProcessResult {
        if ($command === [] || !is_string($command[0] ?? null) || trim($command[0]) === '') {
            throw new InvalidArgumentException('La commande doit contenir un exécutable.');
        }

        foreach ($command as $argument) {
            if (!is_string($argument)) {
                throw new InvalidArgumentException('Tous les arguments doivent être des chaînes.');
            }
        }

        if ($timeout !== null && $timeout <= 0) {
            throw new InvalidArgumentException('Le délai doit être strictement positif ou null.');
        }

        $process = new Process($command, $workingDirectory, $environment, null, $timeout);

        try {
            $process->run();
        } catch (ProcessTimedOutException) {
            return new ProcessResult(
                $process->getExitCode(),
                $process->getOutput(),
                $process->getErrorOutput(),
                true,
            );
        }

        return new ProcessResult(
            $process->getExitCode(),
            $process->getOutput(),
            $process->getErrorOutput(),
        );
    }
}
