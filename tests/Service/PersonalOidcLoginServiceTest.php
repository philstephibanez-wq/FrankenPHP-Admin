<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Command\SetupIdentityCommand;
use App\Identity\IdentityAccountStatus;
use App\Identity\IdentityAccountType;
use App\Identity\Provider\ExternalIdentity;
use App\Identity\Provider\ExternalIdentityProviderInterface;
use App\Identity\Provider\ProviderProtocol;
use App\Service\ExternalIdentityProviderRegistry;
use App\Service\IdentityAccountStore;
use App\Service\OidcLoginTransactionStore;
use App\Service\PersonalOidcLoginService;
use Doctrine\DBAL\DriverManager;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;

final class PersonalOidcLoginServiceTest extends TestCase
{
    public function testCompletesLoginForAnActivePreProvisionedPersonalAccount(): void
    {
        [$service, $accounts, $provider] = $this->createFixture();
        $accountId = $accounts->createAccount(
            IdentityAccountType::PERSONAL,
            IdentityAccountStatus::ACTIVE,
            'person@example.test',
            true,
        );
        $accounts->linkProvider($accountId, new ExternalIdentity('google', 'google-subject'));

        $service->begin('google', 'https://app.example.test/auth/google/callback');
        self::assertSame(
            $accountId,
            $service->complete('google', $provider->lastState, 'authorization-code'),
        );
    }

    public function testRejectsAnIdentityWithoutAnExplicitlyLinkedAccount(): void
    {
        [$service, , $provider] = $this->createFixture();
        $service->begin('google', 'https://app.example.test/auth/google/callback');

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('pré-provisionné');

        $service->complete('google', $provider->lastState, 'authorization-code');
    }

    public function testRejectsSuspendedAccounts(): void
    {
        [$service, $accounts, $provider] = $this->createFixture();
        $accountId = $accounts->createAccount(
            IdentityAccountType::PERSONAL,
            IdentityAccountStatus::SUSPENDED,
        );
        $accounts->linkProvider($accountId, new ExternalIdentity('google', 'google-subject'));
        $service->begin('google', 'https://app.example.test/auth/google/callback');

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('non autorisé');

        $service->complete('google', $provider->lastState, 'authorization-code');
    }

    public function testRejectsAdministratorAccountsOnPersonalLogin(): void
    {
        [$service, $accounts, $provider] = $this->createFixture();
        $accountId = $accounts->createAccount(
            IdentityAccountType::ADMINISTRATOR,
            IdentityAccountStatus::ACTIVE,
        );
        $accounts->linkProvider($accountId, new ExternalIdentity('google', 'google-subject'));
        $service->begin('google', 'https://app.example.test/auth/google/callback');

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('non autorisé');

        $service->complete('google', $provider->lastState, 'authorization-code');
    }

    public function testCallbackTransactionCannotBeReplayed(): void
    {
        [$service, $accounts, $provider] = $this->createFixture();
        $accountId = $accounts->createAccount(
            IdentityAccountType::PERSONAL,
            IdentityAccountStatus::ACTIVE,
        );
        $accounts->linkProvider($accountId, new ExternalIdentity('google', 'google-subject'));
        $service->begin('google', 'https://app.example.test/auth/google/callback');
        $state = $provider->lastState;

        self::assertSame($accountId, $service->complete('google', $state, 'authorization-code'));

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('inconnue ou déjà consommée');

        $service->complete('google', $state, 'authorization-code');
    }

    /**
     * @return array{PersonalOidcLoginService, IdentityAccountStore, ExternalIdentityProviderInterface&object}
     */
    private function createFixture(): array
    {
        $connection = DriverManager::getConnection([
            'driver' => 'pdo_sqlite',
            'memory' => true,
        ]);
        $setup = new SetupIdentityCommand($connection);
        self::assertSame(
            Command::SUCCESS,
            $setup->run(new ArrayInput([]), new BufferedOutput()),
        );

        $accounts = new IdentityAccountStore($connection);
        $session = new Session(new MockArraySessionStorage());
        $request = new Request();
        $request->setSession($session);
        $requestStack = new RequestStack();
        $requestStack->push($request);

        $provider = new class implements ExternalIdentityProviderInterface {
            public string $lastState = '';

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

                return 'https://accounts.google.test/authorize?state=' . rawurlencode($state);
            }

            public function resolveIdentity(
                string $authorizationCode,
                string $redirectUri,
                string $codeVerifier,
                ?string $nonce = null,
            ): ExternalIdentity {
                self::assertSame('authorization-code', $authorizationCode);
                self::assertSame('https://app.example.test/auth/google/callback', $redirectUri);
                self::assertNotSame('', $codeVerifier);
                self::assertNotSame('', $nonce);

                return new ExternalIdentity('google', 'google-subject');
            }
        };

        $registry = new ExternalIdentityProviderRegistry([$provider]);
        $transactions = new OidcLoginTransactionStore($requestStack);

        return [
            new PersonalOidcLoginService($registry, $transactions, $accounts),
            $accounts,
            $provider,
        ];
    }
}
