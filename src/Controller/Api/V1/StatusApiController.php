<?php

declare(strict_types=1);

namespace App\Controller\Api\V1;

use App\Service\IdentityAccountStore;
use Doctrine\DBAL\Connection;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;

#[Route('/api/v1')]
final class StatusApiController extends AbstractController
{
    public function __construct(
        #[Autowire('%kernel.enabled_locales%')]
        private readonly array $enabledLocales,
        #[Autowire('%kernel.default_locale%')]
        private readonly string $defaultLocale,
    ) {
    }

    #[Route('/status', name: 'api_v1_status', methods: ['GET'])]
    public function status(Request $request, Connection $connection, IdentityAccountStore $accounts): JsonResponse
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
            'locale' => $this->resolveLocale($request),
            'time' => (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))->format(DATE_ATOM),
        ]);
    }

    private function resolveLocale(Request $request): string
    {
        $accept = (string) $request->headers->get('Accept-Language', '');
        if (preg_match('/([a-z]{2})[_-]([A-Z]{2})/', $accept, $m)) {
            $candidate = $m[1].'_'.strtoupper($m[2]);
            if (in_array($candidate, $this->enabledLocales, true)) {
                return $candidate;
            }
        }

        return $this->defaultLocale;
    }
}
