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
        // Les variables d'environnement .env ne résolvent pas les placeholders :
        // "%kernel.project_dir%" y arrive en littéral, on l'expanse ici.
        if (str_contains($path, '%kernel.project_dir%')) {
            $path = str_replace('%kernel.project_dir%', $this->projectDir, $path);
        }
        if ($path === '' || str_contains($path, chr(0))) {
            throw new InvalidArgumentException('Chemin applicatif vide ou invalide.');
        }

        $length = strlen($path);
        $isUnixAbsolute = str_starts_with($path, '/');
        $isWindowsDriveAbsolute = $length >= 3
            && ctype_alpha($path[0])
            && $path[1] === ':'
            && ($path[2] === '/' || $path[2] === chr(92));
        $isUncAbsolute = $length >= 2
            && $path[0] === chr(92)
            && $path[1] === chr(92);

        if ($isUnixAbsolute || $isWindowsDriveAbsolute || $isUncAbsolute) {
            return $path;
        }

        $isDriveRelative = $length >= 2 && ctype_alpha($path[0]) && $path[1] === ':';
        $isRootRelativeWindows = $path[0] === chr(92);
        if ($isDriveRelative || $isRootRelativeWindows) {
            throw new InvalidArgumentException('Chemin relatif Windows ambigu.');
        }

        $segments = explode('/', str_replace(chr(92), '/', $path));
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
