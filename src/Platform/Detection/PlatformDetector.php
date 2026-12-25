<?php

declare(strict_types=1);

namespace App\Platform\Detection;

use App\Platform\Model\Architecture;
use App\Platform\Model\OperatingSystem;
use App\Platform\Model\PlatformInfo;

final class PlatformDetector
{
    public function detect(): PlatformInfo
    {
        $os = $this->detectOperatingSystem();
        $architecture = $this->detectArchitecture();

        return new PlatformInfo(
            operatingSystem: $os,
            architecture: $architecture,
            phpBinary: PHP_BINARY,
            directorySeparator: DIRECTORY_SEPARATOR,
            serviceManager: $this->detectServiceManager($os),
        );
    }

    private function detectOperatingSystem(): OperatingSystem
    {
        return match (PHP_OS_FAMILY) {
            'Windows' => OperatingSystem::WINDOWS,
            'Linux' => OperatingSystem::LINUX,
            'Darwin' => OperatingSystem::MACOS,
            default => OperatingSystem::UNKNOWN,
        };
    }

    private function detectArchitecture(): Architecture
    {
        return match (strtolower(php_uname('m'))) {
            'x86_64', 'amd64' => Architecture::X86_64,
            'aarch64', 'arm64' => Architecture::ARM64,
            'i386', 'i486', 'i586', 'i686', 'x86' => Architecture::X86,
            'armv7l', 'armv6l' => Architecture::ARM,
            default => Architecture::UNKNOWN,
        };
    }

    private function detectServiceManager(OperatingSystem $os): ?string
    {
        if ($os === OperatingSystem::WINDOWS) {
            return 'windows_scm';
        }

        if ($os === OperatingSystem::LINUX
            && is_dir('/run/systemd/system')
            && $this->isExecutableAvailable('systemctl')) {
            return 'systemd';
        }

        return null;
    }

    private function isExecutableAvailable(string $executable): bool
    {
        $path = getenv('PATH') ?: '';
        $directories = explode(PATH_SEPARATOR, $path);

        foreach ($directories as $directory) {
            if ($directory === '') {
                continue;
            }

            $candidate = $directory . DIRECTORY_SEPARATOR . $executable;

            if (is_file($candidate) && is_executable($candidate)) {
                return true;
            }
        }

        return false;
    }
}
