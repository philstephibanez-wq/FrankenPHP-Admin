<?php

declare(strict_types=1);

namespace App\Controller\Api\V1;

use App\Service\CaddyConfigurationManager;
use App\Service\SiteRegistryService;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;

#[Route('/api/v1/sites')]
final class SiteApiController extends AbstractController
{
    #[Route('', name: 'api_v1_sites_list', methods: ['GET'])]
    public function list(SiteRegistryService $registry): JsonResponse
    {
        return $this->json(['sites' => $registry->listSites()]);
    }

    #[Route('/{id}/state', name: 'api_v1_sites_state', methods: ['POST'])]
    public function state(string $id, Request $request, CaddyConfigurationManager $manager): JsonResponse
    {
        $body = json_decode($request->getContent(), true);
        $state = strtoupper((string) ($body['state'] ?? $request->request->get('state', '')));
        if (!in_array($state, ['ON', 'OFF', 'MAINTENANCE'], true)) {
            return $this->json(['error' => 'bad_request', 'message' => 'state must be ON, OFF or MAINTENANCE'], Response::HTTP_BAD_REQUEST);
        }

        try {
            $result = $manager->prepare($id, $state);
        } catch (\RuntimeException $e) {
            return $this->json(['error' => 'not_found', 'message' => $e->getMessage()], Response::HTTP_NOT_FOUND);
        }

        return $this->json(['site' => $id, 'state' => $state, 'candidate' => $result['candidate'] ?? null]);
    }
}
