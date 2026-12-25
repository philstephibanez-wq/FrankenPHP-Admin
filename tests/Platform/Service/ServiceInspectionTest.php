<?php

declare(strict_types=1);

namespace App\Tests\Platform\Service;

use App\Platform\Service\ServiceExecutionState;
use App\Platform\Service\ServiceInspection;
use App\Platform\Service\ServiceManagerInterface;
use App\Platform\Service\ServiceRegistrationState;
use PHPUnit\Framework\TestCase;

final class ServiceInspectionTest extends TestCase
{
    public function testInspectionStates(): void
    {
        $inspection = new ServiceInspection('frankenphp', ServiceRegistrationState::REGISTERED, ServiceExecutionState::RUNNING);
        self::assertSame('frankenphp', $inspection->serviceName);
        self::assertSame(ServiceRegistrationState::REGISTERED, $inspection->registration);
        self::assertSame(ServiceExecutionState::RUNNING, $inspection->execution);
    }

    public function testMissingService(): void
    {
        $inspection = new ServiceInspection('frankenphp', ServiceRegistrationState::NOT_REGISTERED, ServiceExecutionState::UNKNOWN);
        self::assertSame(ServiceRegistrationState::NOT_REGISTERED, $inspection->registration);
        self::assertSame(ServiceExecutionState::UNKNOWN, $inspection->execution);
    }

    public function testInterfaceContract(): void
    {
        $manager = new class implements ServiceManagerInterface {
            public function inspect(string $serviceName): ServiceInspection
            {
                return new ServiceInspection($serviceName, ServiceRegistrationState::UNKNOWN, ServiceExecutionState::UNKNOWN);
            }
        };
        self::assertSame('test-service', $manager->inspect('test-service')->serviceName);
    }
}
