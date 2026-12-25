<?php

declare(strict_types=1);

namespace App\Platform\Process;

interface ProcessExecutorInterface
{
    /**
     * @param list<string> $command
     * @param array<string, string|null> $environment
     */
    public function run(
        array $command,
        ?string $workingDirectory = null,
        array $environment = [],
        ?float $timeout = 30.0,
    ): ProcessResult;
}
