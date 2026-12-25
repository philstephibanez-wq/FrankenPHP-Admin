<?php

declare(strict_types=1);

namespace App\Tests\Security;

use App\Security\AdministratorUser;
use PHPUnit\Framework\TestCase;

final class AdministratorUserTest extends TestCase
{
    public function testGoogleAuthenticationOnlyGrantsPreMfaRole(): void
    {
        $user = new AdministratorUser('0123456789abcdef0123456789abcdef', 'admin@example.test', 'Admin', 'google-subject');

        self::assertSame(['ROLE_ADMIN_PRE_MFA'], $user->getRoles());
        self::assertFalse($user->isMfaAuthenticated());
    }

    public function testRecentMfaAuthenticationGrantsAdministratorRole(): void
    {
        $user = new AdministratorUser(
            '0123456789abcdef0123456789abcdef',
            'admin@example.test',
            'Admin',
            'google-subject',
            time(),
        );

        self::assertSame(['ROLE_ADMIN'], $user->getRoles());
        self::assertTrue($user->isMfaAuthenticated());
    }

    public function testExpiredMfaAuthenticationFallsBackToPreMfaRole(): void
    {
        $user = new AdministratorUser(
            '0123456789abcdef0123456789abcdef',
            'admin@example.test',
            'Admin',
            'google-subject',
            time() - 28_801,
        );

        self::assertSame(['ROLE_ADMIN_PRE_MFA'], $user->getRoles());
        self::assertFalse($user->isMfaAuthenticated());
    }
}
