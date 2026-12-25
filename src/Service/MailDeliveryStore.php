<?php

declare(strict_types=1);

namespace App\Service;

use DateTimeImmutable;
use DateTimeZone;
use Doctrine\DBAL\Connection;

final class MailDeliveryStore
{
    public function __construct(private readonly Connection $connection)
    {
    }

    /**
     * @param array<string, scalar|null> $context
     */
    public function create(
        string $id,
        string $recipient,
        string $subject,
        string $template,
        string $purpose,
        array $context,
    ): void {
        $this->connection->insert('admin_mail_deliveries', [
            'id' => $id,
            'recipient' => $recipient,
            'subject' => $subject,
            'template' => $template,
            'purpose' => $purpose,
            'status' => 'PENDING',
            'attempt_count' => 0,
            'created_at' => $this->now(),
            'updated_at' => $this->now(),
        ]);
    }

    public function markSending(string $id): bool
    {
        return $this->connection->executeStatement(
            "UPDATE admin_mail_deliveries SET status = 'SENDING', attempt_count = attempt_count + 1, updated_at = ? WHERE id = ? AND status = 'PENDING'",
            [$this->now(), $id],
        ) === 1;
    }

    public function markSent(string $id): void
    {
        $now = $this->now();
        $this->connection->executeStatement(
            "UPDATE admin_mail_deliveries SET status = 'SENT', sent_at = ?, updated_at = ?, last_error = NULL WHERE id = ?",
            [$now, $now, $id],
        );
    }

    public function markFailed(string $id, string $reason): void
    {
        $this->connection->executeStatement(
            "UPDATE admin_mail_deliveries SET status = 'FAILED', updated_at = ?, last_error = ? WHERE id = ? AND status <> 'SENT'",
            [$this->now(), substr($reason, 0, 500), $id],
        );
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function getRecent(int $limit = 50): array
    {
        $limit = max(1, min($limit, 200));

        return $this->connection->fetchAllAssociative(
            'SELECT id, recipient, subject, template, purpose, status, attempt_count, created_at, updated_at, sent_at, last_error '
            . 'FROM admin_mail_deliveries ORDER BY created_at DESC, id DESC LIMIT ' . $limit,
        );
    }

    private function now(): string
    {
        return (new DateTimeImmutable('now', new DateTimeZone('UTC')))->format(DATE_ATOM);
    }
}
