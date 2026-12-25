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

final class PersonalOidcControllerTest extends TestCase
{
    public function testCallbackRejectsMissingStateAndCodeWithoutCreatingSessionIdentity(): void
    {
        $controller = new PersonalOidcController('https://identity.example.test');
        $request = Request::create('/identity/personal/google/callback');
        $request->setSession(new Session(new MockArraySessionStorage()));

        $response = $controller->callback('google', $request, $this->loginService());

        self::assertSame(400, $response->getStatusCode());
        self::assertFalse($request->getSession()->has('fpa_personal_identity'));
        self::assertSame('no-store, private', $response->headers->get('Cache-Control'));
    }

    public function testStartRejectsAnUntrustedHttpOrigin(): void
    {
        $controller = new PersonalOidcController('https://identity.example.test');
        $router = $this->createMock(UrlGeneratorInterface::class);

        $response = $controller->start(
            'google',
            $this->loginService(),
            $router,
            'http://login.example.test',
        );

        self::assertSame(503, $response->getStatusCode());
        self::assertSame('no-store, private', $response->headers->get('Cache-Control'));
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
