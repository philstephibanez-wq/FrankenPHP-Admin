<?php

declare(strict_types=1);

namespace App\Identity\Provider;

interface ExternalIdentityProviderInterface
{
    public function identifier(): string;

    public function protocol(): ProviderProtocol;

    /**
     * Build the upstream authorization URL.
     *
     * The caller generates and stores state, nonce and PKCE values in a
     * server-side authentication transaction. OAuth 2.0 providers may ignore
     * nonce; all adapters must support PKCE where the upstream provider does.
     */
    public function authorizationUrl(
        string $state,
        string $redirectUri,
        string $codeChallenge,
        ?string $nonce = null,
    ): string;

    /**
     * Exchange the authorization code server-side and resolve the stable
     * external subject. The caller must validate state before invoking this
     * method. OIDC adapters must validate the ID Token nonce and signature.
     */
    public function resolveIdentity(
        string $authorizationCode,
        string $redirectUri,
        string $codeVerifier,
        ?string $nonce = null,
    ): ExternalIdentity;
}
