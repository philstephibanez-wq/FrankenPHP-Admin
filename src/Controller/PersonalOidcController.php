<?php

declare(strict_types=1);

namespace App\Controller;

use App\Service\PersonalOidcLoginService;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Twig\Environment;
use Throwable;

final class PersonalOidcController
{
    private const SESSION_KEY = 'fpa_personal_identity';
    private const LOGOUT_CSRF_ID = 'personal_oidc_logout';

    public function __construct(
        private readonly string $publicBaseUrl,
        private readonly Environment $twig,
        private readonly CsrfTokenManagerInterface $csrfTokenManager,
    ) {
    }

    #[Route(
        '/identity/personal/{provider}/start',
        name: 'personal_oidc_start',
        requirements: ['provider' => 'google'],
        methods: ['GET'],
    )]
    public function start(
        string $provider,
        PersonalOidcLoginService $login,
        UrlGeneratorInterface $urlGenerator,
    ): Response {
        try {
            $redirectUri = $this->callbackUri($this->publicBaseUrl, $provider, $urlGenerator);

            return $this->secureResponse(new RedirectResponse(
                $login->begin($provider, $redirectUri),
                Response::HTTP_FOUND,
            ));
        } catch (Throwable) {
            return $this->secureResponse(new Response(
                'La connexion personnelle est temporairement indisponible.',
                Response::HTTP_SERVICE_UNAVAILABLE,
            ));
        }
    }

    #[Route(
        '/identity/personal/{provider}/callback',
        name: 'personal_oidc_callback',
        requirements: ['provider' => 'google'],
        methods: ['GET'],
    )]
    public function callback(
        string $provider,
        Request $request,
        PersonalOidcLoginService $login,
    ): Response {
        $state = $request->query->get('state');
        $authorizationCode = $request->query->get('code');
        $providerError = $request->query->get('error');

        if (is_string($providerError) && $providerError !== '') {
            if (is_string($state) && $state !== '') {
                try {
                    $login->cancel($provider, $state);
                } catch (Throwable) {
                    // Do not disclose upstream error details or transaction state.
                }
            }

            return $this->failureResponse();
        }

        if (
            !is_string($state)
            || $state === ''
            || strlen($state) > 128
            || !is_string($authorizationCode)
            || $authorizationCode === ''
            || strlen($authorizationCode) > 2048
        ) {
            return $this->failureResponse(Response::HTTP_BAD_REQUEST);
        }

        try {
            $accountId = $login->complete($provider, $state, $authorizationCode);
            $session = $request->getSession();

            if (!$session->migrate(true)) {
                throw new \RuntimeException('Impossible de renouveler la session personnelle.');
            }

            $session->set(self::SESSION_KEY, [
                'account_id' => $accountId,
                'provider' => $provider,
                'authenticated_at' => time(),
            ]);

            return $this->secureResponse(new Response($this->twig->render(
                'identity/personal_login_success.html.twig',
                ['logout_token' => $this->csrfTokenManager->getToken(self::LOGOUT_CSRF_ID)->getValue()],
            )));
        } catch (Throwable) {
            return $this->failureResponse();
        }
    }

    #[Route(
        '/identity/personal/logout',
        name: 'personal_oidc_logout',
        methods: ['POST'],
    )]
    public function logout(Request $request): Response
    {
        $token = $request->request->get('_token');
        if (
            !is_string($token)
            || !$this->csrfTokenManager->isTokenValid(new CsrfToken(self::LOGOUT_CSRF_ID, $token))
        ) {
            return $this->secureResponse(new Response(
                'Jeton CSRF invalide.',
                Response::HTTP_FORBIDDEN,
            ));
        }

        $session = $request->getSession();
        $session->remove(self::SESSION_KEY);
        $session->migrate(true);

        return $this->secureResponse(new Response(status: Response::HTTP_NO_CONTENT));
    }

    private function callbackUri(
        string $publicBaseUrl,
        string $provider,
        UrlGeneratorInterface $urlGenerator,
    ): string {
        $parts = parse_url($publicBaseUrl);
        if (
            $parts === false
            || !isset($parts['scheme'], $parts['host'])
            || isset($parts['user'])
            || isset($parts['pass'])
            || isset($parts['query'])
            || isset($parts['fragment'])
            || (isset($parts['path']) && !in_array($parts['path'], ['', '/'], true))
        ) {
            throw new \RuntimeException('PERSONAL_OIDC_BASE_URL doit être une origine absolue sans chemin.');
        }

        $scheme = strtolower($parts['scheme']);
        $host = strtolower($parts['host']);
        $isLoopback = in_array($host, ['localhost', '127.0.0.1', '::1'], true);

        if ($scheme !== 'https' && !($scheme === 'http' && $isLoopback)) {
            throw new \RuntimeException('Le callback OIDC exige HTTPS hors environnement local.');
        }

        $path = $urlGenerator->generate(
            'personal_oidc_callback',
            ['provider' => $provider],
            UrlGeneratorInterface::ABSOLUTE_PATH,
        );

        return rtrim($publicBaseUrl, '/') . $path;
    }

    private function failureResponse(int $status = Response::HTTP_UNAUTHORIZED): Response
    {
        return $this->secureResponse(new Response(
            'La connexion personnelle a échoué. Vous pouvez recommencer.',
            $status,
        ));
    }

    private function secureResponse(Response $response): Response
    {
        $response->headers->set('Cache-Control', 'no-store, private');
        $response->headers->set('Referrer-Policy', 'no-referrer');
        $response->headers->set('X-Robots-Tag', 'noindex, nofollow');
        $response->headers->set('X-Content-Type-Options', 'nosniff');

        return $response;
    }
}
