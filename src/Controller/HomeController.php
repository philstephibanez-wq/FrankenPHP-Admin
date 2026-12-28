<?php

declare(strict_types=1);

namespace App\Controller;

use App\Service\IdentityAccountStore;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Twig\Environment;

final readonly class HomeController
{
    public function __construct(
        private Environment $twig,
        private IdentityAccountStore $accounts,
    ) {
    }

    #[Route('/', name: 'app_home', methods: ['GET'])]
    public function home(): Response
    {
        return new Response($this->twig->render('home/index.html.twig', [
            'has_admin' => $this->accounts->hasAdministrator(),
        ]), Response::HTTP_OK, [
            'Cache-Control' => 'no-store, private',
            'X-Robots-Tag' => 'noindex, nofollow',
        ]);
    }
}
