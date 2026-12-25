<?php

declare(strict_types=1);

namespace App\Platform\Service;

enum ServiceRegistrationState: string
{
    case REGISTERED = 'registered';
    case NOT_REGISTERED = 'not_registered';
    case UNKNOWN = 'unknown';
    case ERROR = 'error';
}
