<?php

declare(strict_types=1);

namespace App\Tests\Platform\Service;

use App\Platform\Process\ExecutableResolver;
use App\Platform\Process\ProcessExecutorInterface;
use App\Platform\Process\ProcessResult;
use App\Platform\Service\ServiceExecutionState;
use App\Platform\Service\ServiceRegistrationState;
use App\Platform\Service\ServiceStartupState;
use App\Platform\Service\WindowsServiceManager;
use PHPUnit\Framework\TestCase;

final class WindowsServiceManagerTest extends TestCase
{
    private function manager(array $results): WindowsServiceManager
    {
        $process = new class($results) implements ProcessExecutorInterface {
            public function __construct(private array $results) {}
            public function run(array $command, ?string $workingDirectory = null, array $environment = [], ?float $timeout = 30.0): ProcessResult
            {
                return array_shift($this->results) ?? new ProcessResult(1, '', 'Unexpected process call');
            }
        };
        return new WindowsServiceManager(new ExecutableResolver(), $process, 'sc.exe');
    }

    public function testRunningEnabledService(): void
    {
        $manager = $this->manager([
            new ProcessResult(0, "SERVICE_NAME: frankenphp\nSTATE : 4 RUNNING\n", ''),
            new ProcessResult(0, "START_TYPE : 2 AUTO_START\n", ''),
        ]);
        $inspection = $manager->inspect('frankenphp');
        self::assertSame(ServiceRegistrationState::REGISTERED, $inspection->registration);
        self::assertSame(ServiceExecutionState::RUNNING, $inspection->execution);
        self::assertSame(ServiceStartupState::ENABLED, $inspection->startup);
    }

    public function testStoppedManualService(): void
    {
        $manager = $this->manager([
            new ProcessResult(0, "STATE : 1 STOPPED\n", ''),
            new ProcessResult(0, "START_TYPE : 3 DEMAND_START\n", ''),
        ]);
        $inspection = $manager->inspect('frankenphp');
        self::assertSame(ServiceExecutionState::STOPPED, $inspection->execution);
        self::assertSame(ServiceStartupState::MANUAL, $inspection->startup);
    }

    public function testDisabledService(): void
    {
        $manager = $this->manager([
            new ProcessResult(0, "STATE : 4 RUNNING\n", ''),
            new ProcessResult(0, "START_TYPE : 4 DISABLED\n", ''),
        ]);
        self::assertSame(ServiceStartupState::DISABLED, $manager->inspect('frankenphp')->startup);
    }

    public function testMissingService(): void
    {
        $manager = $this->manager([new ProcessResult(1060, '[SC] OpenService FAILED 1060:', '')]);
        $inspection = $manager->inspect('missing-service');
        self::assertSame(ServiceRegistrationState::NOT_REGISTERED, $inspection->registration);
        self::assertSame(ServiceExecutionState::UNKNOWN, $inspection->execution);
    }

    public function testUnknownExecutionState(): void
    {
        $manager = $this->manager([
            new ProcessResult(0, "STATE : 7 PAUSED\n", ''),
            new ProcessResult(0, "START_TYPE : 2 AUTO_START\n", ''),
        ]);
        self::assertSame(ServiceExecutionState::UNKNOWN, $manager->inspect('frankenphp')->execution);
    }

    public function testInvalidServiceNameIsRejected(): void
    {
        $inspection = $this->manager([])->inspect('');
        self::assertSame(ServiceRegistrationState::ERROR, $inspection->registration);
        self::assertSame(ServiceExecutionState::ERROR, $inspection->execution);
    }
}
