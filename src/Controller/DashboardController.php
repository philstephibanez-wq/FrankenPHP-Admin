<?php

declare(strict_types=1);

namespace App\Controller;

use App\Service\DashboardViewService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class DashboardController extends AbstractController
{
    #[Route('/admin', name: 'admin_dashboard', methods: ['GET'])]
    public function index(DashboardViewService $dashboardView): Response
    {
        $response = $this->render('dashboard/index.html.twig', $dashboardView->build());
        $response->headers->set('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0');

        return $response;
    }
}
