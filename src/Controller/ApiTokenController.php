<?php

declare(strict_types=1);

namespace App\Controller;

use App\Security\AccountVoter;
use App\Security\AdministratorUser;
use App\Security\SecurityAuditLogger;
use App\Service\ApiTokenStore;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/admin/api-tokens')]
#[IsGranted('ROLE_ADMIN')]
final class ApiTokenController extends AbstractController
{
    public function __construct(
        private readonly ApiTokenStore $tokens,
        private readonly SecurityAuditLogger $audit,
    ) {
    }

    #[Route('', name: 'admin_api_tokens', methods: ['GET'])]
    public function index(Request $request): Response
    {
        $response = $this->render('users/api_tokens.html.twig', [
            'tokens' => $this->tokens->listTokens(),
            'new_token' => (string) $request->getSession()->get('new_api_token', ''),
            'new_token_name' => (string) $request->getSession()->get('new_api_token_name', ''),
            'notice' => (string) $request->query->get('notice', ''),
            'error' => (string) $request->query->get('error', ''),
        ]);
        $response->headers->set('Cache-Control', 'no-store, private');
        return $response;
    }

    #[Route('/create', name: 'admin_api_tokens_create', methods: ['POST'])]
    public function create(Request $request): Response
    {
        $this->denyAccessUnlessGranted(AccountVoter::MANAGE);
        if (!$this->isCsrfTokenValid('admin_api_token_create', (string) $request->request->get('_csrf_token', ''))) {
            throw $this->createAccessDeniedException('Jeton CSRF invalide.');
        }
        $name = trim((string) $request->request->get('_name', ''));
        $user = $this->getUser();
        $accountId = $user instanceof AdministratorUser ? $user->getUserIdentifier() : '';

        try {
            $created = $this->tokens->createToken($name, $accountId);
        } catch (\InvalidArgumentException $e) {
            return new RedirectResponse($this->generateUrl('admin_api_tokens').'?error='.urlencode($e->getMessage()));
        }

        // le token en clair n'est affiché qu'une fois, jamais stocké
        $request->getSession()->set('new_api_token', $created['plain']);
        $request->getSession()->set('new_api_token_name', $name);
        $this->audit->record($accountId, 'admin.api_token.created', ['token_id' => $created['id'], 'name' => $name]);

        return new RedirectResponse($this->generateUrl('admin_api_tokens'));
    }

    #[Route('/{id}/revoke', name: 'admin_api_tokens_revoke', requirements: ['id' => '[a-f0-9]{32}'], methods: ['POST'])]
    public function revoke(string $id, Request $request): Response
    {
        $this->denyAccessUnlessGranted(AccountVoter::MANAGE);
        if (!$this->isCsrfTokenValid('admin_api_token_revoke_'.$id, (string) $request->request->get('_csrf_token', ''))) {
            throw $this->createAccessDeniedException('Jeton CSRF invalide.');
        }
        $user = $this->getUser();
        $this->tokens->revokeToken($id);
        $this->audit->record($user instanceof AdministratorUser ? $user->getUserIdentifier() : null, 'admin.api_token.revoked', ['token_id' => $id]);

        return new RedirectResponse($this->generateUrl('admin_api_tokens').'?notice='.urlencode('Jeton révoqué.'));
    }
}
