<?php

declare(strict_types=1);

namespace App\Service;

use App\Identity\IdentityAccountStatus;
use App\Identity\IdentityAccountType;
use App\Identity\Provider\ExternalIdentity;
use Doctrine\DBAL\Connection;
use InvalidArgumentException;
use RuntimeException;

final class IdentityAccountStore
{
    public function __construct(private readonly Connection $connection)
    {
    }

    public function createAccount(
        IdentityAccountType $type,
        IdentityAccountStatus $status,
        ?string $email = null,
        bool $emailVerified = false,
        ?string $displayName = null,
    ): string {
        if ($email !== null && (strlen($email) > 254 || filter_var($email, FILTER_VALIDATE_EMAIL) === false)) {
            throw new InvalidArgumentException('Adresse e-mail de compte invalide.');
        }

        if ($emailVerified && $email === null) {
            throw new InvalidArgumentException('Un compte ne peut pas avoir une adresse vérifiée absente.');
        }

        if ($displayName !== null && ($displayName === '' || strlen($displayName) > 200)) {
            throw new InvalidArgumentException('Nom affiché de compte invalide.');
        }

        $id = bin2hex(random_bytes(16));
        $now = $this->now();

        $this->connection->insert('fpa_identity_accounts', [
            'id' => $id,
            'account_type' => $type->value,
            'status' => $status->value,
            'email' => $email,
            'email_verified' => $emailVerified,
            'display_name' => $displayName,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        return $id;
    }

    /**
     * Link an already provisioned account to an authenticated external subject.
     *
     * This method never creates an account and never searches by email.
     */
    public function linkProvider(string $accountId, ExternalIdentity $identity): void
    {
        if (preg_match('/^[a-f0-9]{32}$/D', $accountId) !== 1) {
            throw new InvalidArgumentException('Identifiant de compte interne invalide.');
        }

        $accountExists = $this->connection->fetchOne(
            'SELECT 1 FROM fpa_identity_accounts WHERE id = ?',
            [$accountId],
        );

        if ($accountExists === false) {
            throw new RuntimeException('Compte interne inconnu.');
        }

        $this->connection->insert('fpa_identity_provider_links', [
            'id' => bin2hex(random_bytes(16)),
            'account_id' => $accountId,
            'provider_identifier' => $identity->providerIdentifier,
            'provider_subject' => $identity->subject,
            'provider_email' => $identity->email,
            'provider_email_verified' => $identity->emailVerified,
            'linked_at' => $this->now(),
        ]);
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findByProvider(string $providerIdentifier, string $subject): ?array
    {
        if (preg_match('/^[a-z][a-z0-9._-]{1,63}$/D', $providerIdentifier) !== 1 || $subject === '') {
            throw new InvalidArgumentException('Identité externe recherchée invalide.');
        }

        $row = $this->connection->fetchAssociative(
            'SELECT a.id, a.account_type, a.status, a.email, a.email_verified, a.display_name, '
            . 'l.provider_identifier, l.provider_subject, l.provider_email, l.provider_email_verified '
            . 'FROM fpa_identity_provider_links l '
            . 'INNER JOIN fpa_identity_accounts a ON a.id = l.account_id '
            . 'WHERE l.provider_identifier = ? AND l.provider_subject = ?',
            [$providerIdentifier, $subject],
        );

        return $row === false ? null : $row;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function getAccount(string $accountId): ?array
    {
        if (preg_match('/^[a-f0-9]{32}$/D', $accountId) !== 1) {
            throw new InvalidArgumentException('Identifiant de compte interne invalide.');
        }

        $row = $this->connection->fetchAssociative(
            'SELECT id, account_type, status, email, email_verified, display_name, password_hash, created_at, updated_at '
            . 'FROM fpa_identity_accounts WHERE id = ?',
            [$accountId],
        );

        return $row === false ? null : $row;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findAccountByEmail(string $email): ?array
    {
        if (filter_var($email, FILTER_VALIDATE_EMAIL) === false || strlen($email) > 254) {
            throw new InvalidArgumentException('Adresse e-mail de compte invalide.');
        }

        $row = $this->connection->fetchAssociative(
            'SELECT id, account_type, status, email, email_verified, display_name, password_hash, created_at, updated_at '
            . 'FROM fpa_identity_accounts WHERE email = ?',
            [$email],
        );

        return $row === false ? null : $row;
    }

    public function setPasswordHash(string $accountId, string $passwordHash): void
    {
        if (preg_match('/^[a-f0-9]{32}$/D', $accountId) !== 1) {
            throw new InvalidArgumentException('Identifiant de compte interne invalide.');
        }
        if ($passwordHash === '' || strlen($passwordHash) > 255) {
            throw new InvalidArgumentException('Hash de mot de passe invalide.');
        }

        $updated = $this->connection->update(
            'fpa_identity_accounts',
            ['password_hash' => $passwordHash, 'updated_at' => $this->now()],
            ['id' => $accountId],
        );

        if ($updated === 0) {
            throw new RuntimeException('Compte interne inconnu.');
        }
    }

    public function hasAdministrator(): bool
    {
        return $this->connection->fetchOne(
            'SELECT 1 FROM fpa_identity_accounts WHERE account_type = ? AND status = ? LIMIT 1',
            ['ADMINISTRATOR', 'ACTIVE'],
        ) !== false;
    }

    private function now(): string
    {
        return (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))->format(DATE_ATOM);
    }
}
