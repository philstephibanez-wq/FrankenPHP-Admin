<?php

declare(strict_types=1);

namespace App\Runtime\Instance;

use DateTimeImmutable;

final readonly class UnavailableRuntimeInstanceObserver implements RuntimeInstanceObserverInterface
{
    public function inspect(RuntimeServiceInstance $instance): RuntimeInstanceObservation
    {
        return new RuntimeInstanceObservation(
            RuntimeServiceInstanceState::UNKNOWN,
            null,
            null,
            null,
            null,
            null,
            false,
            new DateTimeImmutable(),
        );
    }
}
