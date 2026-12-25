<?php

declare(strict_types=1);

namespace App\Controller;

use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Twig\Environment;

final readonly class AdministratorLoginController
{
    public function __construct(private Environment $twig)
    {
    }

    #[Route('/admin/login', name: 'admin_login', methods: ['GET'])]
    public function login(): Response
    {
        return new Response($this->twig->render('security/admin_login.html.twig'), Response::HTTP_OK, [
            'Cache-Control' => 'no-store',
        ]);
    }

    #[Route('/admin/login/failed', name: 'admin_login_failed', methods: ['GET'])]
    public function failed(): Response
    {
        return new Response($this->twig->render('security/admin_login.html.twig', [
            'error' => 'La connexion Google n’a pas pu être validée ou ce compte n’est pas autorisé.',
        ]), Response::HTTP_UNAUTHORIZED, ['Cache-Control' => 'no-store']);
    }
}
