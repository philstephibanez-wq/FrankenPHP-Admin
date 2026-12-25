<?php

declare(strict_types=1);

namespace App\Platform\Model;

enum Architecture: string
{
    case X86_64 = 'x86_64';
    case ARM64 = 'arm64';
    case X86 = 'x86';
    case ARM = 'arm';
    case UNKNOWN = 'unknown';
}
