<?php

declare(strict_types=1);

namespace App\Tests\Platform\Process;

use App\Platform\Process\FrankenPhpConfigurationValidator;
use PHPUnit\Framework\TestCase;

final class FrankenPhpConfigurationValidatorTest extends TestCase
{
    public function testBuildsPortableValidationCommand(): void
    {
        self::assertSame(
            ['/custom/bin/frankenphp', 'validate', '--config', '/application/var/data/candidate.Caddyfile', '--adapter', 'caddyfile'],
            FrankenPhpConfigurationValidator::buildCommand('/custom/bin/frankenphp', '/application/var/data/candidate.Caddyfile')
        );
    }
}
