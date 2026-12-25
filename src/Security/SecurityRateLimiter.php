<?php

declare(strict_types=1);

namespace App\Security;

use DateTimeImmutable;
use DateTimeZone;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\DBAL\ParameterType;
use InvalidArgumentException;

final readonly class SecurityRateLimiter
{
    public function __construct(
        private Connection $connection,
        private string $applicationSecret,
    ) {
    }

    public function consume(
        string $scope,
        string $subject,
        int $maxAttempts,
        int $windowSeconds,
        int $blockSeconds,
    ): bool {
        if (preg_match('/^[a-z][a-z0-9_.-]{2,79}$/D', $scope) !== 1
            || $subject === ''
            || $maxAttempts < 1
            || $windowSeconds < 1
            || $blockSeconds < 1
            || $this->applicationSecret === ''
        ) {
            throw new InvalidArgumentException('Paramètres de limitation de débit invalides.');
        }

        $now = time();
        $bucketKey = hash_hmac('sha256', $scope . "\0" . $subject, $this->applicationSecret);
        try {
            $this->connection->insert('fpa_security_rate_limits', [
                'bucket_key' => $bucketKey,
                'scope' => $scope,
                'subject_hash' => hash_hmac('sha256', $subject, $this->applicationSecret),
                'window_started_at' => $now,
                'attempt_count' => 0,
                'blocked_until' => null,
                'updated_at' => $this->utcNow(),
            ]);
        } catch (UniqueConstraintViolationException) {
            // The bucket already exists; the conditional UPDATE below is atomic.
        }

        $this->connection->executeStatement(
            'UPDATE fpa_security_rate_limits SET '
            . 'attempt_count = CASE WHEN window_started_at + ? <= ? THEN 1 ELSE attempt_count + 1 END, '
            . 'window_started_at = CASE WHEN window_started_at + ? <= ? THEN ? ELSE window_started_at END, '
            . 'blocked_until = CASE '
            . 'WHEN (CASE WHEN window_started_at + ? <= ? THEN 1 ELSE attempt_count + 1 END) > ? THEN ? '
            . 'ELSE NULL END, updated_at = ? '
            . 'WHERE bucket_key = ? AND (blocked_until IS NULL OR blocked_until <= ?)',
            [
                $windowSeconds, $now,
                $windowSeconds, $now, $now,
                $windowSeconds, $now, $maxAttempts, $now + $blockSeconds,
                $this->utcNow(), $bucketKey, $now,
            ],
            [
                ParameterType::INTEGER,
                ParameterType::INTEGER,
                ParameterType::INTEGER,
                ParameterType::INTEGER,
                ParameterType::INTEGER,
                ParameterType::INTEGER,
                ParameterType::INTEGER,
                ParameterType::INTEGER,
                ParameterType::INTEGER,
                ParameterType::STRING,
                ParameterType::STRING,
                ParameterType::INTEGER,
            ],
        );

        $blockedUntil = $this->connection->fetchOne(
            'SELECT blocked_until FROM fpa_security_rate_limits WHERE bucket_key = ?',
            [$bucketKey],
        );

        return $blockedUntil === false || $blockedUntil === null || (int) $blockedUntil <= $now;
    }

    public function pruneExpired(int $retentionSeconds = 86400): int
    {
        $retentionSeconds = max(3600, $retentionSeconds);

        return $this->connection->executeStatement(
            'DELETE FROM fpa_security_rate_limits WHERE updated_at < ? AND (blocked_until IS NULL OR blocked_until <= ?)',
            [
                (new DateTimeImmutable('-' . $retentionSeconds . ' seconds', new DateTimeZone('UTC')))->format(DATE_ATOM),
                time(),
            ],
        );
    }

    private function utcNow(): string
    {
        return (new DateTimeImmutable('now', new DateTimeZone('UTC')))->format(DATE_ATOM);
    }
}
