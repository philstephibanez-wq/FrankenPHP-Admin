<?php

declare(strict_types=1);

namespace App\Service;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

final class FrankenPhpAdminService
{
    public function __construct(
        private readonly HttpClientInterface $httpClient,
        #[Autowire('%env(FRANKENPHP_ADMIN_API_URL)%')]
        private readonly string $apiBaseUrl,
    ) {
    }

    public function getConfiguration(): array
    {
        try {
            $response = $this->httpClient->request(
                'GET',
                rtrim($this->apiBaseUrl, '/') . '/config/',
                ['timeout' => 3],
            );

            $status = $response->getStatusCode();
            $data = $response->toArray(false);

            return [
                'available' => $status === 200,
                'status_code' => $status,
                'data' => $data,
                'error' => null,
            ];
        } catch (TransportExceptionInterface $exception) {
            return [
                'available' => false,
                'status_code' => null,
                'data' => [],
                'error' => $exception->getMessage(),
            ];
        }
    }

    public function getDemoStatus(): array
    {
        try {
            $response = $this->httpClient->request(
                'GET',
                'http://127.0.0.1:80/',
                ['timeout' => 3],
            );

            return [
                'available' => $response->getStatusCode() === 200,
                'status_code' => $response->getStatusCode(),
                'error' => null,
            ];
        } catch (TransportExceptionInterface $exception) {
            return [
                'available' => false,
                'status_code' => null,
                'error' => $exception->getMessage(),
            ];
        }
    }

    public function getDashboardData(): array
    {
        return [
            'api' => $this->getConfiguration(),
            'demo' => $this->getDemoStatus(),
        ];
    }
}
