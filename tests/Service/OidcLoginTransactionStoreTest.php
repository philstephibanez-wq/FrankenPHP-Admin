<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Identity\Provider\ExternalIdentity;
use App\Identity\Provider\ExternalIdentityProviderInterface;
use App\Identity\Provider\ProviderProtocol;
use App\Service\OidcLoginTransactionStore;
use LogicException;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;

final class OidcLoginTransactionStoreTest extends TestCase
{
    public function testStoresAndConsumesTransactionExactlyOnce(): void
    {
        [$store, $provider] = $this->createStoreAndProvider();

        $authorizationUrl = $store->begin(
            $provider,
            'https://app.example.test/auth/google/callback',
        );

        self::assertStringStartsWith('https://identity.example.test/authorize?', $authorizationUrl);
        self::assertSame(43, strlen($provider->lastState));
        self::assertSame(43, strlen($provider->lastNonce));
        self::assertSame(43, strlen($provider->lastChallenge));

        $transaction = $store->consume('google', $provider->lastState);

        self::assertSame('google', $transaction->providerIdentifier);
        self::assertSame($provider->lastNonce, $transaction->nonce);
        self::assertSame(86, strlen($transaction->codeVerifier));
        self::assertSame('https://app.example.test/auth/google/callback', $transaction->redirectUri);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('inconnue ou déjà consommée');

        $store->consume('google', $provider->lastState);
    }

    public function testRejectsProviderMismatchAndConsumesTheState(): void
    {
        [$store, $provider] = $this->createStoreAndProvider();
        $store->begin($provider, 'https://app.example.test/auth/google/callback');

        try {
            $store->consume('github', $provider->lastState);
            self::fail('Provider mismatch must be rejected.');
        } catch (RuntimeException $exception) {
            self::assertStringContainsString('ne correspond pas', $exception->getMessage());
        }

        $this->expectException(RuntimeException::class);
        $store->consume('google', $provider->lastState);
    }

    public function testRejectsExpiredTransaction(): void
    {
        [$store, $provider, $session] = $this->createStoreAndProvider();
        $store->begin($provider, 'https://app.example.test/auth/google/callback');

        $transactions = $session->get('_fpa_oidc_login_transactions');
        $stateHash = hash('sha256', $provider->lastState);
        $transactions[$stateHash]['expires_at'] = time() - 1;
        $session->set('_fpa_oidc_login_transactions', $transactions);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('expirée');

        $store->consume('google', $provider->lastState);
    }

    public function testLimitsConcurrentPendingTransactions(): void
    {
        [$store, $provider] = $this->createStoreAndProvider();

        for ($index = 0; $index < 5; $index++) {
            $store->begin($provider, 'https://app.example.test/auth/google/callback');
        }

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Trop de tentatives');

        $store->begin($provider, 'https://app.example.test/auth/google/callback');
    }

    public function testRejectsMalformedState(): void
    {
        [$store] = $this->createStoreAndProvider();

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('state OIDC invalide');

        $store->consume('google', 'not-a-state');
    }

    /**
     * @return array{OidcLoginTransactionStore, ExternalIdentityProviderInterface&object, Session}
     */
    private function createStoreAndProvider(): array
    {
        $session = new Session(new MockArraySessionStorage());
        $request = new Request();
        $request->setSession($session);

        $requestStack = new RequestStack();
        $requestStack->push($request);

        $provider = new class implements ExternalIdentityProviderInterface {
            public string $lastState = '';
            public string $lastNonce = '';
            public string $lastChallenge = '';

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
                $this->lastState = $state;
                $this->lastNonce = $nonce ?? '';
                $this->lastChallenge = $codeChallenge;

                return 'https://identity.example.test/authorize?state=' . rawurlencode($state);
            }

            public function resolveIdentity(
                string $authorizationCode,
                string $redirectUri,
                string $codeVerifier,
                ?string $nonce = null,
            ): ExternalIdentity {
                throw new LogicException('Not used by this test double.');
            }
        };

        return [new OidcLoginTransactionStore($requestStack), $provider, $session];
    }
}
