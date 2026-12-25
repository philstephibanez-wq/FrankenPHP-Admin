<?php

declare(strict_types=1);

namespace App\Service;

use App\Identity\Provider\ExternalIdentityProviderInterface;
use App\Identity\Provider\OidcLoginTransaction;
use RuntimeException;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\SessionInterface;

final readonly class OidcLoginTransactionStore
{
    private const SESSION_KEY = '_fpa_oidc_login_transactions';
    private const TRANSACTION_TTL_SECONDS = 300;
    private const MAX_PENDING_TRANSACTIONS = 5;

    public function __construct(private RequestStack $requestStack)
    {
    }

    public function begin(
        ExternalIdentityProviderInterface $provider,
        string $redirectUri,
    ): string {
        $session = $this->session();
        $now = time();
        $transactions = $this->readTransactions($session);

        foreach ($transactions as $hash => $transaction) {
            if (!is_array($transaction) || ($transaction['expires_at'] ?? 0) <= $now) {
                unset($transactions[$hash]);
            }
        }

        if (count($transactions) >= self::MAX_PENDING_TRANSACTIONS) {
            throw new RuntimeException('Trop de tentatives de connexion OIDC simultanées.');
        }

        $state = $this->base64UrlEncode(random_bytes(32));
        $nonce = $this->base64UrlEncode(random_bytes(32));
        $codeVerifier = $this->base64UrlEncode(random_bytes(64));
        $codeChallenge = $this->base64UrlEncode(hash('sha256', $codeVerifier, true));
        $stateHash = hash('sha256', $state);

        $authorizationUrl = $provider->authorizationUrl($state, $redirectUri, $codeChallenge, $nonce);

        $transactions[$stateHash] = [
            'provider' => $provider->identifier(),
            'nonce' => $nonce,
            'code_verifier' => $codeVerifier,
            'redirect_uri' => $redirectUri,
            'expires_at' => $now + self::TRANSACTION_TTL_SECONDS,
        ];

        $session->set(self::SESSION_KEY, $transactions);

        return $authorizationUrl;
    }

    public function consume(string $providerIdentifier, string $state): OidcLoginTransaction
    {
        if (preg_match('/^[A-Za-z0-9_-]{43}$/D', $state) !== 1) {
            throw new RuntimeException('Paramètre state OIDC invalide.');
        }

        $session = $this->session();
        $transactions = $this->readTransactions($session);
        $stateHash = hash('sha256', $state);
        $transaction = $transactions[$stateHash] ?? null;

        // Consume before any remote token exchange: a callback is single-use.
        unset($transactions[$stateHash]);
        $session->set(self::SESSION_KEY, $transactions);

        if (!is_array($transaction)) {
            throw new RuntimeException('Transaction OIDC inconnue ou déjà consommée.');
        }

        if (($transaction['expires_at'] ?? 0) <= time()) {
            throw new RuntimeException('Transaction OIDC expirée.');
        }

        if (!is_string($transaction['provider'] ?? null)
            || !hash_equals($transaction['provider'], $providerIdentifier)
        ) {
            throw new RuntimeException('Le fournisseur ne correspond pas à la transaction OIDC.');
        }

        foreach (['nonce', 'code_verifier', 'redirect_uri'] as $required) {
            if (!is_string($transaction[$required] ?? null) || $transaction[$required] === '') {
                throw new RuntimeException('Transaction OIDC corrompue.');
            }
        }

        return new OidcLoginTransaction(
            providerIdentifier: $providerIdentifier,
            nonce: $transaction['nonce'],
            codeVerifier: $transaction['code_verifier'],
            redirectUri: $transaction['redirect_uri'],
        );
    }

    private function session(): SessionInterface
    {
        $session = $this->requestStack->getSession();
        if ($session === null) {
            throw new RuntimeException('Une session serveur est obligatoire pour le flux OIDC.');
        }

        return $session;
    }

    /**
     * @return array<string, mixed>
     */
    private function readTransactions(SessionInterface $session): array
    {
        $transactions = $session->get(self::SESSION_KEY, []);

        return is_array($transactions) ? $transactions : [];
    }

    private function base64UrlEncode(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }
}
