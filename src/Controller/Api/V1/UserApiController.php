<?php

declare(strict_types=1);

namespace App\Controller\Api\V1;

use App\Service\IdentityAccountStore;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;

#[Route('/api/v1/users')]
final class UserApiController extends AbstractController
{
    #[Route('', name: 'api_v1_users_list', methods: ['GET'])]
    public function list(IdentityAccountStore $accounts): JsonResponse
    {
        $users = array_map(static function (array $a): array {
            return [
                'id' => $a['id'],
                'email' => $a['email'],
                'display_name' => $a['display_name'],
                'account_type' => $a['account_type'],
                'status' => $a['status'],
                'email_verified' => (bool) $a['email_verified'],
                'roles' => IdentityAccountStore::decodeRoles(is_string($a['roles'] ?? null) ? $a['roles'] : null),
                'created_at' => $a['created_at'],
            ];
        }, $accounts->listAccounts());

        return $this->json(['users' => $users]);
    }
}
