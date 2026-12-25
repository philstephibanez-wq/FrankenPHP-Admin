<?php

declare(strict_types=1);

namespace App\Controller;

use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Routing\Attribute\Route;
use Twig\Environment;

final readonly class AdministratorLoginController
{
    private bool $googleEnabled;

    public function __construct(
        private Environment $twig,
        string $googleClientId,
        string $googleClientSecret,
    ) {
        $this->googleEnabled = $googleClientId !== '' && $googleClientSecret !== '';
    }

    #[Route('/login', name: 'admin_login', methods: ['GET'])]
    public function login(): Response
    {
        return $this->renderLogin();
    }

    #[Route('/login/failed', name: 'admin_login_failed', methods: ['GET'])]
    public function failed(): Response
    {
        return $this->renderLogin(
            'La connexion a échoué ou ce compte ne dispose pas des droits administrateur.',
            Response::HTTP_UNAUTHORIZED,
        );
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

    private function renderLogin(?string $error = null, int $status = Response::HTTP_OK): Response
    {
        return new Response($this->twig->render('security/admin_login.html.twig', [
            'google_enabled' => $this->googleEnabled,
            'error' => $error,
        ]), $status, [
            'Cache-Control' => 'no-store, private',
            'Referrer-Policy' => 'no-referrer',
            'X-Content-Type-Options' => 'nosniff',
            'X-Robots-Tag' => 'noindex, nofollow',
        ]);
    }
}
