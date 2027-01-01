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
        // Flux OIDC (Google) : le sub est passé comme identifiant, l'e-mail est dans les attributs.
        if (is_string($attributes['email'] ?? null) && ($attributes['email_verified'] ?? false) === true) {
            return $this->loadFromGoogleSubject($identifier, $attributes);
        }

        // Flux natif (form_login) : l'identifiant est l'e-mail du compte administrateur.
        return $this->loadFromEmail($identifier);
    }

    private function loadFromGoogleSubject(string $identifier, array $attributes): UserInterface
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

        $account = $this->accounts->getAccount((string) $identity['id']);

        return new AdministratorUser(
            (string) $identity['id'],
            (string) $identity['email'],
            is_string($identity['display_name'] ?? null) ? $identity['display_name'] : null,
            $identifier,
            null,
            is_string($account['password_hash'] ?? null) ? $account['password_hash'] : null,
            IdentityAccountStore::decodeRoles(is_string($account['roles'] ?? null) ? $account['roles'] : null) ?: ['ROLE_ADMIN'],
        );
    }

    private function loadFromEmail(string $email): UserInterface
    {
        if (filter_var($email, FILTER_VALIDATE_EMAIL) === false || strlen($email) > 254) {
            $exception = new UserNotFoundException('Identifiants invalides.');
            $exception->setUserIdentifier($email);
            throw $exception;
        }

        $account = $this->accounts->findAccountByEmail($email);

        if ($account === null
            || ($account['account_type'] ?? null) !== 'ADMINISTRATOR'
            || ($account['status'] ?? null) !== 'ACTIVE'
            || !(bool) ($account['email_verified'] ?? false)
            || !is_string($account['password_hash'] ?? null)
            || $account['password_hash'] === ''
        ) {
            $exception = new UserNotFoundException('Identifiants invalides.');
            $exception->setUserIdentifier($email);
            throw $exception;
        }

        return new AdministratorUser(
            (string) $account['id'],
            (string) $account['email'],
            is_string($account['display_name'] ?? null) ? $account['display_name'] : null,
            '',
            null,
            $account['password_hash'],
            IdentityAccountStore::decodeRoles(is_string($account['roles'] ?? null) ? $account['roles'] : null) ?: ['ROLE_ADMIN'],
        );
    }

    public function refreshUser(UserInterface $user): UserInterface
    {
        if (!$user instanceof AdministratorUser) {
            throw new UnsupportedUserException(sprintf('Classe utilisateur non supportée : %s.', $user::class));
        }

        // Compte connecté par mot de passe : pas de sujet Google.
        if ($user->getGoogleSubject() === '') {
            $account = $this->accounts->getAccount($user->getUserIdentifier());
            if ($account === null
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
                '',
                $user->isMfaAuthenticated()
                    ? $user->getMfaAuthenticatedAt()
                    : null,
                is_string($account['password_hash'] ?? null) ? $account['password_hash'] : null,
                IdentityAccountStore::decodeRoles(is_string($account['roles'] ?? null) ? $account['roles'] : null) ?: ['ROLE_ADMIN'],
            );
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
            $user->isMfaAuthenticated()
                ? $user->getMfaAuthenticatedAt()
                : null,
            is_string($account['password_hash'] ?? null) ? $account['password_hash'] : null,
        );
    }

    public function supportsClass(string $class): bool
    {
        return $class === AdministratorUser::class;
    }
}
