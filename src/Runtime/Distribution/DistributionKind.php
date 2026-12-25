<?php

declare(strict_types=1);

namespace App\Runtime\Distribution;

enum DistributionKind: string
{
    case NATIVE_BINARY = 'native_binary';
    case CONTAINER_IMAGE = 'container_image';
    case CUSTOM_BUILD = 'custom_build';
}
