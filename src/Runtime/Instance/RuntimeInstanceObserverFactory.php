<?php

declare(strict_types=1);

namespace App\Runtime\Instance;

use App\Platform\Detection\PlatformDetector;
use App\Platform\Model\OperatingSystem;

final readonly class RuntimeInstanceObserverFactory
{
    public function __construct(
        private PlatformDetector $platformDetector,
        private SystemdRuntimeInstanceObserver $systemdObserver,
        private WindowsScmRuntimeInstanceObserver $windowsObserver,
        private UnavailableRuntimeInstanceObserver $unavailableObserver,
    ) {
    }

    public function create(): RuntimeInstanceObserverInterface
    {
        $platform = $this->platformDetector->detect();

        if ($platform->operatingSystem === OperatingSystem::LINUX
            && $platform->serviceManager === 'systemd') {
            return $this->systemdObserver;
        }

        if ($platform->operatingSystem === OperatingSystem::WINDOWS
            && $platform->serviceManager === 'windows_scm') {
            return $this->windowsObserver;
        }

        return $this->unavailableObserver;
    }
}
