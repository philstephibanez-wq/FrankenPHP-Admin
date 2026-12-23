<?php

declare(strict_types=1);

namespace App\MessageHandler;

use App\Message\ChangeSiteConfiguration;
use App\Service\OperationStore;
use App\Service\SiteDeploymentService;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Throwable;

#[AsMessageHandler]
final class ChangeSiteConfigurationHandler
{
    public function __construct(
        private readonly OperationStore $operations,
        private readonly SiteDeploymentService $deployment,
    ) {
    }

    public function __invoke(ChangeSiteConfiguration $message): void
    {
        if (!$this->operations->markRunning($message->operationId)) {
            return;
        }
        try {
            $this->deployment->applyConfiguration(
                $message->siteId,
                $message->requestedAvailability,
                $message->requestedMaintenanceEnabled,
            );
            $this->operations->markSuccess($message->operationId);
        } catch (Throwable $exception) {
            $this->operations->markFailed($message->operationId, $exception->getMessage());
            throw $exception;
        }
    }
}
