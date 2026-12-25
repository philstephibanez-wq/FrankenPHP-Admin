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
        return match ($this->platformDetector->detect()->operatingSystem) {
            OperatingSystem::LINUX => $this->systemdObserver,
            OperatingSystem::WINDOWS => $this->windowsObserver,
            default => $this->unavailableObserver,
        };
    }
}
