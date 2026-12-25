<?php

declare(strict_types=1);

namespace App\Security;

use Symfony\Component\Security\Http\Event\LogoutEvent;

final readonly class AdministratorLogoutAuditSubscriber
{
    public function __construct(private SecurityAuditLogger $audit)
    {
    }

    public function __invoke(LogoutEvent $event): void
    {
        $user = $event->getToken()?->getUser();
        if ($user instanceof AdministratorUser) {
            $this->audit->record($user->getUserIdentifier(), 'admin.authentication.logout', ['result' => 'success']);
        }
    }
}
