<?php

declare(strict_types=1);

namespace App\Identity\Provider;

use InvalidArgumentException;

final readonly class OidcProviderConfiguration
{
    /**
     * @param list<string> $scopes
     */
    public function __construct(
        public string $identifier,
        public string $issuer,
        public string $clientId,
        public string $clientSecret,
        public array $scopes = ['openid', 'profile', 'email'],
        public int $clockSkewSeconds = 60,
        public TokenEndpointAuthenticationMethod $tokenAuthenticationMethod = TokenEndpointAuthenticationMethod::CLIENT_SECRET_BASIC,
    ) {
        if (preg_match('/^[a-z][a-z0-9._-]{1,63}$/D', $identifier) !== 1) {
            throw new InvalidArgumentException('Identifiant de fournisseur OIDC invalide.');
        }

        $issuerParts = parse_url($issuer);
        if (
            filter_var($issuer, FILTER_VALIDATE_URL) === false
            || !is_array($issuerParts)
            || strtolower((string) ($issuerParts['scheme'] ?? '')) !== 'https'
            || !isset($issuerParts['host'])
            || isset($issuerParts['user'])
            || isset($issuerParts['pass'])
            || isset($issuerParts['fragment'])
            || isset($issuerParts['query'])
            || $clientId === ''
            || $clientSecret === ''
            || $clockSkewSeconds < 0
            || $clockSkewSeconds > 300
        ) {
            throw new InvalidArgumentException('Configuration du fournisseur OIDC invalide.');
        }

        if (!in_array('openid', $scopes, true)) {
            throw new InvalidArgumentException('Le scope openid est obligatoire.');
        }

        foreach ($scopes as $scope) {
            if (!is_string($scope) || preg_match('/^[A-Za-z0-9:_-]+$/D', $scope) !== 1) {
                throw new InvalidArgumentException('Scope OIDC invalide.');
            }
        }
    }
}
