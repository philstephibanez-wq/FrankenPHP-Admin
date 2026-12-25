<?php

declare(strict_types=1);

namespace App\Security;

use Symfony\Component\Security\Core\User\UserInterface;

final readonly class AdministratorUser implements UserInterface
{
    public function __construct(
        private string $accountId,
        private string $email,
        private ?string $displayName,
        private string $googleSubject,
    ) {
    }

    public function getUserIdentifier(): string
    {
        return $this->accountId;
    }

    /** @return list<string> */
    public function getRoles(): array
    {
        // Google authentication alone never grants administrative access.
        // The MFA authenticator must explicitly elevate the security token.
        return ['ROLE_ADMIN_PRE_MFA'];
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

    public function eraseCredentials(): void
    {
    }
}
