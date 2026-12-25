<?php

declare(strict_types=1);

namespace App\Service;

use DateTimeImmutable;
use DateTimeZone;

final class AdminNotificationService
{
    public function __construct(private readonly MailQueueService $mailQueue)
    {
    }

    public function notifySecurityEvent(string $recipient, string $event, string $details): string
    {
        return $this->mailQueue->queue(
            $recipient,
            'FrankenPHP Admin — notification de sécurité',
            'security_notification',
            'security',
            [
                'event' => $event,
                'details' => $details,
                'occurred_at' => $this->utcNow(),
            ],
        );
    }

    public function notifyOperationFailure(
        string $recipient,
        string $siteId,
        string $operationId,
        string $safeSummary,
    ): string {
        return $this->mailQueue->queue(
            $recipient,
            'FrankenPHP Admin — échec d’une opération',
            'operation_failed',
            'operations',
            [
                'site_id' => $siteId,
                'operation_id' => $operationId,
                'summary' => $safeSummary,
                'occurred_at' => $this->utcNow(),
            ],
        );
    }

    private function utcNow(): string
    {
        return (new DateTimeImmutable('now', new DateTimeZone('UTC')))->format(DATE_ATOM);
    }
}
