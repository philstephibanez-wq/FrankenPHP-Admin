<?php

declare(strict_types=1);

namespace App\Runtime\Instance;

interface RuntimeInstanceObserverInterface
{
    public function inspect(RuntimeServiceInstance $instance): RuntimeInstanceObservation;
}
