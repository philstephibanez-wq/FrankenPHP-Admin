<?php

declare(strict_types=1);

namespace App\Controller;

use App\Security\AdministratorUser;
use App\Security\SecurityAuditLogger;
use App\Service\EmailCodeService;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Http\Authenticator\Token\PostAuthenticationToken;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Twig\Environment;

/**
 * Double authentification par code à 6 chiffres envoyé par e-mail à chaque
 * connexion (valable 10 minutes, usage unique, renvoi rate-limité à 60 s).
 */
final readonly class AdministratorMfaController
{
    private const CHALLENGE_CSRF_ID = 'admin_mfa_challenge';
    private const RESEND_CSRF_ID = 'mfa_resend_code';

    public function __construct(
        private EmailCodeService $emailCodes,
        private SecurityAuditLogger $audit,
        private TokenStorageInterface $tokenStorage,
        private CsrfTokenManagerInterface $csrf,
        private UrlGeneratorInterface $urlGenerator,
        private Environment $twig,
    ) {
    }

    #[Route('/admin/mfa/challenge', name: 'admin_mfa_challenge', methods: ['GET'])]
    public function challenge(Request $request): Response
    {
        $user = $this->administrator();
        if ($user->isMfaAuthenticated()) {
            return new RedirectResponse($this->urlGenerator->generate('admin_dashboard'));
        }

        try {
            $this->emailCodes->issue('mfa', $user->getUserIdentifier(), $user->getEmail(), 'double authentification', $request->getLocale());
        } catch (\RuntimeException) {
            // Rate-limit : le code précédent est encore valable 10 minutes.
        }

        return $this->renderChallenge($request, $user, null, Response::HTTP_OK);
    }

    #[Route('/admin/mfa/challenge', name: 'admin_mfa_challenge_submit', methods: ['POST'])]
    public function verifyChallenge(Request $request): Response
    {
        $user = $this->administrator();
        if (!$this->csrf->isTokenValid(new CsrfToken(
            self::CHALLENGE_CSRF_ID,
            (string) $request->request->get('_token', ''),
        ))) {
            throw new AccessDeniedException('Jeton CSRF MFA invalide.');
        }

        $code = trim((string) $request->request->get('code', ''));
        $valid = preg_match('/^[0-9]{6}$/D', $code) === 1
            && $this->emailCodes->verify('mfa', $user->getUserIdentifier(), $user->getEmail(), $code);

        if (!$valid) {
            return $this->renderChallenge($request, $user, 'Code invalide, expiré ou déjà utilisé.', Response::HTTP_UNAUTHORIZED);
        }

        $authenticatedUser = new AdministratorUser(
            $user->getUserIdentifier(),
            $user->getEmail(),
            $user->getDisplayName(),
            $user->getGoogleSubject(),
            time(),
        );
        $request->getSession()->migrate(true);
        $this->tokenStorage->setToken(new PostAuthenticationToken(
            $authenticatedUser,
            'main',
            $authenticatedUser->getRoles(),
        ));
        $this->audit->record($user->getUserIdentifier(), 'admin.authentication.mfa.completed', ['factor' => 'email_code']);

        return new RedirectResponse($this->urlGenerator->generate('admin_dashboard'));
    }

    #[Route('/admin/mfa/resend-code', name: 'admin_mfa_resend_code', methods: ['POST'])]
    public function resendCode(Request $request): Response
    {
        $user = $this->administrator();
        if (!$this->csrf->isTokenValid(new CsrfToken(self::RESEND_CSRF_ID, (string) $request->request->get('_csrf_token', '')))) {
            throw new AccessDeniedException('Jeton CSRF invalide.');
        }

        try {
            $this->emailCodes->issue('mfa', $user->getUserIdentifier(), $user->getEmail(), 'double authentification', $request->getLocale());
            $this->audit->record($user->getUserIdentifier(), 'admin.mfa.code.resent', ['result' => 'success']);

            return new RedirectResponse($this->urlGenerator->generate('admin_mfa_challenge').'?sent=1');
        } catch (\RuntimeException $e) {
            $this->audit->record($user->getUserIdentifier(), 'admin.mfa.code.resent', ['result' => 'rate_limited']);

            return new RedirectResponse($this->urlGenerator->generate('admin_mfa_challenge').'?error='.urlencode($e->getMessage()));
        }
    }

    private function renderChallenge(Request $request, AdministratorUser $user, ?string $error, int $status): Response
    {
        return new Response($this->twig->render('security/admin_mfa_challenge.html.twig', [
            'csrf_token' => $this->csrf->getToken(self::CHALLENGE_CSRF_ID)->getValue(),
            'resend_csrf' => $this->csrf->getToken(self::RESEND_CSRF_ID)->getValue(),
            'error' => $error,
            'email' => self::maskEmail($user->getEmail()),
            'sent' => $request->query->getBoolean('sent'),
            'resend_error' => (string) $request->query->get('error', ''),
        ]), $status, ['Cache-Control' => 'no-store, private']);
    }

    private static function maskEmail(string $email): string
    {
        $at = strpos($email, '@');
        if ($at === false || $at < 2) {
            return '***'.substr($email, -4);
        }

        return substr($email, 0, 1).'***'.substr($email, $at);
    }

    private function administrator(): AdministratorUser
    {
        $user = $this->tokenStorage->getToken()?->getUser();
        if (!$user instanceof AdministratorUser) {
            throw new AccessDeniedException('Une identité administrateur est obligatoire.');
        }

        return $user;
    }
}
