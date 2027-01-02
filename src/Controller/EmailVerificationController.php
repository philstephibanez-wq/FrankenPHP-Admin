<?php

declare(strict_types=1);

namespace App\Controller;

use App\Security\AdministratorUser;
use App\Security\SecurityAuditLogger;
use App\Service\EmailVerificationService;
use App\Service\IdentityAccountStore;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\Session\SessionInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;

/**
 * Vérification du compte par code à 6 chiffres envoyé par e-mail (inscription).
 * La page de saisie est affichée dans la locale choisie par l'utilisateur.
 * En cas de succès, le compte est connecté directement et envoyé sur la
 * page « Vue d'ensemble ».
 */
final class EmailVerificationController extends AbstractController
{
    private const SESSION_KEY = 'pending_signup';
    private const CODE_CSRF_ID = 'verify_email_code';

    public function __construct(
        private readonly array $enabledLocales,
        private readonly string $defaultLocale = 'fr_FR',
    ) {
    }

    public static function setPendingSignup(SessionInterface $session, string $accountId, string $email, string $locale): void
    {
        $session->set(self::SESSION_KEY, ['account_id' => $accountId, 'email' => $email, 'locale' => $locale]);
    }

    #[Route('/verify-email/sent', name: 'admin_verify_email_sent', methods: ['GET'])]
    public function sent(Request $request, CsrfTokenManagerInterface $csrf, IdentityAccountStore $accounts): Response
    {
        $pending = $this->pendingSignupOrAccount($request, $accounts);
        if ($pending === null) {
            return new RedirectResponse($this->generateUrl('admin_login'));
        }

        return $this->render('security/verify_sent.html.twig', [
            'email' => $pending['email'],
            'resend_csrf' => $csrf->getToken('verify_email_resend')->getValue(),
            'code_csrf' => $csrf->getToken(self::CODE_CSRF_ID)->getValue(),
            'resend_error' => (string) $request->query->get('resend_error', ''),
            'code_error' => (string) $request->query->get('code_error', ''),
        ], new Response('', Response::HTTP_OK, ['Cache-Control' => 'no-store, private']));
    }

    #[Route('/verify-email/resend', name: 'admin_verify_email_resend', methods: ['POST'])]
    public function resend(
        Request $request,
        EmailVerificationService $verifications,
        IdentityAccountStore $accounts,
        SecurityAuditLogger $audit,
        CsrfTokenManagerInterface $csrf,
    ): Response {
        $pending = $this->pendingSignupOrAccount($request, $accounts);
        if ($pending === null) {
            return new RedirectResponse($this->generateUrl('admin_login'));
        }
        if (!$csrf->isTokenValid(new CsrfToken('verify_email_resend', (string) $request->request->get('_csrf_token', '')))) {
            throw $this->createAccessDeniedException('Jeton CSRF invalide.');
        }

        try {
            $verifications->requestVerification($pending['account_id'], $pending['email'], $pending['locale']);
            $audit->record($pending['account_id'], 'admin.email.verification_code.resent', ['result' => 'success']);

            return new RedirectResponse($this->generateUrl('admin_verify_email_sent'));
        } catch (\RuntimeException $e) {
            $audit->record($pending['account_id'], 'admin.email.verification_code.resent', ['result' => 'rate_limited']);

            return new RedirectResponse($this->generateUrl('admin_verify_email_sent').'?resend_error='.urlencode($e->getMessage()));
        }
    }

    #[Route('/verify-email/confirm', name: 'admin_email_verify', methods: ['POST'])]
    public function confirm(
        Request $request,
        EmailVerificationService $verifications,
        IdentityAccountStore $accounts,
        SecurityAuditLogger $audit,
        Security $security,
        CsrfTokenManagerInterface $csrf,
    ): Response {
        $pending = $this->pendingSignupOrAccount($request, $accounts);
        if ($pending === null) {
            return new RedirectResponse($this->generateUrl('admin_login'));
        }
        if (!$csrf->isTokenValid(new CsrfToken(self::CODE_CSRF_ID, (string) $request->request->get('_csrf_token', '')))) {
            throw $this->createAccessDeniedException('Jeton CSRF invalide.');
        }

        $locale = $verifications->normalizeLocale($pending['locale']);
        $request->setLocale($locale);

        if ($verifications->verifyCode($pending['account_id'], $pending['email'], (string) $request->request->get('_code', ''))) {
            $accounts->setEmailVerified($pending['account_id']);
            $audit->record($pending['account_id'], 'admin.identity.email_verified', ['result' => 'success', 'via' => 'code']);
            $request->getSession()->remove(self::SESSION_KEY);

            // Activation réussie : connexion directe puis page « Vue d'ensemble »
            // (la MFA reste exigée pour /admin).
            $account = $accounts->getAccount($pending['account_id']);
            if ($account !== null
                && ($account['account_type'] ?? null) === 'ADMINISTRATOR'
                && ($account['status'] ?? null) === 'ACTIVE'
                && is_string($account['email'] ?? null)
            ) {
                $user = new AdministratorUser(
                    (string) $account['id'],
                    (string) $account['email'],
                    is_string($account['display_name'] ?? null) ? $account['display_name'] : null,
                    '',
                    null,
                    is_string($account['password_hash'] ?? null) ? $account['password_hash'] : null,
                    IdentityAccountStore::decodeRoles(is_string($account['roles'] ?? null) ? $account['roles'] : null) ?: ['ROLE_ADMIN'],
                );
                $security->login($user, 'form_login', 'main');
                $audit->record($pending['account_id'], 'admin.identity.auto_login_after_email_verification', ['result' => 'success']);

                return new RedirectResponse($this->generateUrl('app_home'));
            }

            return new RedirectResponse($this->generateUrl('admin_login').'?registered=1');
        }

        $audit->record($pending['account_id'], 'admin.identity.email_verify_failed', ['result' => 'invalid_or_expired_code']);

        return $this->render('security/verify_sent.html.twig', [
            'email' => $pending['email'],
            'resend_csrf' => $csrf->getToken('verify_email_resend')->getValue(),
            'code_csrf' => $csrf->getToken(self::CODE_CSRF_ID)->getValue(),
            'resend_error' => '',
            'code_error' => 'verify.sent.error',
        ], new Response('', Response::HTTP_BAD_REQUEST, ['Cache-Control' => 'no-store, private']));
    }

    /**
     * Session d'inscription en cours, sinon compte admin en attente de validation
     * (permet de saisir/renvoyer le code même après avoir perdu la session).
     *
     * @return array{account_id: string, email: string, locale: string}|null
     */
    private function pendingSignupOrAccount(Request $request, IdentityAccountStore $accounts): ?array
    {
        $pending = $this->pendingSignup($request->getSession());
        if ($pending !== null) {
            return $pending;
        }

        $account = $accounts->findPendingAdministrator();
        if ($account === null || !is_string($account['email'] ?? null)) {
            return null;
        }

        return [
            'account_id' => (string) $account['id'],
            'email' => (string) $account['email'],
            'locale' => $this->defaultLocale,
        ];
    }

    /**
     * @return array{account_id: string, email: string, locale: string}|null
     */
    private function pendingSignup(SessionInterface $session): ?array
    {
        $pending = $session->get(self::SESSION_KEY);
        if (!is_array($pending)
            || !is_string($pending['account_id'] ?? null)
            || !is_string($pending['email'] ?? null)
        ) {
            return null;
        }

        return [
            'account_id' => $pending['account_id'],
            'email' => $pending['email'],
            'locale' => is_string($pending['locale'] ?? null) ? $pending['locale'] : $this->defaultLocale,
        ];
    }
}
