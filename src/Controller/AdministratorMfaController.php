<?php

declare(strict_types=1);

namespace App\Controller;

use App\Security\AdministratorMfaService;
use App\Security\AdministratorUser;
use App\Security\SecurityAuditLogger;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Authentication\Token\PostAuthenticationToken;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Twig\Environment;

final readonly class AdministratorMfaController
{
    private const CHALLENGE_CSRF_ID = 'admin_mfa_challenge';
    private const ENROLLMENT_CSRF_ID = 'admin_mfa_enrollment';

    public function __construct(
        private AdministratorMfaService $mfa,
        private SecurityAuditLogger $audit,
        private TokenStorageInterface $tokenStorage,
        private CsrfTokenManagerInterface $csrf,
        private UrlGeneratorInterface $urlGenerator,
        private Environment $twig,
    ) {
    }

    #[Route('/admin/mfa/challenge', name: 'admin_mfa_challenge', methods: ['GET'])]
    public function challenge(): Response
    {
        $user = $this->administrator();
        if ($user->isMfaAuthenticated()) {
            return new RedirectResponse($this->urlGenerator->generate('admin_dashboard'));
        }
        if (!$this->mfa->hasEnabledFactor($user->getUserIdentifier())) {
            return new RedirectResponse($this->urlGenerator->generate('admin_mfa_enroll'));
        }

        return new Response($this->twig->render('security/admin_mfa_challenge.html.twig', [
            'csrf_token' => $this->csrf->getToken(self::CHALLENGE_CSRF_ID)->getValue(),
            'error' => null,
        ]), Response::HTTP_OK, ['Cache-Control' => 'no-store']);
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

        $code = strtoupper(trim((string) $request->request->get('code', '')));
        $factor = preg_match('/^[0-9]{6}$/D', $code) === 1 ? 'totp' : 'recovery_code';
        $valid = $factor === 'totp'
            ? $this->mfa->verifyCode($user->getUserIdentifier(), $code)
            : $this->mfa->consumeRecoveryCode($user->getUserIdentifier(), $code);

        if (!$valid) {
            return new Response($this->twig->render('security/admin_mfa_challenge.html.twig', [
                'csrf_token' => $this->csrf->getToken(self::CHALLENGE_CSRF_ID)->getValue(),
                'error' => 'Code invalide, déjà utilisé ou temporairement bloqué.',
            ]), Response::HTTP_UNAUTHORIZED, ['Cache-Control' => 'no-store']);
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
        $this->audit->record($user->getUserIdentifier(), 'admin.authentication.mfa.completed', ['factor' => $factor]);

        return new RedirectResponse($this->urlGenerator->generate('admin_dashboard'));
    }

    #[Route('/admin/mfa/enroll', name: 'admin_mfa_enroll', methods: ['GET'])]
    public function enroll(): Response
    {
        $user = $this->administrator();
        if ($this->mfa->hasEnabledFactor($user->getUserIdentifier())) {
            return new RedirectResponse($this->urlGenerator->generate('admin_mfa_challenge'));
        }

        $enrollment = $this->mfa->beginEnrollment($user->getUserIdentifier());

        return new Response($this->twig->render('security/admin_mfa_enroll.html.twig', [
            'secret' => $enrollment['secret'],
            'otpauth_uri' => $enrollment['otpauth_uri'],
            'csrf_token' => $this->csrf->getToken(self::ENROLLMENT_CSRF_ID)->getValue(),
        ]), Response::HTTP_OK, ['Cache-Control' => 'no-store']);
    }

    #[Route('/admin/mfa/enroll/confirm', name: 'admin_mfa_enroll_confirm', methods: ['POST'])]
    public function confirmEnrollment(Request $request): Response
    {
        $user = $this->administrator();
        if (!$this->csrf->isTokenValid(new CsrfToken(
            self::ENROLLMENT_CSRF_ID,
            (string) $request->request->get('_token', ''),
        ))) {
            throw new AccessDeniedException('Jeton CSRF enrôlement MFA invalide.');
        }

        $code = trim((string) $request->request->get('code', ''));
        if (!$this->mfa->confirmEnrollment($user->getUserIdentifier(), $code)) {
            return new RedirectResponse($this->urlGenerator->generate('admin_mfa_enroll'));
        }

        $recoveryCodes = $this->mfa->regenerateRecoveryCodes($user->getUserIdentifier());

        return new Response($this->twig->render('security/admin_mfa_recovery_codes.html.twig', [
            'recovery_codes' => $recoveryCodes,
        ]), Response::HTTP_OK, ['Cache-Control' => 'no-store']);
    }

    #[Route('/admin/mfa/recovery/regenerate', name: 'admin_mfa_recovery_regenerate', methods: ['POST'])]
    public function regenerateRecoveryCodes(Request $request): Response
    {
        $user = $this->administrator();
        if (!$user->isMfaAuthenticated()) {
            throw new AccessDeniedException('Une session MFA administrateur est obligatoire.');
        }
        if (!$this->csrf->isTokenValid(new CsrfToken(
            'admin_mfa_recovery_regenerate',
            (string) $request->request->get('_token', ''),
        ))) {
            throw new AccessDeniedException('Jeton CSRF de régénération invalide.');
        }

        $code = trim((string) $request->request->get('code', ''));
        if (!$this->mfa->verifyCode($user->getUserIdentifier(), $code)) {
            throw new AccessDeniedException('Une nouvelle validation TOTP est obligatoire.');
        }

        $recoveryCodes = $this->mfa->regenerateRecoveryCodes($user->getUserIdentifier());

        return new Response($this->twig->render('security/admin_mfa_recovery_codes.html.twig', [
            'recovery_codes' => $recoveryCodes,
        ]), Response::HTTP_OK, ['Cache-Control' => 'no-store']);
    }

    private function administrator(): AdministratorUser
    {
        $user = $this->tokenStorage->getToken()?->getUser();
        if (!$user instanceof AdministratorUser) {
            throw new AccessDeniedException('Une identité administrateur Google est obligatoire.');
        }

        return $user;
    }
}
