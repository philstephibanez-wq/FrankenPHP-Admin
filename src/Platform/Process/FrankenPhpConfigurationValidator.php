<?php

declare(strict_types=1);

namespace App\Platform\Process;

use RuntimeException;

final readonly class FrankenPhpConfigurationValidator
{
    public function __construct(
        private ExecutableResolver $executableResolver,
        private ProcessExecutorInterface $processExecutor,
    ) {
    }

    /** @return list<string> */
    public static function buildCommand(string $executable, string $candidate): array
    {
        return [$executable, 'validate', '--config', $candidate, '--adapter', 'caddyfile'];
    }

    public function validate(string $candidate): void
    {
        $executable = $this->executableResolver->resolve('frankenphp');
        if ($executable === null) {
            throw new RuntimeException('Exécutable FrankenPHP introuvable dans le PATH.');
        }

        $result = $this->processExecutor->run(
            self::buildCommand($executable, $candidate),
            timeout: 30.0,
        );

        if (!$result->isSuccessful()) {
            throw new RuntimeException(
                "Configuration Caddy invalide :\n" . trim($result->stderr . "\n" . $result->stdout)
            );
        }
    }
}
