<?php

declare(strict_types=1);

namespace App\\Tests\\Platform\\Process;

use App\\Platform\\Process\\ProcessRunner;
use InvalidArgumentException;
use PHPUnit\\Framework\\TestCase;

final class ProcessRunnerTest extends TestCase
{
    public function testCapturesStandardOutput(): void
    {
        $result = (new ProcessRunner())->run([PHP_BINARY, '-r', 'echo "process-ok";']);
        self::assertTrue($result->isSuccessful());
        self::assertSame('process-ok', $result->stdout);
        self::assertSame('', $result->stderr);
    }

    public function testCapturesErrorOutputAndExitCode(): void
    {
        $result = (new ProcessRunner())->run([PHP_BINARY, '-r', 'fwrite(STDERR, "process-error"); exit(7);']);
        self::assertFalse($result->isSuccessful());
        self::assertSame(7, $result->exitCode);
        self::assertSame('process-error', $result->stderr);
    }

    public function testReportsProcessTimeoutWithoutThrowingInfrastructureException(): void
    {
        $result = (new ProcessRunner())->run(
            [PHP_BINARY, '-r', 'usleep(500000);'],
            timeout: 0.05,
        );

        self::assertTrue($result->timedOut);
        self::assertFalse($result->isSuccessful());
    }

    public function testRejectsEmptyCommand(): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new ProcessRunner())->run([]);
    }

    public function testRejectsInvalidTimeout(): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new ProcessRunner())->run([PHP_BINARY, '-v'], timeout: 0);
    }
}
