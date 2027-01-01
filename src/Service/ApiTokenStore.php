<?php

declare(strict_types=1);

namespace App\Service;

use Doctrine\DBAL\Connection;
use InvalidArgumentException;
use RuntimeException;

/**
 * Jetons d'accès à l'API REST (stockés uniquement sous forme de hash SHA-256).
 */
final class ApiTokenStore
{
    public function __construct(private readonly Connection $connection)
    {
    }

    /**
     * @return array{plain: string, id: string}
     */
    public function createToken(string $name, string $accountId): array
    {
        if (trim($name) === '' || strlen($name) > 100) {
            throw new InvalidArgumentException('Nom de jeton invalide.');
        }
        $plain = bin2hex(random_bytes(32));
        $id = bin2hex(random_bytes(16));
        $now = (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))->format(DATE_ATOM);
        $this->connection->insert('fpa_api_tokens', [
            'id' => $id,
            'name' => trim($name),
            'token_hash' => hash('sha256', $plain),
            'account_id' => $accountId,
            'created_at' => $now,
            'revoked_at' => null,
            'last_used_at' => null,
        ]);

        return ['plain' => $plain, 'id' => $id];
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findValidToken(string $plainToken): ?array
    {
        $row = $this->connection->fetchAssociative(
            'SELECT t.id, t.name, t.account_id, t.last_used_at, a.email AS account_email '
            . 'FROM fpa_api_tokens t LEFT JOIN fpa_identity_accounts a ON a.id = t.account_id '
            . 'WHERE t.token_hash = ? AND t.revoked_at IS NULL',
            [hash('sha256', strtolower($plainToken))],
        );

        return $row === false ? null : $row;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function listTokens(): array
    {
        return $this->connection->fetchAllAssociative(
            'SELECT id, name, account_id, created_at, revoked_at, last_used_at '
            . 'FROM fpa_api_tokens ORDER BY created_at DESC, id DESC',
        );
    }

    public function revokeToken(string $id): void
    {
        if (preg_match('/^[a-f0-9]{32}$/D', $id) !== 1) {
            throw new InvalidArgumentException('Identifiant de jeton invalide.');
        }
        $now = (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))->format(DATE_ATOM);
        if ($this->connection->update('fpa_api_tokens', ['revoked_at' => $now], ['id' => $id]) === 0) {
            throw new RuntimeException('Jeton introuvable.');
        }
    }

    public function touchLastUsed(string $id): void
    {
        $now = (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))->format(DATE_ATOM);
        $this->connection->update('fpa_api_tokens', ['last_used_at' => $now], ['id' => $id]);
    }
}
