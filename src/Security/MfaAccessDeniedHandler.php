<?php

declare(strict_types=1);

namespace App\Security;

use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Security\Http\Authorization\AccessDeniedHandlerInterface;

/**
 * Un utilisateur authentifié mais pas encore passé par la MFA (ROLE_ADMIN_PRE_MFA)
 * est redirigé vers le challenge MFA au lieu de recevoir une page 403.
 */
final class MfaAccessDeniedHandler implements AccessDeniedHandlerInterface
{
    public function __construct(
        private readonly UrlGeneratorInterface $urlGenerator,
    ) {
    }

    public function handle(Request $request, AccessDeniedException $accessDeniedException): Response
    {
        $token = $request->attributes->get('_security_token');
        $roles = $token?->getRoleNames() ?? [];

        if (in_array('ROLE_ADMIN_PRE_MFA', $roles, true) && !in_array('ROLE_ADMIN', $roles, true)) {
            return new RedirectResponse($this->urlGenerator->generate('admin_mfa_challenge'));
        }

        return new Response('Accès refusé.', Response::HTTP_FORBIDDEN);
    }
}
