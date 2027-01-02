<?php

declare(strict_types=1);

namespace App\Security;

use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\UserInterface;

final readonly class AdministratorUser implements UserInterface, PasswordAuthenticatedUserInterface
{
    public function __construct(
        private string $accountId,
        private string $email,
        private ?string $displayName,
        private string $googleSubject,
        private ?int $mfaAuthenticatedAt = null,
        private ?string $passwordHash = null,
        private array $accountRoles = ['ROLE_ADMIN'],
    ) {
    }

    public function getUserIdentifier(): string
    {
        return $this->accountId;
    }

    /** @return list<string> */
    public function getRoles(): array
    {
        if (!$this->isMfaAuthenticated()) {
            // Un jeton API (ROLE_API) n'est pas soumis à la MFA : on le laisse passer.
            $apiRoles = array_values(array_filter(
                $this->accountRoles,
                static fn (string $role): bool => $role === 'ROLE_API',
            ));

            return $apiRoles !== [] ? $apiRoles : ['ROLE_ADMIN_PRE_MFA'];
        }

        return $this->accountRoles !== [] ? $this->accountRoles : ['ROLE_ADMIN'];
    }

    public function isMfaAuthenticated(): bool
    {
        return $this->mfaAuthenticatedAt !== null
            && $this->mfaAuthenticatedAt <= time()
            && $this->mfaAuthenticatedAt >= time() - 28_800;
    }

    public function getMfaAuthenticatedAt(): ?int
    {
        return $this->mfaAuthenticatedAt;
    }

    public function getGoogleSubject(): string
    {
        return $this->googleSubject;
    }

    public function getEmail(): string
    {
        return $this->email;
    }

    public function getDisplayName(): ?string
    {
        return $this->displayName;
    }

    public function getPassword(): ?string
    {
        return $this->passwordHash;
    }

    public function eraseCredentials(): void
    {
    }
}
