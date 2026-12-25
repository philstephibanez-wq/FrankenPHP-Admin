<?php

declare(strict_types=1);

namespace App\Platform\Service;

enum ServiceStartupState: string
{
    case ENABLED = 'enabled';
    case MANUAL = 'manual';
    case DISABLED = 'disabled';
    case STATIC = 'static';
    case MASKED = 'masked';
    case UNKNOWN = 'unknown';
    case ERROR = 'error';
}
