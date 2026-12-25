<?php

declare(strict_types=1);

namespace App\Platform\Service;

use App\Platform\Detection\PlatformDetector;
use RuntimeException;

final class PlatformServiceManagerFactory
{
    public function __construct(
        private readonly PlatformDetector $platformDetector,
        private readonly SystemdServiceManager $systemdManager,
        private readonly WindowsServiceManager $windowsManager,
    ) {
    }

    public function create(): ServiceManagerInterface
    {
        $platform = $this->platformDetector->detect();

        return match ($platform->serviceManager) {
            'systemd' => $this->systemdManager,
            'windows_scm' => $this->windowsManager,
            default => throw new RuntimeException(sprintf(
                'Gestion des services non disponible sur cette plateforme (%s).',
                $platform->operatingSystem->value
            )),
        };
    }
}
