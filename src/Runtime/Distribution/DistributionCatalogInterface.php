<?php

declare(strict_types=1);

namespace App\Runtime\Distribution;

use App\Platform\Model\PlatformInfo;

interface DistributionCatalogInterface
{
    /**
     * Return only candidates applicable to the supplied local platform.
     *
     * @return list<DistributionCandidate>
     */
    public function findAvailable(PlatformInfo $platform): array;
}
