<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Controller\PersonalOidcController;
use App\Service\PersonalOidcLoginService;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

final class PersonalOidcControllerTest extends TestCase
{
    public function testCallbackRejectsMissingStateAndCodeWithoutCreatingSessionIdentity(): void
    {
        $controller = new PersonalOidcController();
        $request = Request::create('/identity/personal/google/callback');
        $request->setSession(new Session(new MockArraySessionStorage()));

        $login = $this->createMock(PersonalOidcLoginService::class);
        $login->expects(self::never())->method('complete');

        $response = $controller->callback('google', $request, $login);

        self::assertSame(400, $response->getStatusCode());
        self::assertFalse($request->getSession()->has('fpa_personal_identity'));
        self::assertSame('no-store, private', $response->headers->get('Cache-Control'));
    }

    public function testStartRejectsAnUntrustedHttpOrigin(): void
    {
        $controller = new PersonalOidcController();
        $login = $this->createMock(PersonalOidcLoginService::class);
        $login->expects(self::never())->method('begin');
        $router = $this->createMock(UrlGeneratorInterface::class);

        $response = $controller->start(
            'google',
            $login,
            $router,
            'http://login.example.test',
        );

        self::assertSame(503, $response->getStatusCode());
        self::assertSame('no-store, private', $response->headers->get('Cache-Control'));
    }
}
