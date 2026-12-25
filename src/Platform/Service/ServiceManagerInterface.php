<?php

declare(strict_types=1);

namespace App\Platform\Service;

interface ServiceManagerInterface
{
    public function inspect(string $serviceName): ServiceInspection;
}
