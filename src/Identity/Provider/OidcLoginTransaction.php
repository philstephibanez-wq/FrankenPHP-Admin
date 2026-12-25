<?php

declare(strict_types=1);

namespace App\Identity\Provider;

final readonly class OidcLoginTransaction
{
    public function __construct(
        public string $providerIdentifier,
        public string $nonce,
        public string $codeVerifier,
        public string $redirectUri,
    ) {
    }
}
