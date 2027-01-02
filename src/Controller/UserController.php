<?php

declare(strict_types=1);

namespace App\Controller;

use App\Identity\IdentityAccountStatus;
use App\Identity\IdentityAccountType;
use App\Security\AccountVoter;
use App\Security\AdministratorUser;
use App\Security\SecurityAuditLogger;
use App\Service\IdentityAccountStore;
use InvalidArgumentException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/admin/users')]
#[IsGranted('ROLE_ADMIN')]
final class UserController extends AbstractController
{
    public function __construct(
        private readonly IdentityAccountStore $accounts,
        private readonly UserPasswordHasherInterface $passwordHasher,
        private readonly SecurityAuditLogger $audit,
    ) {
    }

    #[Route('', name: 'admin_users', methods: ['GET'])]
    public function index(Request $request): Response
    {
        $current = $this->getUser();

        $accounts = array_map(
            static fn (array $account): array => $account + [
                'roles_list' => IdentityAccountStore::decodeRoles(is_string($account['roles'] ?? null) ? $account['roles'] : null),
            ],
            $this->accounts->listAccounts(),
        );

        $response = $this->render('users/index.html.twig', [
            'accounts' => $accounts,
            'current_id' => $current instanceof AdministratorUser ? $current->getUserIdentifier() : null,
            'created' => $request->query->getBoolean('created'),
            'notice' => (string) $request->query->get('notice', ''),
            'error' => (string) $request->query->get('error', ''),
        ]);
        $response->headers->set('Cache-Control', 'no-store, private');
        return $response;
    }

    #[Route('/new', name: 'admin_users_new', methods: ['GET'])]
    public function new(Request $request): Response
    {
        $response = $this->render('users/new.html.twig', [
            'error' => (string) $request->query->get('error', ''),
        ]);
        $response->headers->set('Cache-Control', 'no-store, private');
        return $response;
    }

    #[Route('/new', name: 'admin_users_create', methods: ['POST'])]
    public function create(Request $request): Response
    {
        $this->denyAccessUnlessGranted(AccountVoter::MANAGE);
        if (!$this->isCsrfTokenValid('admin_user_create', (string) $request->request->get('_csrf_token', ''))) {
            throw $this->createAccessDeniedException('Jeton CSRF invalide.');
        }

        $email = trim((string) $request->request->get('_email', ''));
        $displayName = trim((string) $request->request->get('_display_name', ''));
        $password = (string) $request->request->get('_password', '');
        $confirm = (string) $request->request->get('_password_confirm', '');
        $roles = $request->request->getBoolean('_role_admin') ? ['ROLE_ADMIN'] : ['ROLE_USER'];

        try {
            if (filter_var($email, FILTER_VALIDATE_EMAIL) === false || strlen($email) > 254) {
                throw new InvalidArgumentException('Adresse e-mail invalide.');
            }
            if (strlen($password) < 8) {
                throw new InvalidArgumentException('Le mot de passe doit contenir au moins 8 caractères.');
            }
            if ($password !== $confirm) {
                throw new InvalidArgumentException('Les mots de passe ne correspondent pas.');
            }
            if ($this->accounts->findAccountByEmail($email) !== null) {
                throw new InvalidArgumentException('Un compte existe déjà pour cette adresse.');
            }

            $accountId = $this->accounts->createAccount(
                IdentityAccountType::ADMINISTRATOR,
                IdentityAccountStatus::ACTIVE,
                $email,
                true,
                $displayName !== '' ? $displayName : null,
                $roles,
            );
            $this->accounts->setPasswordHash(
                $accountId,
                $this->passwordHasher->hashPassword(
                    new AdministratorUser($accountId, $email, $displayName !== '' ? $displayName : null, '', null, null, $roles),
                    $password,
                ),
            );
            $this->audit->record($this->actorId(), 'admin.user.created', [
                'target_account_id' => $accountId,
                'roles' => $roles,
                'result' => 'success',
            ]);

            return new RedirectResponse($this->generateUrl('admin_users').'?created=1');
        } catch (InvalidArgumentException $e) {
            return new RedirectResponse($this->generateUrl('admin_users_new').'?error='.urlencode($e->getMessage()));
        }
    }

    #[Route('/{id}/toggle', name: 'admin_users_toggle', requirements: ['id' => '[a-f0-9]{32}'], methods: ['POST'])]
    public function toggle(string $id, Request $request): Response
    {
        $this->denyAccessUnlessGranted(AccountVoter::MANAGE);
        if (!$this->isCsrfTokenValid('admin_user_toggle_'.$id, (string) $request->request->get('_csrf_token', ''))) {
            throw $this->createAccessDeniedException('Jeton CSRF invalide.');
        }

        $account = $this->accounts->getAccount($id);
        if ($account === null) {
            throw $this->createNotFoundException('Compte introuvable.');
        }
        if ($account['id'] === $this->actorId()) {
            return new RedirectResponse($this->generateUrl('admin_users').'?error='.urlencode('Vous ne pouvez pas suspendre votre propre compte.'));
        }

        $newStatus = $account['status'] === IdentityAccountStatus::ACTIVE->value
            ? IdentityAccountStatus::SUSPENDED
            : IdentityAccountStatus::ACTIVE;

        if ($newStatus === IdentityAccountStatus::SUSPENDED
            && ($account['account_type'] ?? null) === 'ADMINISTRATOR'
            && (int) ($account['email_verified'] ?? 0) === 1
            && $this->accounts->countActiveAdministrators() <= 1
        ) {
            return new RedirectResponse($this->generateUrl('admin_users').'?error='.urlencode('Impossible de suspendre le dernier administrateur actif.'));
        }

        $this->accounts->updateAccount($id, null, $newStatus, null);
        $this->audit->record($this->actorId(), 'admin.user.status_changed', [
            'target_account_id' => $id,
            'status' => $newStatus->value,
            'result' => 'success',
        ]);

        return new RedirectResponse($this->generateUrl('admin_users').'?notice='.urlencode($newStatus === IdentityAccountStatus::ACTIVE ? 'Compte réactivé.' : 'Compte suspendu.'));
    }

    #[Route('/{id}/delete', name: 'admin_users_delete', requirements: ['id' => '[a-f0-9]{32}'], methods: ['POST'])]
    public function delete(string $id, Request $request): Response
    {
        if (!$this->isCsrfTokenValid('admin_user_delete_'.$id, (string) $request->request->get('_csrf_token', ''))) {
            throw $this->createAccessDeniedException('Jeton CSRF invalide.');
        }

        $account = $this->accounts->getAccount($id);
        if ($account === null) {
            throw $this->createNotFoundException('Compte introuvable.');
        }
        $this->denyAccessUnlessGranted(AccountVoter::DELETE, $account);

        $email = is_string($account['email'] ?? null) ? $account['email'] : '';
        $this->accounts->deleteAccount($id);
        $this->audit->record($this->actorId(), 'admin.user.deleted', [
            'target_account_id' => $id,
            'target_email' => $email,
            'result' => 'success',
        ]);

        return new RedirectResponse($this->generateUrl('admin_users').'?notice='.urlencode('Compte supprimé.'));
    }

    private function actorId(): ?string
    {
        $user = $this->getUser();

        return $user instanceof AdministratorUser ? $user->getUserIdentifier() : null;
    }
}
