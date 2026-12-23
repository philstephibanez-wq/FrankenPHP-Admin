<?php

declare(strict_types=1);

namespace App\Controller;

use App\Service\DashboardViewService;
use App\Service\OperationQueueService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use RuntimeException;
use Throwable;

final class SiteStateController extends AbstractController
{
    #[Route(
        '/sites/{id}/state',
        name: 'admin_site_transition',
        requirements: ['id' => '[a-zA-Z0-9_-]+'],
        methods: ['POST']
    )]
    public function transition(
        string $id,
        Request $request,
        OperationQueueService $queue,
        DashboardViewService $dashboardView,
    ): Response {
        if (!$this->isCsrfTokenValid(
            'site_state_' . $id,
            (string) $request->request->get('_token', '')
        )) {
            throw $this->createAccessDeniedException('Jeton CSRF invalide.');
        }

        $isHtmx = strtolower((string) $request->headers->get('HX-Request', '')) === 'true';
        $availability = $request->request->get('availability');
        $maintenance = $request->request->get('maintenance');

        try {
            if (($availability !== null) === ($maintenance !== null)) {
                throw new RuntimeException('Une seule action doit être demandée à la fois.');
            }

            if ($availability !== null) {
                $availability = (string) $availability;
                $operationId = $queue->enqueueAvailability($id, $availability);
                $description = sprintf('disponibilité %s', $availability);
            } else {
                $maintenance = (string) $maintenance;
                if (!in_array($maintenance, ['ACTIVE', 'INACTIVE'], true)) {
                    throw new RuntimeException('Mode maintenance demandé invalide.');
                }
                $operationId = $queue->enqueueMaintenance($id, $maintenance === 'ACTIVE');
                $description = sprintf('maintenance %s', $maintenance);
            }

            if ($isHtmx) {
                return $this->renderSiteUpdate($id, $dashboardView);
            }

            $this->addFlash(
                'success',
                sprintf('Demande enregistrée : %s pour %s. Opération %s en attente.', $description, $id, $operationId)
            );
        } catch (Throwable $exception) {
            if ($isHtmx) {
                return $this->renderSiteUpdate($id, $dashboardView, $exception->getMessage());
            }
            $this->addFlash('error', 'Demande non enregistrée : ' . $exception->getMessage());
        }

        return $this->redirectToRoute('admin_dashboard');
    }

    #[Route(
        '/sites/{id}/fragment',
        name: 'admin_site_fragment',
        requirements: ['id' => '[a-zA-Z0-9_-]+'],
        methods: ['GET']
    )]
    public function fragment(string $id, DashboardViewService $dashboardView): Response
    {
        return $this->renderSiteUpdate($id, $dashboardView);
    }

    private function renderSiteUpdate(
        string $id,
        DashboardViewService $dashboardView,
        ?string $requestError = null,
    ): Response {
        $data = $dashboardView->build();
        $site = null;
        foreach ($data['sites'] as $candidate) {
            if (($candidate['id'] ?? null) === $id) {
                $site = $candidate;
                break;
            }
        }

        if ($site === null) {
            throw $this->createNotFoundException('Site inconnu.');
        }

        $response = $this->render('dashboard/components/_site_update.html.twig', [
            'site' => $site,
            'pending_operation' => $data['pending_operations'][$id] ?? null,
            'request_error' => $requestError,
            'dashboard' => $data['dashboard'],
            'operations' => $data['operations'],
        ]);
        $response->headers->set('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0');
        $response->headers->set('Vary', 'HX-Request');

        return $response;
    }
}
