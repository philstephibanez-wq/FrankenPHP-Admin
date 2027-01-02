<?php

declare(strict_types=1);

namespace App\Controller;

use App\Service\IdentityAccountStore;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\Security\Http\SecurityRequestAttributes;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Component\Security\Core\Exception\CustomUserMessageAuthenticationException;
use Twig\Environment;

final readonly class AdministratorLoginController
{
    private bool $googleEnabled;

    public function __construct(
        private Environment $twig,
        private IdentityAccountStore $accounts,
        private array $enabledLocales,
        string $googleClientId,
        string $googleClientSecret,
    ) {
        $this->googleEnabled = $googleClientId !== '' && $googleClientSecret !== '';
    }

    #[Route('/login', name: 'admin_login', methods: ['GET'])]
    public function login(Request $request): Response
    {
        return $this->renderLogin(null, Response::HTTP_OK, $request);
    }

    #[Route('/login', name: 'admin_login_check', methods: ['POST'])]
    public function loginCheck(): never
    {
        throw new \LogicException('Intercepté par le form_login.');
    }

    #[Route('/login/failed', name: 'admin_login_failed', methods: ['GET'])]
    public function failed(Request $request): Response
    {
        // Message explicite si le compte existe mais n'est pas validé (code e-mail),
        // sinon message générique (anti-énumération).
        $error = 'La connexion a échoué ou ce compte ne dispose pas des droits administrateur.';
        $exception = $request->getSession()->get(SecurityRequestAttributes::AUTHENTICATION_ERROR);
        if ($exception instanceof CustomUserMessageAuthenticationException) {
            $error = $exception->getMessageKey();
        } elseif (!$exception instanceof AuthenticationException && $exception !== null) {
            $error = 'La connexion a échoué.';
        }

        return $this->renderLogin($error, Response::HTTP_UNAUTHORIZED, $request);
    }

    #[Route('/admin/login', name: 'admin_login_legacy', methods: ['GET'])]
    public function legacyLogin(UrlGeneratorInterface $urlGenerator): RedirectResponse
    {
        return new RedirectResponse($urlGenerator->generate('admin_login'), Response::HTTP_MOVED_PERMANENTLY);
    }

    #[Route('/admin/login/failed', name: 'admin_login_failed_legacy', methods: ['GET'])]
    public function legacyFailed(UrlGeneratorInterface $urlGenerator): RedirectResponse
    {
        return new RedirectResponse($urlGenerator->generate('admin_login_failed'), Response::HTTP_TEMPORARY_REDIRECT);
    }

    private function renderLogin(?string $error, int $status, Request $request): Response
    {
        return new Response($this->twig->render('security/admin_login.html.twig', [
            'google_enabled' => $this->googleEnabled,
            'has_admin' => $this->accounts->hasAdministrator(),
            'has_pending_admin' => $this->accounts->hasPendingAdministrator(),
            'locales' => $this->enabledLocales,
            'registered' => $request->query->getBoolean('registered'),
            'signup_error' => (string) $request->query->get('signup_error', ''),
            'error' => $error,
        ]), $status, [
            'Cache-Control' => 'no-store, private',
            'Referrer-Policy' => 'no-referrer',
            'X-Content-Type-Options' => 'nosniff',
            'X-Robots-Tag' => 'noindex, nofollow',
        ]);
    }
}
