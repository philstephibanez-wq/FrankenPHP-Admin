<?php

declare(strict_types=1);

namespace App\Runtime\Instance;

use DateTimeImmutable;
use InvalidArgumentException;

final readonly class RuntimeInstanceObservation
{
    public function __construct(
        public RuntimeServiceInstanceState $state,
        public ?string $runtimeTargetId,
        public ?string $runtimeId,
        public ?string $executableDigest,
        public ?string $host,
        public ?int $port,
        public bool $ready,
        public DateTimeImmutable $observedAt,
    ) {
        if ($port !== null && ($port < 1 || $port > 65535)) {
            throw new InvalidArgumentException('Observed runtime port is invalid.');
        }
        if ($host !== null && (trim($host) === '' || strpbrk($host, " \t\r\n{};\"") !== false)) {
            throw new InvalidArgumentException('Observed runtime host is invalid.');
        }
        if ($executableDigest !== null && preg_match('/\Asha256:[a-f0-9]{64}\z/', $executableDigest) !== 1) {
            throw new InvalidArgumentException('Observed executable digest is invalid.');
        }
    }
}
