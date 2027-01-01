<?php

declare(strict_types=1);

namespace App\Security;

use App\Service\IdentityAccountStore;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * ACL du module Utilisateurs : réservé aux administrateurs actifs (ROLE_ADMIN).
 * La suppression est interdite pour son propre compte et pour le dernier
 * administrateur actif restant.
 */
final class AccountVoter extends Voter
{
    public const MANAGE = 'user.manage';
    public const DELETE = 'user.delete';

    public function __construct(private readonly IdentityAccountStore $accounts)
    {
    }

    protected function supports(string $attribute, mixed $subject): bool
    {
        return in_array($attribute, [self::MANAGE, self::DELETE], true);
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        $user = $token->getUser();
        if (!$user instanceof AdministratorUser || !in_array('ROLE_ADMIN', $user->getRoles(), true)) {
            return false;
        }

        if ($attribute === self::MANAGE) {
            return true;
        }

        if (!is_array($subject) || !is_string($subject['id'] ?? null)) {
            return false;
        }
        if ($subject['id'] === $user->getUserIdentifier()) {
            return false;
        }
        $isActiveAdmin = ($subject['account_type'] ?? null) === 'ADMINISTRATOR'
            && ($subject['status'] ?? null) === 'ACTIVE'
            && (int) ($subject['email_verified'] ?? 0) === 1;
        if ($isActiveAdmin && $this->accounts->countActiveAdministrators() <= 1) {
            return false;
        }

        return true;
    }
}
