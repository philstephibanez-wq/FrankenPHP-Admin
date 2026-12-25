<?php

declare(strict_types=1);

namespace App\Security;

use DateTimeImmutable;
use DateTimeZone;
use Doctrine\DBAL\Connection;
use InvalidArgumentException;

final readonly class SecurityAuditLogger
{
    /** @var list<string> */
    private const ALLOWED_DETAILS = [
        'provider',
        'result',
        'reason',
        'factor',
        'target_account_id',
        'client_id',
        'scope',
        'operation_id',
    ];

    public function __construct(private Connection $connection)
    {
    }

    /** @param array<string, scalar|null> $details */
    public function record(?string $actorAccountId, string $eventType, array $details = []): void
    {
        if (preg_match('/^[a-z][a-z0-9_.-]{2,79}$/D', $eventType) !== 1) {
            throw new InvalidArgumentException('Type d’événement d’audit invalide.');
        }

        if ($actorAccountId !== null && preg_match('/^[a-f0-9]{32}$/D', $actorAccountId) !== 1) {
            throw new InvalidArgumentException('Identifiant d’acteur d’audit invalide.');
        }

        $safeDetails = [];
        foreach ($details as $key => $value) {
            if (!in_array($key, self::ALLOWED_DETAILS, true) || !is_scalar($value) && $value !== null) {
                continue;
            }

            $safeDetails[$key] = is_string($value) ? mb_substr($value, 0, 200) : $value;
        }

        $this->connection->insert('fpa_security_audit_events', [
            'id' => bin2hex(random_bytes(16)),
            'actor_account_id' => $actorAccountId,
            'event_type' => $eventType,
            'occurred_at' => (new DateTimeImmutable('now', new DateTimeZone('UTC')))->format(DATE_ATOM),
            'details_json' => json_encode($safeDetails, JSON_THROW_ON_ERROR),
        ]);
    }
}
