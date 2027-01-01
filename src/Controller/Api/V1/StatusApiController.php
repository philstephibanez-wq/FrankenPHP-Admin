<?php

declare(strict_types=1);

namespace App\Controller\Api\V1;

use App\Service\IdentityAccountStore;
use Doctrine\DBAL\Connection;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;

#[Route('/api/v1')]
final class StatusApiController extends AbstractController
{
    #[Route('/status', name: 'api_v1_status', methods: ['GET'])]
    public function status(Connection $connection, IdentityAccountStore $accounts): JsonResponse
    {
        try {
            $connection->fetchOne('SELECT 1');
            $dbOk = true;
        } catch (\Throwable) {
            $dbOk = false;
        }

        return $this->json([
            'service' => 'frankenphp-admin',
            'version' => $_SERVER['APP_VERSION'] ?? 'dev',
            'status' => $dbOk ? 'ok' : 'degraded',
            'checks' => [
                'database' => $dbOk ? 'ok' : 'error',
                'active_administrators' => $accounts->countActiveAdministrators(),
            ],
            'locale' => $this->resolveLocale(),
            'time' => (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))->format(DATE_ATOM),
        ]);
    }

    private function resolveLocale(): string
    {
        $accept = (string) $this->container->get('request_stack')->getCurrentRequest()?->headers->get('Accept-Language', '');
        if (preg_match('/([a-z]{2})[_-]([A-Z]{2})/', $accept, $m)) {
            $candidate = $m[1].'_'.strtoupper($m[2]);
            $enabled = $this->container->getParameter('kernel.enabled_locales');
            if (in_array($candidate, $enabled, true)) {
                return $candidate;
            }
        }

        return (string) $this->container->getParameter('kernel.default_locale');
    }
}
