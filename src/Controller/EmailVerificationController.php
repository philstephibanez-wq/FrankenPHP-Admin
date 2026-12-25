<?php

declare(strict_types=1);

namespace App\\Controller;

use App\\Service\\EmailVerificationService;
use Symfony\\Bundle\\FrameworkBundle\\Controller\\AbstractController;
use Symfony\\Component\\HttpFoundation\\Request;
use Symfony\\Component\\HttpFoundation\\Response;
use Symfony\\Component\\Routing\\Attribute\\Route;

final class EmailVerificationController extends AbstractController
{
    #[Route(
        '/email/verify/{token}',
        name: 'admin_email_verify',
        requirements: ['token' => '[a-f0-9]{64}'],
        methods: ['GET', 'POST'],
    )]
    public function verify(
        string $token,
        Request $request,
        EmailVerificationService $verification,
    ): Response {
        if (!$verification->isPending($token)) {
            return $this->secureResponse(
                $this->render('emails/verification_result.html.twig', [
                    'verified' => false,
                    'message' => 'Ce lien de vérification est invalide, expiré ou déjà utilisé.',
                ], new Response(status: Response::HTTP_GONE)),
            );
        }

        if ($request->isMethod('POST')) {
            if (!$this->isCsrfTokenValid('email_verify_' . $token, (string) $request->request->get('_token', ''))) {
                throw $this->createAccessDeniedException('Jeton CSRF invalide.');
            }

            $verified = $verification->verify($token);

            return $this->secureResponse(
                $this->render('emails/verification_result.html.twig', [
                    'verified' => $verified,
                    'message' => $verified
                        ? 'Votre adresse e-mail est maintenant vérifiée.'
                        : 'Ce lien de vérification a expiré ou a déjà été utilisé.',
                ], new Response(status: $verified ? Response::HTTP_OK : Response::HTTP_GONE)),
            );
        }

        return $this->secureResponse($this->render('emails/verification_confirm.html.twig', [
            'token' => $token,
        ]));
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
