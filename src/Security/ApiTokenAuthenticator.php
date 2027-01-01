<?php

declare(strict_types=1);

namespace App\Security;

use App\Service\ApiTokenStore;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Component\Security\Http\Authenticator\AbstractAuthenticator;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\UserBadge;
use Symfony\Component\Security\Http\Authenticator\Passport\Passport;
use Symfony\Component\Security\Http\Authenticator\Passport\SelfValidatingPassport;

/**
 * Authentifie les appels /api/* via l'en-tête "Authorization: Bearer <token>".
 * Le token est recherché par hash dans fpa_api_tokens (jamais stocké en clair).
 */
final class ApiTokenAuthenticator extends AbstractAuthenticator
{
    public function __construct(private readonly ApiTokenStore $tokens)
    {
    }

    public function supports(Request $request): ?bool
    {
        // toutes les requêtes /api/* passent par cet authenticator,
        // même sans en-tête Authorization (qui recevra alors un 401 JSON, pas une redirection)
        return str_starts_with($request->getPathInfo(), '/api/');
    }

    public function authenticate(Request $request): Passport
    {
        $header = (string) $request->headers->get('Authorization', '');
        if (!preg_match('/^Bearer\s+([a-f0-9]{64})$/i', trim($header), $m)) {
            throw new AuthenticationException('En-tête Authorization invalide.');
        }
        $plainToken = strtolower($m[1]);
        $record = $this->tokens->findValidToken($plainToken);
        if ($record === null) {
            throw new AuthenticationException('Jeton API invalide ou révoqué.');
        }
        $this->tokens->touchLastUsed($record['id']);

        $user = new AdministratorUser(
            (string) $record['account_id'],
            is_string($record['account_email'] ?? null) ? $record['account_email'] : '',
            null,
            '',
            null,
            null,
            ['ROLE_API'],
        );

        return new SelfValidatingPassport(new UserBadge((string) $record['account_id'], static fn () => $user));
    }

    public function onAuthenticationSuccess(Request $request, TokenInterface $token, string $firewallName): ?Response
    {
        return null;
    }

    public function onAuthenticationFailure(Request $request, AuthenticationException $exception): ?Response
    {
        return new JsonResponse([
            'error' => 'unauthorized',
            'message' => 'Jeton API invalide ou révoqué.',
        ], Response::HTTP_UNAUTHORIZED);
    }
}
