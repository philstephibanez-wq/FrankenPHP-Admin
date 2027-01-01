<?php

declare(strict_types=1);

namespace App\Controller;

use App\Security\SecurityAuditLogger;
use App\Service\EmailVerificationService;
use App\Service\IdentityAccountStore;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\Session\SessionInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;

/**
 * Vérification du compte par lien envoyé par e-mail (inscription).
 * Le lien porte la locale choisie par l'utilisateur : la page de résultat
 * est affichée dans cette langue.
 */
final class EmailVerificationController extends AbstractController
{
    private const SESSION_KEY = 'pending_signup';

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
    public function sent(Request $request, CsrfTokenManagerInterface $csrf): Response
    {
        $pending = $this->pendingSignup($request->getSession());
        if ($pending === null) {
            return new RedirectResponse($this->generateUrl('admin_login'));
        }

        return $this->render('security/verify_sent.html.twig', [
            'email' => $pending['email'],
            'resend_csrf' => $csrf->getToken('verify_email_resend')->getValue(),
            'resend_error' => (string) $request->query->get('error', ''),
        ], new Response('', Response::HTTP_OK, ['Cache-Control' => 'no-store, private']));
    }

    #[Route('/verify-email/resend', name: 'admin_verify_email_resend', methods: ['POST'])]
    public function resend(
        Request $request,
        EmailVerificationService $verifications,
        SecurityAuditLogger $audit,
        CsrfTokenManagerInterface $csrf,
    ): Response {
        $pending = $this->pendingSignup($request->getSession());
        if ($pending === null) {
            return new RedirectResponse($this->generateUrl('admin_login'));
        }
        if (!$csrf->isTokenValid(new CsrfToken('verify_email_resend', (string) $request->request->get('_csrf_token', '')))) {
            throw $this->createAccessDeniedException('Jeton CSRF invalide.');
        }

        try {
            $verifications->requestVerification($pending['account_id'], $pending['email'], $pending['locale']);
            $audit->record($pending['account_id'], 'admin.email.verification_link.resent', ['result' => 'success']);

            return new RedirectResponse($this->generateUrl('admin_verify_email_sent'));
        } catch (\RuntimeException $e) {
            $audit->record($pending['account_id'], 'admin.email.verification_link.resent', ['result' => 'rate_limited']);

            return new RedirectResponse($this->generateUrl('admin_verify_email_sent').'?error='.urlencode($e->getMessage()));
        }
    }

    #[Route('/verify-email/confirm', name: 'admin_email_verify', methods: ['GET'])]
    public function confirm(
        Request $request,
        EmailVerificationService $verifications,
        IdentityAccountStore $accounts,
        SecurityAuditLogger $audit,
    ): Response {
        $token = (string) $request->query->get('token', '');
        $locale = $verifications->normalizeLocale((string) $request->query->get('locale', $this->defaultLocale));
        $request->setLocale($locale);

        $subjectId = $verifications->verifyAndGetSubject($token);
        $ok = false;
        if ($subjectId !== null) {
            $account = $accounts->getAccount($subjectId);
            if ($account !== null && (int) ($account['email_verified'] ?? 0) !== 1) {
                $accounts->setEmailVerified($subjectId);
            }
            $ok = true;
            $audit->record($subjectId, 'admin.identity.email_verified', ['result' => 'success', 'via' => 'link']);
            $request->getSession()->remove(self::SESSION_KEY);
        } else {
            $audit->record(null, 'admin.identity.email_verify_failed', ['result' => 'invalid_or_expired_token']);
        }

        return $this->render('security/verification_result.html.twig', [
            'ok' => $ok,
            'locale' => $locale,
        ], new Response('', $ok ? Response::HTTP_OK : Response::HTTP_BAD_REQUEST, ['Cache-Control' => 'no-store, private']));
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
