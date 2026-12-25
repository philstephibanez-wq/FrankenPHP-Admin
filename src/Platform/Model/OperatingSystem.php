<?php

declare(strict_types=1);

namespace App\Platform\Model;

enum OperatingSystem: string
{
    case WINDOWS = 'windows';
    case LINUX = 'linux';
    case MACOS = 'macos';
    case UNKNOWN = 'unknown';
}
