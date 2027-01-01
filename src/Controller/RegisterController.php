<?php

declare(strict_types=1);

namespace App\Controller;

use App\Identity\IdentityAccountStatus;
use App\Identity\IdentityAccountType;
use App\Security\AdministratorUser;
use App\Security\SecurityAuditLogger;
use App\Service\EmailVerificationService;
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
 * compte administrateur actif et vérifié n'existe en base — bootstrap initial).
 * Le compte est créé non vérifié : un e-mail contenant un lien de confirmation
 * (valable 30 minutes) est envoyé dans la locale choisie par l'utilisateur.
 */
final readonly class RegisterController
{
    public function __construct(
        private IdentityAccountStore $accounts,
        private UserPasswordHasherInterface $passwordHasher,
        private SecurityAuditLogger $audit,
        private CsrfTokenManagerInterface $csrfTokenManager,
        private UrlGeneratorInterface $urlGenerator,
        private EmailVerificationService $verifications,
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
        $locale = $this->verifications->normalizeLocale((string) $request->request->get('_locale', 'fr_FR'));

        try {
            if (filter_var($email, FILTER_VALIDATE_EMAIL) === false || strlen($email) > 254) {
                throw new InvalidArgumentException('Adresse e-mail invalide.');
            }
            if (strlen($password) < 8) {
                throw new InvalidArgumentException('Le mot de passe doit contenir au moins 8 caractères.');
            }
            $existing = $this->accounts->findAccountByEmail($email);
            if ($existing !== null) {
                if ((int) ($existing['email_verified'] ?? 0) === 1) {
                    throw new InvalidArgumentException('Un compte existe déjà pour cette adresse.');
                }
                // Compte créé mais jamais vérifié (e-mail non reçu) : on propose de renvoyer le lien
                EmailVerificationController::setPendingSignup($request->getSession(), (string) $existing['id'], $email, $locale);
                $this->audit->record((string) $existing['id'], 'admin.identity.self_registered', [
                    'result' => 'pending_email_verification_resend_offered',
                    'locale' => $locale,
                ]);

                return new RedirectResponse($this->urlGenerator->generate('admin_verify_email_sent'));
            }

            $accountId = $this->accounts->createAccount(
                IdentityAccountType::ADMINISTRATOR,
                IdentityAccountStatus::ACTIVE,
                $email,
                false,
                null,
            );
            $this->accounts->setPasswordHash(
                $accountId,
                $this->passwordHasher->hashPassword(new AdministratorUser($accountId, $email, null, ''), $password),
            );

            EmailVerificationController::setPendingSignup($request->getSession(), $accountId, $email, $locale);
            $this->verifications->requestVerification($accountId, $email, $locale);
            $this->audit->record(null, 'admin.identity.self_registered', [
                'target_account_id' => $accountId,
                'result' => 'pending_email_verification',
                'locale' => $locale,
            ]);

            return new RedirectResponse($this->urlGenerator->generate('admin_verify_email_sent'));
        } catch (InvalidArgumentException $e) {
            return new RedirectResponse($this->urlGenerator->generate('admin_login').'?signup_error='.urlencode($e->getMessage()).'#signup');
        } catch (\RuntimeException $e) {
            // Envoi du lien impossible (SMTP indisponible, rate-limit...)
            return new RedirectResponse($this->urlGenerator->generate('admin_login').'?signup_error='.urlencode('Impossible d\'envoyer l\'e-mail de confirmation : '.$e->getMessage()).'#signup');
        }
    }
}
