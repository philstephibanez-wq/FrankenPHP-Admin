<?php

declare(strict_types=1);

namespace App\Security;

use App\Service\IdentityAccountStore;
use Symfony\Component\Security\Core\Exception\UnsupportedUserException;
use Symfony\Component\Security\Core\Exception\UserNotFoundException;
use Symfony\Component\Security\Core\User\AttributesBasedUserProviderInterface;
use Symfony\Component\Security\Core\User\UserInterface;

final readonly class AdministratorUserProvider implements AttributesBasedUserProviderInterface
{
    public function __construct(
        private IdentityAccountStore $accounts,
        private AdministratorMfaService $mfa,
    )
    {
    }

    public function loadUserByIdentifier(string $identifier, array $attributes = []): UserInterface
    {
        $identity = $this->accounts->findByProvider('google', $identifier);

        if ($identity === null
            || ($identity['account_type'] ?? null) !== 'ADMINISTRATOR'
            || ($identity['status'] ?? null) !== 'ACTIVE'
            || !(bool) ($identity['email_verified'] ?? false)
            || !(bool) ($identity['provider_email_verified'] ?? false)
            || !is_string($attributes['email'] ?? null)
            || filter_var($attributes['email'], FILTER_VALIDATE_EMAIL) === false
            || ($attributes['email_verified'] ?? false) !== true
        ) {
            $exception = new UserNotFoundException('Administrateur non autorisé.');
            $exception->setUserIdentifier($identifier);
            throw $exception;
        }

        return new AdministratorUser(
            (string) $identity['id'],
            (string) $identity['email'],
            is_string($identity['display_name'] ?? null) ? $identity['display_name'] : null,
            $identifier,
        );
    }

    public function refreshUser(UserInterface $user): UserInterface
    {
        if (!$user instanceof AdministratorUser) {
            throw new UnsupportedUserException(sprintf('Classe utilisateur non supportée : %s.', $user::class));
        }

        $identity = $this->accounts->findByProvider('google', $user->getGoogleSubject());
        $account = $this->accounts->getAccount($user->getUserIdentifier());
        if ($identity === null
            || ($identity['id'] ?? null) !== $user->getUserIdentifier()
            || !(bool) ($identity['provider_email_verified'] ?? false)
            || $account === null
            || ($account['account_type'] ?? null) !== 'ADMINISTRATOR'
            || ($account['status'] ?? null) !== 'ACTIVE'
            || !(bool) ($account['email_verified'] ?? false)
        ) {
            throw new UserNotFoundException('Compte administrateur absent ou désactivé.');
        }

        return new AdministratorUser(
            (string) $account['id'],
            (string) $account['email'],
            is_string($account['display_name'] ?? null) ? $account['display_name'] : null,
            $user->getGoogleSubject(),
            $user->isMfaAuthenticated() && $this->mfa->hasEnabledFactor($user->getUserIdentifier())
                ? $user->getMfaAuthenticatedAt()
                : null,
        );
    }

    public function supportsClass(string $class): bool
    {
        return $class === AdministratorUser::class;
    }
}
