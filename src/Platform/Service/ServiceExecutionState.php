<?php

declare(strict_types=1);

namespace App\Platform\Service;

enum ServiceExecutionState: string
{
    case RUNNING = 'running';
    case STOPPED = 'stopped';
    case STARTING = 'starting';
    case STOPPING = 'stopping';
    case UNKNOWN = 'unknown';
    case ERROR = 'error';
}
