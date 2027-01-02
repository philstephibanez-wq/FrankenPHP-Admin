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
    private const ACCOUNT_COLUMNS = 'id, account_type, status, email, email_verified, username, display_name, roles, password_hash, created_at, updated_at';

    public function __construct(private readonly Connection $connection)
    {
    }

    /**
     * @param list<string> $roles
     */
    public function createAccount(
        IdentityAccountType $type,
        IdentityAccountStatus $status,
        ?string $email = null,
        bool $emailVerified = false,
        ?string $displayName = null,
        array $roles = [],
        ?string $username = null,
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

        if ($username !== null) {
            $username = trim($username);
            if (preg_match('/^[a-zA-Z0-9][a-zA-Z0-9._-]{2,31}$/D', $username) !== 1) {
                throw new InvalidArgumentException('Nom d\'utilisateur invalide (3 à 32 caractères : lettres, chiffres, « . », « _ », « - »).');
            }
            if ($this->findAccountByUsername($username) !== null) {
                throw new InvalidArgumentException('Ce nom d\'utilisateur est déjà utilisé.');
            }
        }

        $roles = $roles !== [] ? $roles : ($type === IdentityAccountType::ADMINISTRATOR ? ['ROLE_ADMIN'] : ['ROLE_USER']);

        $id = bin2hex(random_bytes(16));
        $now = $this->now();

        $this->connection->insert('fpa_identity_accounts', [
            'id' => $id,
            'account_type' => $type->value,
            'status' => $status->value,
            'email' => $email,
            'email_verified' => $emailVerified,
            'username' => $username,
            'display_name' => $displayName,
            'roles' => json_encode($roles),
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
            'SELECT a.id, a.account_type, a.status, a.email, a.email_verified, a.display_name, a.roles, '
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
        $this->assertAccountId($accountId);

        $row = $this->connection->fetchAssociative(
            'SELECT '.self::ACCOUNT_COLUMNS.' FROM fpa_identity_accounts WHERE id = ?',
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
            'SELECT '.self::ACCOUNT_COLUMNS.' FROM fpa_identity_accounts WHERE email = ?',
            [$email],
        );

        return $row === false ? null : $row;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findAccountByUsername(string $username): ?array
    {
        if (preg_match('/^[a-zA-Z0-9][a-zA-Z0-9._-]{2,31}$/D', $username) !== 1) {
            throw new InvalidArgumentException('Nom d\'utilisateur invalide.');
        }

        $row = $this->connection->fetchAssociative(
            'SELECT '.self::ACCOUNT_COLUMNS.' FROM fpa_identity_accounts WHERE username = ?',
            [$username],
        );

        return $row === false ? null : $row;
    }

    /**
     * Recherche de connexion : l'identifiant peut être l'e-mail OU le nom d'utilisateur.
     *
     * @return array<string, mixed>|null
     */
    public function findAccountByEmailOrUsername(string $identifier): ?array
    {
        if (strlen($identifier) < 3 || strlen($identifier) > 254) {
            throw new InvalidArgumentException('Identifiant de connexion invalide.');
        }

        $row = $this->connection->fetchAssociative(
            'SELECT '.self::ACCOUNT_COLUMNS.' FROM fpa_identity_accounts WHERE email = ? OR username = ?',
            [$identifier, $identifier],
        );

        return $row === false ? null : $row;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function listAccounts(): array
    {
        return $this->connection->fetchAllAssociative(
            'SELECT id, account_type, status, email, email_verified, username, display_name, roles, created_at, updated_at '
            . 'FROM fpa_identity_accounts ORDER BY created_at ASC, id ASC',
        );
    }

    /**
     * @param list<string>|null $roles
     */
    public function updateAccount(string $accountId, ?string $displayName, ?IdentityAccountStatus $status, ?array $roles): void
    {
        $this->assertAccountId($accountId);

        $data = ['updated_at' => $this->now()];
        if ($displayName !== null) {
            if ($displayName !== '' && strlen($displayName) > 200) {
                throw new InvalidArgumentException('Nom affiché de compte invalide.');
            }
            $data['display_name'] = $displayName === '' ? null : $displayName;
        }
        if ($status !== null) {
            $data['status'] = $status->value;
        }
        if ($roles !== null) {
            $data['roles'] = json_encode(array_values($roles));
        }

        if ($this->connection->update('fpa_identity_accounts', $data, ['id' => $accountId]) === 0) {
            throw new RuntimeException('Compte interne inconnu.');
        }
    }

    public function deleteAccount(string $accountId): void
    {
        $this->assertAccountId($accountId);

        $this->connection->delete('fpa_identity_provider_links', ['account_id' => $accountId]);
        $this->connection->delete('fpa_admin_mfa_factors', ['account_id' => $accountId]);
        $this->connection->delete('fpa_admin_mfa_recovery_codes', ['account_id' => $accountId]);
        if ($this->connection->delete('fpa_identity_accounts', ['id' => $accountId]) === 0) {
            throw new RuntimeException('Compte interne inconnu.');
        }
    }

    public function countActiveAdministrators(): int
    {
        return (int) $this->connection->fetchOne(
            'SELECT COUNT(*) FROM fpa_identity_accounts WHERE account_type = ? AND status = ? AND email_verified = 1',
            ['ADMINISTRATOR', 'ACTIVE'],
        );
    }

    public function setPasswordHash(string $accountId, string $passwordHash): void
    {
        $this->assertAccountId($accountId);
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

    public function setEmailVerified(string $accountId): void
    {
        $this->assertAccountId($accountId);
        if ($this->connection->update('fpa_identity_accounts', ['email_verified' => true, 'updated_at' => $this->now()], ['id' => $accountId]) === 0) {
            throw new RuntimeException('Compte interne inconnu.');
        }
    }

    public function hasAdministrator(): bool
    {
        return $this->connection->fetchOne(
            'SELECT 1 FROM fpa_identity_accounts WHERE account_type = ? AND status = ? AND email_verified = 1 LIMIT 1',
            ['ADMINISTRATOR', 'ACTIVE'],
        ) !== false;
    }

    /**
     * Un compte admin existe mais son e-mail n'est pas encore validé.
     */
    public function hasPendingAdministrator(): bool
    {
        return $this->connection->fetchOne(
            'SELECT 1 FROM fpa_identity_accounts WHERE account_type = ? AND status = ? AND (email_verified IS NULL OR NOT email_verified) LIMIT 1',
            ['ADMINISTRATOR', 'ACTIVE'],
        ) !== false;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findPendingAdministrator(): ?array
    {
        $row = $this->connection->fetchAssociative(
            'SELECT '.self::ACCOUNT_COLUMNS.' FROM fpa_identity_accounts '
            . 'WHERE account_type = ? AND status = ? AND (email_verified IS NULL OR NOT email_verified) ORDER BY created_at ASC LIMIT 1',
            ['ADMINISTRATOR', 'ACTIVE'],
        );

        return $row === false ? null : $row;
    }

    /**
     * @return list<string>
     */
    public static function decodeRoles(?string $json): array
    {
        if ($json === null || $json === '') {
            return [];
        }
        $decoded = json_decode($json, true);
        if (!is_array($decoded)) {
            return [];
        }
        $roles = [];
        foreach ($decoded as $role) {
            if (is_string($role) && preg_match('/^ROLE_[A-Z0-9_]+$/D', $role) === 1) {
                $roles[] = $role;
            }
        }

        return array_values(array_unique($roles));
    }

    private function assertAccountId(string $accountId): void
    {
        if (preg_match('/^[a-f0-9]{32}$/D', $accountId) !== 1) {
            throw new InvalidArgumentException('Identifiant de compte interne invalide.');
        }
    }

    private function now(): string
    {
        return (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))->format(DATE_ATOM);
    }
}
