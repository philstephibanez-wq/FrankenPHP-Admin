<?php

declare(strict_types=1);

use App\\Platform\\Filesystem\\ApplicationPathResolver;

require dirname(__DIR__, 2) . '/vendor/autoload.php';

$projectDirectory = '/srv/frankenphp-admin';
$resolver = new ApplicationPathResolver($projectDirectory);

$assertSame = static function (string $expected, string $actual, string $label): void {
    if ($expected !== $actual) {
        throw new RuntimeException(sprintf(
            '%s: expected "%s", got "%s".',
            $label,
            $expected,
            $actual
        ));
    }
};

$assertInvalid = static function (string $path, string $label) use ($resolver): void {
    try {
        $resolver->resolve($path);
    } catch (InvalidArgumentException) {
        return;
    }

    throw new RuntimeException(sprintf('%s: invalid path was accepted.', $label));
};

$assertSame(
    $projectDirectory . DIRECTORY_SEPARATOR . 'var' . DIRECTORY_SEPARATOR . 'share',
    $resolver->resolve('var/share'),
    'Relative POSIX path'
);
$assertSame(
    $projectDirectory . DIRECTORY_SEPARATOR . 'var' . DIRECTORY_SEPARATOR . 'share',
    $resolver->resolve('var\\\\share'),
    'Relative Windows separators'
);
$assertSame('/var/lib/frankenphp-admin', $resolver->resolve('/var/lib/frankenphp-admin'), 'Absolute POSIX path');
$assertSame('C:\\\\ProgramData\\\\FrankenPHP', $resolver->resolve('C:\\\\ProgramData\\\\FrankenPHP'), 'Absolute Windows drive path');
$assertSame('\\\\\\\\fileserver\\\\share\\\\sites', $resolver->resolve('\\\\\\\\fileserver\\\\share\\\\sites'), 'UNC path');

foreach ([
    '../outside',
    'var/../../outside',
    'C:relative',
    '\\\\root-relative',
    '',
    "invalid\\0path",
] as $path) {
    $assertInvalid($path, 'Rejected path');
}

fwrite(STDOUT, "Application path resolution contract: OK" . PHP_EOL);
