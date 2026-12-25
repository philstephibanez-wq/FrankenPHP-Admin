<?php

declare(strict_types=1);

namespace App\Tests\Platform\Service;

use App\Platform\Process\ExecutableResolver;
use App\Platform\Process\ProcessExecutorInterface;
use App\Platform\Process\ProcessResult;
use App\Platform\Service\ServiceStartupState;
use App\Platform\Service\SystemdServiceManager;
use PHPUnit\Framework\TestCase;

final class SystemdServiceManagerTest extends TestCase
{
    private function manager(string $startup, int $exitCode = 0): SystemdServiceManager
    {
        $process = new class($startup, $exitCode) implements ProcessExecutorInterface {
            public function __construct(private string $startup, private int $exitCode) {}
            public function run(array $command, ?string $workingDirectory = null, array $environment = [], ?float $timeout = 30.0): ProcessResult
            {
                if (in_array('is-enabled', $command, true)) {
                    return new ProcessResult($this->exitCode, $this->startup . "\n", '');
                }
                return new ProcessResult(0, "LoadState=loaded\nActiveState=active\nSubState=running\n", '');
            }
        };
        return new SystemdServiceManager(new ExecutableResolver(), $process);
    }

    public function testEnabled(): void { self::assertSame(ServiceStartupState::ENABLED, $this->manager('enabled')->inspect('frankenphp')->startup); }
    public function testDisabled(): void { self::assertSame(ServiceStartupState::DISABLED, $this->manager('disabled', 1)->inspect('frankenphp')->startup); }
    public function testStatic(): void { self::assertSame(ServiceStartupState::STATIC, $this->manager('static', 1)->inspect('frankenphp')->startup); }
    public function testMasked(): void { self::assertSame(ServiceStartupState::MASKED, $this->manager('masked', 1)->inspect('frankenphp')->startup); }
    public function testUnknown(): void { self::assertSame(ServiceStartupState::UNKNOWN, $this->manager('unexpected', 1)->inspect('frankenphp')->startup); }
}
