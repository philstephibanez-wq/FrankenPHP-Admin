<?php

declare(strict_types=1);

namespace App\Controller;

use App\Security\SecurityAuditLogger;
use App\Service\EmailCodeService;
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
 * Vérification du compte par code à 6 chiffres envoyé par e-mail (inscription).
 */
final class EmailCodeController extends AbstractController
{
    private const SESSION_KEY = 'pending_signup';

    public static function setPendingSignup(SessionInterface $session, string $accountId, string $email): void
    {
        $session->set(self::SESSION_KEY, ['account_id' => $accountId, 'email' => $email]);
    }

    #[Route('/verify-email', name: 'admin_verify_email', methods: ['GET'])]
    public function form(Request $request, CsrfTokenManagerInterface $csrf): Response
    {
        $pending = $this->pendingSignup($request->getSession());
        if ($pending === null) {
            return new RedirectResponse($this->generateUrl('admin_login'));
        }

        return $this->renderCodeForm($request, $pending, null, $csrf);
    }

    #[Route('/verify-email', name: 'admin_verify_email_submit', methods: ['POST'])]
    public function submit(
        Request $request,
        EmailCodeService $codes,
        IdentityAccountStore $accounts,
        SecurityAuditLogger $audit,
        CsrfTokenManagerInterface $csrf,
    ): Response {
        $pending = $this->pendingSignup($request->getSession());
        if ($pending === null) {
            return new RedirectResponse($this->generateUrl('admin_login'));
        }
        if (!$csrf->isTokenValid(new CsrfToken('verify_email', (string) $request->request->get('_token', '')))) {
            throw $this->createAccessDeniedException('Jeton CSRF invalide.');
        }

        $code = trim((string) $request->request->get('code', ''));
        if (preg_match('/^[0-9]{6}$/D', $code) !== 1
            || !$codes->verify('signup', $pending['account_id'], $pending['email'], $code)
        ) {
            return $this->renderCodeForm($request, $pending, 'Code invalide, expiré ou déjà utilisé.', $csrf, Response::HTTP_UNAUTHORIZED);
        }

        $accounts->setEmailVerified($pending['account_id']);
        $audit->record($pending['account_id'], 'admin.identity.email_verified', ['result' => 'success']);
        $request->getSession()->remove(self::SESSION_KEY);

        return new RedirectResponse($this->generateUrl('admin_login').'?verified=1');
    }

    #[Route('/verify-email/resend', name: 'admin_verify_email_resend', methods: ['POST'])]
    public function resend(
        Request $request,
        EmailCodeService $codes,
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
            $codes->issue('signup', $pending['account_id'], $pending['email'], 'confirmation de compte');
            $audit->record($pending['account_id'], 'admin.email.code.resent', ['purpose' => 'signup', 'result' => 'success']);

            return new RedirectResponse($this->generateUrl('admin_verify_email').'?sent=1');
        } catch (\RuntimeException $e) {
            $audit->record($pending['account_id'], 'admin.email.code.resent', ['purpose' => 'signup', 'result' => 'rate_limited']);

            return new RedirectResponse($this->generateUrl('admin_verify_email').'?error='.urlencode($e->getMessage()));
        }
    }

    /**
     * @return array{account_id: string, email: string}|null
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

        return ['account_id' => $pending['account_id'], 'email' => $pending['email']];
    }

    /**
     * @param array{account_id: string, email: string} $pending
     */
    private function renderCodeForm(Request $request, array $pending, ?string $error, CsrfTokenManagerInterface $csrf, int $status = Response::HTTP_OK): Response
    {
        return new Response($this->render('security/verify_code.html.twig', [
            'email' => $pending['email'],
            'csrf_token' => $csrf->getToken('verify_email')->getValue(),
            'resend_csrf' => $csrf->getToken('verify_email_resend')->getValue(),
            'error' => $error,
            'sent' => $request->query->getBoolean('sent'),
            'resend_error' => (string) $request->query->get('error', ''),
        ]), $status, ['Cache-Control' => 'no-store, private']);
    }
}
