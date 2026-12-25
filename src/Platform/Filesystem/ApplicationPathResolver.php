<?php

declare(strict_types=1);

namespace App\Platform\Filesystem;

use InvalidArgumentException;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

final readonly class ApplicationPathResolver
{
    public function __construct(
        #[Autowire('%kernel.project_dir%')]
        private string $projectDir,
    ) {
    }

    public function resolve(string $path): string
    {
        $path = trim($path);

        if ($path === '' || str_contains($path, "\0")) {
            throw new InvalidArgumentException('Chemin applicatif vide ou invalide.');
        }

        if (preg_match('~^(?:[A-Za-z]:[\\\\/]|\\\\\\\\|/)~', $path) === 1) {
            return $path;
        }

        if (preg_match('~^[A-Za-z]:|^\\\\~', $path) === 1) {
            throw new InvalidArgumentException('Chemin relatif Windows ambigu.');
        }

        $segments = preg_split('~[\\\\/]~', $path);

        if ($segments === false) {
            throw new InvalidArgumentException('Chemin applicatif invalide.');
        }

        $normalized = [];

        foreach ($segments as $segment) {
            if ($segment === '' || $segment === '.') {
                continue;
            }

            if ($segment === '..') {
                throw new InvalidArgumentException(
                    'Un chemin relatif ne peut pas sortir du répertoire applicatif.'
                );
            }

            $normalized[] = $segment;
        }

        if ($normalized === []) {
            return rtrim($this->projectDir, '/\\');
        }

        return rtrim($this->projectDir, '/\\')
            . DIRECTORY_SEPARATOR
            . implode(DIRECTORY_SEPARATOR, $normalized);
    }
}
