<?php

declare(strict_types=1);

namespace App\Identity\Provider;

use RuntimeException;
use Symfony\Contracts\HttpClient\HttpClientInterface;

final readonly class GoogleOidcProvider implements ExternalIdentityProviderInterface
{
    private ?OidcProviderAdapter $adapter;

    public function __construct(
        HttpClientInterface $httpClient,
        string $clientId,
        string $clientSecret,
    ) {
        if (($clientId === '') !== ($clientSecret === '')) {
            throw new RuntimeException('La configuration Google OIDC est incomplète.');
        }

        $this->adapter = $clientId === ''
            ? null
            : new OidcProviderAdapter(
                new OidcProviderConfiguration(
                    identifier: 'google',
                    issuer: 'https://accounts.google.com',
                    clientId: $clientId,
                    clientSecret: $clientSecret,
                ),
                $httpClient,
            );
    }

    public function identifier(): string
    {
        return 'google';
    }

    public function protocol(): ProviderProtocol
    {
        return ProviderProtocol::OPENID_CONNECT;
    }

    public function authorizationUrl(
        string $state,
        string $redirectUri,
        string $codeChallenge,
        ?string $nonce = null,
    ): string {
        return $this->adapter()->authorizationUrl($state, $redirectUri, $codeChallenge, $nonce);
    }

    public function resolveIdentity(
        string $authorizationCode,
        string $redirectUri,
        string $codeVerifier,
        ?string $nonce = null,
    ): ExternalIdentity {
        return $this->adapter()->resolveIdentity(
            $authorizationCode,
            $redirectUri,
            $codeVerifier,
            $nonce,
        );
    }

    private function adapter(): OidcProviderAdapter
    {
        if ($this->adapter === null) {
            throw new RuntimeException('Le fournisseur Google OIDC est désactivé : identifiants absents.');
        }

        return $this->adapter;
    }
}
