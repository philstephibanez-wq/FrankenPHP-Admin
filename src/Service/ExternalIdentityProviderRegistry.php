<?php

declare(strict_types=1);

namespace App\Service;

use App\Identity\Provider\ExternalIdentityProviderInterface;
use InvalidArgumentException;
use RuntimeException;

final class ExternalIdentityProviderRegistry
{
    /** @var array<string, ExternalIdentityProviderInterface> */
    private array $providers = [];

    /**
     * @param iterable<ExternalIdentityProviderInterface> $providers
     */
    public function __construct(iterable $providers)
    {
        foreach ($providers as $provider) {
            $identifier = $provider->identifier();
            if (isset($this->providers[$identifier])) {
                throw new InvalidArgumentException(sprintf('Fournisseur externe dupliqué : %s.', $identifier));
            }

            $this->providers[$identifier] = $provider;
        }
    }

    public function get(string $identifier): ExternalIdentityProviderInterface
    {
        $provider = $this->providers[$identifier] ?? null;
        if ($provider === null) {
            throw new RuntimeException(sprintf('Fournisseur d’identité externe inconnu : %s.', $identifier));
        }

        return $provider;
    }

    /** @return list<string> */
    public function identifiers(): array
    {
        return array_keys($this->providers);
    }
}
