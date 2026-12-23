<?php

declare(strict_types=1);

namespace App\MessageHandler;

use App\Message\ChangeSiteState;
use App\Service\OperationStore;
use App\Service\SiteDeploymentService;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Throwable;

#[AsMessageHandler]
final class ChangeSiteStateHandler
{
    public function __construct(
        private readonly OperationStore $operations,
        private readonly SiteDeploymentService $deployment,
    ) {
    }

    public function __invoke(ChangeSiteState $message): void
    {
        if (!$this->operations->markRunning($message->operationId)) {
            return;
        }

        try {
            $this->deployment->transition($message->siteId, $message->requestedState);
            $this->operations->markSuccess($message->operationId);
        } catch (Throwable $exception) {
            $this->operations->markFailed($message->operationId, $exception->getMessage());
            throw $exception;
        }
    }
}
