<?php

declare(strict_types=1);

namespace App\Controller;

use App\Identity\IdentityAccountStatus;
use App\Identity\IdentityAccountType;
use App\Security\AdministratorUser;
use App\Security\SecurityAuditLogger;
use App\Service\IdentityAccountStore;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;

/**
 * Inscription du premier administrateur (disponible uniquement tant qu'aucun
 * compte administrateur actif n'existe en base — bootstrap initial).
 */
final readonly class RegisterController
{
    public function __construct(
        private IdentityAccountStore $accounts,
        private UserPasswordHasherInterface $passwordHasher,
        private SecurityAuditLogger $audit,
        private CsrfTokenManagerInterface $csrfTokenManager,
        private UrlGeneratorInterface $urlGenerator,
    ) {
    }

    #[Route('/register', name: 'admin_signup', methods: ['POST'])]
    public function register(Request $request): Response
    {
        if ($this->accounts->hasAdministrator()) {
            return new RedirectResponse($this->urlGenerator->generate('admin_login'));
        }

        $token = (string) $request->request->get('_csrf_token', '');
        if (!$this->csrfTokenManager->isTokenValid(new CsrfToken('admin_signup', $token))) {
            throw new InvalidArgumentException('Jeton CSRF invalide.');
        }

        $email = trim((string) $request->request->get('_email', ''));
        $password = (string) $request->request->get('_password', '');
        $confirm = (string) $request->request->get('_password_confirm', '');

        if (filter_var($email, FILTER_VALIDATE_EMAIL) === false || strlen($email) > 254) {
            throw new InvalidArgumentException('Adresse e-mail invalide.');
        }
        if (strlen($password) < 12) {
            throw new InvalidArgumentException('Le mot de passe doit contenir au moins 10 caractères.');
        }
        if ($password !== $confirm) {
            throw new InvalidArgumentException('Les mots de passe ne correspondent pas.');
        }
        if ($this->accounts->findAccountByEmail($email) !== null) {
            throw new InvalidArgumentException('Un compte existe déjà pour cette adresse.');
        }

        $accountId = $this->accounts->createAccount(
            IdentityAccountType::ADMINISTRATOR,
            IdentityAccountStatus::ACTIVE,
            $email,
            true,
            null,
        );
        $this->accounts->setPasswordHash(
            $accountId,
            $this->passwordHasher->hashPassword(new AdministratorUser($accountId, $email, null, ''), $password),
        );
        $this->audit->record(null, 'admin.identity.self_registered', [
            'target_account_id' => $accountId,
            'result' => 'success',
        ]);

        return new RedirectResponse($this->urlGenerator->generate('admin_login').'?registered=1');
    }
}
