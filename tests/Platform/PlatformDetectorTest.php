<?php

declare(strict_types=1);

namespace App\Tests\Platform;

use App\Platform\Detection\PlatformDetector;
use App\Platform\Model\Architecture;
use App\Platform\Model\OperatingSystem;
use PHPUnit\Framework\TestCase;

final class PlatformDetectorTest extends TestCase
{
    public function testDetectsCurrentOperatingSystem(): void
    {
        $info = (new PlatformDetector())->detect();
        self::assertContains($info->operatingSystem, OperatingSystem::cases());
    }

    public function testDetectsCurrentArchitecture(): void
    {
        $info = (new PlatformDetector())->detect();
        self::assertContains($info->architecture, Architecture::cases());
    }

    public function testReturnsCurrentPhpBinary(): void
    {
        $info = (new PlatformDetector())->detect();
        self::assertSame(PHP_BINARY, $info->phpBinary);
    }

    public function testReturnsNativeDirectorySeparator(): void
    {
        $info = (new PlatformDetector())->detect();
        self::assertSame(DIRECTORY_SEPARATOR, $info->directorySeparator);
    }

    public function testServiceManagerIsExplicitlyIdentified(): void
    {
        $info = (new PlatformDetector())->detect();
        self::assertContains($info->serviceManager, [null, 'systemd', 'windows_scm']);
        self::assertSame($info->serviceManager !== null, $info->supportsServiceManagement());
    }
}
