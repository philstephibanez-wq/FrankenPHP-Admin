<?php

declare(strict_types=1);

namespace App\Platform\Process;

final class ExecutableResolver
{
    public function resolve(string $name): ?string
    {
        $name = trim($name);
        if ($name === '') {
            return null;
        }

        if (str_contains($name, DIRECTORY_SEPARATOR) || str_contains($name, '/') || str_contains($name, '\\')) {
            return $this->isUsableExecutable($name) ? $name : null;
        }

        $path = getenv('PATH') ?: '';
        if ($path === '') {
            return null;
        }

        foreach (explode(PATH_SEPARATOR, $path) as $directory) {
            if ($directory === '') {
                continue;
            }

            foreach ($this->getExecutableExtensions($name) as $extension) {
                $candidate = rtrim($directory, '/\\') . DIRECTORY_SEPARATOR . $name . $extension;
                if ($this->isUsableExecutable($candidate)) {
                    return $candidate;
                }
            }
        }

        return null;
    }

    /** @return list<string> */
    private function getExecutableExtensions(string $name): array
    {
        if (PHP_OS_FAMILY !== 'Windows') {
            return [''];
        }

        if (pathinfo($name, PATHINFO_EXTENSION) !== '') {
            return [''];
        }

        // .bat/.cmd are deliberately excluded: they require shell-specific execution.
        return ['.exe', '.com'];
    }

    private function isUsableExecutable(string $path): bool
    {
        if (!is_file($path)) {
            return false;
        }

        return PHP_OS_FAMILY === 'Windows' || is_executable($path);
    }
}
