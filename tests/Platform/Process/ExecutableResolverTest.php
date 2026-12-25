<?php

declare(strict_types=1);

namespace App\Tests\Platform\Process;

use App\Platform\Process\ExecutableResolver;
use PHPUnit\Framework\TestCase;

final class ExecutableResolverTest extends TestCase
{
    public function testRejectsEmptyExecutableName(): void
    {
        self::assertNull((new ExecutableResolver())->resolve(''));
    }

    public function testRejectsUnknownExecutable(): void
    {
        self::assertNull((new ExecutableResolver())->resolve('frankenphp-admin-executable-that-does-not-exist'));
    }

    public function testResolvesCurrentPhpBinary(): void
    {
        $resolved = (new ExecutableResolver())->resolve(PHP_BINARY);
        self::assertNotNull($resolved);
        self::assertFileExists($resolved);
    }
}
