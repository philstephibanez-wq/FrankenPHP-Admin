<?php

declare(strict_types=1);

namespace App\Runtime\Instance;

final readonly class RuntimeTargetResolution
{
    public function __construct(
        public string $runtimeTargetId,
        public string $runtimeId,
        public string $serviceInstanceId,
        public string $upstream,
        public string $executableDigest,
    ) {
    }
}
