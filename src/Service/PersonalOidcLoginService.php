<?php

declare(strict_types=1);

namespace App\Service;

use App\Identity\IdentityAccountStatus;
use App\Identity\IdentityAccountType;
use RuntimeException;

final readonly class PersonalOidcLoginService
{
    public function __construct(
        private ExternalIdentityProviderRegistry $providers,
        private OidcLoginTransactionStore $transactions,
        private IdentityAccountStore $accounts,
    ) {
    }

    public function begin(string $providerIdentifier, string $redirectUri): string
    {
        return $this->transactions->begin(
            $this->providers->get($providerIdentifier),
            $redirectUri,
        );
    }

    /**
     * Consume a provider-denied callback so its state cannot be replayed.
     */
    public function cancel(string $providerIdentifier, string $state): void
    {
        $this->transactions->consume($providerIdentifier, $state);
    }

    /**
     * Consume and validate one OIDC callback.
     *
     * Returns only the immutable internal account identifier. The caller must
     * rotate the session identifier before establishing an authenticated
     * application session. No account is created or linked here.
     */
    public function complete(
        string $providerIdentifier,
        string $state,
        string $authorizationCode,
    ): string {
        if ($authorizationCode === '' || strlen($authorizationCode) > 2048) {
            throw new RuntimeException('Code d’autorisation OIDC absent ou invalide.');
        }

        $provider = $this->providers->get($providerIdentifier);
        $transaction = $this->transactions->consume($providerIdentifier, $state);
        $identity = $provider->resolveIdentity(
            $authorizationCode,
            $transaction->redirectUri,
            $transaction->codeVerifier,
            $transaction->nonce,
        );

        $account = $this->accounts->findByProvider(
            $identity->providerIdentifier,
            $identity->subject,
        );

        if ($account === null) {
            throw new RuntimeException('Aucun compte personnel pré-provisionné ne correspond à cette identité.');
        }

        if (
            ($account['account_type'] ?? null) !== IdentityAccountType::PERSONAL->value
            || ($account['status'] ?? null) !== IdentityAccountStatus::ACTIVE->value
            || !is_string($account['id'] ?? null)
            || preg_match('/^[a-f0-9]{32}$/D', $account['id']) !== 1
        ) {
            throw new RuntimeException('Le compte personnel est absent, inactif ou non autorisé pour cette connexion.');
        }

        return $account['id'];
    }
}
