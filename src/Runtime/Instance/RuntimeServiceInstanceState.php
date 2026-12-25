<?php

declare(strict_types=1);

namespace App\Runtime\Instance;

enum RuntimeServiceInstanceState: string
{
    case UNKNOWN = 'unknown';
    case STOPPED = 'stopped';
    case STARTING = 'starting';
    case RUNNING = 'running';
    case DEGRADED = 'degraded';
}
