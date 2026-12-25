<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Controller\PersonalOidcController;
use App\Service\ExternalIdentityProviderRegistry;
use App\Service\IdentityAccountStore;
use App\Service\OidcLoginTransactionStore;
use App\Service\PersonalOidcLoginService;
use Doctrine\DBAL\DriverManager;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Twig\Environment;

final class PersonalOidcControllerTest extends TestCase
{
    public function testCallbackRejectsMissingStateAndCodeWithoutCreatingSessionIdentity(): void
    {
        $controller = $this->controller('https://identity.example.test');
        $request = Request::create('/identity/personal/google/callback');
        $request->setSession(new Session(new MockArraySessionStorage()));

        $response = $controller->callback('google', $request, $this->loginService());

        self::assertSame(400, $response->getStatusCode());
        self::assertFalse($request->getSession()->has('fpa_personal_identity'));
        self::assertSame('no-store, private', $response->headers->get('Cache-Control'));
    }

    public function testStartRejectsAnUntrustedHttpOriginBeforeProviderLookup(): void
    {
        $controller = $this->controller('http://login.example.test');
        $router = $this->createMock(UrlGeneratorInterface::class);

        $response = $controller->start('google', $this->loginService(), $router);

        self::assertSame(503, $response->getStatusCode());
        self::assertSame('no-store, private', $response->headers->get('Cache-Control'));
    }

    public function testLogoutRejectsInvalidCsrfTokenWithoutChangingSession(): void
    {
        $csrf = $this->createMock(CsrfTokenManagerInterface::class);
        $csrf->expects(self::once())
            ->method('isTokenValid')
            ->with(self::callback(
                static fn (CsrfToken $token): bool => $token->getId() === 'personal_oidc_logout'
                    && $token->getValue() === 'invalid',
            ))
            ->willReturn(false);

        $controller = new PersonalOidcController(
            'https://identity.example.test',
            $this->createMock(Environment::class),
            $csrf,
        );
        $request = Request::create('/identity/personal/logout', 'POST', ['_token' => 'invalid']);
        $session = new Session(new MockArraySessionStorage());
        $session->set('fpa_personal_identity', ['account_id' => str_repeat('a', 32)]);
        $request->setSession($session);

        $response = $controller->logout($request);

        self::assertSame(403, $response->getStatusCode());
        self::assertTrue($session->has('fpa_personal_identity'));
    }

    public function testLogoutRemovesPersonalIdentityWhenCsrfTokenIsValid(): void
    {
        $csrf = $this->createMock(CsrfTokenManagerInterface::class);
        $csrf->expects(self::once())->method('isTokenValid')->willReturn(true);

        $controller = new PersonalOidcController(
            'https://identity.example.test',
            $this->createMock(Environment::class),
            $csrf,
        );
        $request = Request::create('/identity/personal/logout', 'POST', ['_token' => 'valid']);
        $session = new Session(new MockArraySessionStorage());
        $session->set('fpa_personal_identity', ['account_id' => str_repeat('a', 32)]);
        $request->setSession($session);

        $response = $controller->logout($request);

        self::assertSame(204, $response->getStatusCode());
        self::assertFalse($session->has('fpa_personal_identity'));
    }

    private function controller(string $publicBaseUrl): PersonalOidcController
    {
        return new PersonalOidcController(
            $publicBaseUrl,
            $this->createMock(Environment::class),
            $this->createMock(CsrfTokenManagerInterface::class),
        );
    }

    private function loginService(): PersonalOidcLoginService
    {
        $connection = DriverManager::getConnection([
            'driver' => 'pdo_sqlite',
            'memory' => true,
        ]);
        $request = new Request();
        $request->setSession(new Session(new MockArraySessionStorage()));
        $requestStack = new RequestStack();
        $requestStack->push($request);

        return new PersonalOidcLoginService(
            new ExternalIdentityProviderRegistry([]),
            new OidcLoginTransactionStore($requestStack),
            new IdentityAccountStore($connection),
        );
    }
}
