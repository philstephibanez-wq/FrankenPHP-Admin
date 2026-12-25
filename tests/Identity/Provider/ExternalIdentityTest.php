<?php

declare(strict_types=1);

namespace App\Tests\Identity\Provider;

use App\Identity\Provider\ExternalIdentity;
use App\Identity\Provider\ProviderProtocol;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class ExternalIdentityTest extends TestCase
{
    public function testOidcAndOauth2RemainDistinctProtocols(): void
    {
        self::assertSame('oidc', ProviderProtocol::OPENID_CONNECT->value);
        self::assertSame('oauth2', ProviderProtocol::OAUTH_2->value);
        self::assertNotSame(ProviderProtocol::OPENID_CONNECT, ProviderProtocol::OAUTH_2);
    }

    public function testBuildsAnExternalIdentityWithoutUsingEmailAsSubject(): void
    {
        $identity = new ExternalIdentity(
            providerIdentifier: 'google',
            subject: 'google-subject-123',
            email: 'person@example.test',
            emailVerified: true,
            displayName: 'Example Person',
            avatarUrl: 'https://images.example.test/avatar.png',
        );

        self::assertSame('google', $identity->providerIdentifier);
        self::assertSame('google-subject-123', $identity->subject);
        self::assertSame('person@example.test', $identity->email);
        self::assertTrue($identity->emailVerified);
    }

    public function testAllowsAnOauthIdentityWithoutAnEmailAddress(): void
    {
        $identity = new ExternalIdentity(
            providerIdentifier: 'github',
            subject: 'github-user-42',
        );

        self::assertNull($identity->email);
        self::assertFalse($identity->emailVerified);
    }

    public function testRejectsAnInvalidProviderIdentifier(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new ExternalIdentity('GitHub', 'subject-1');
    }

    public function testRejectsAnEmptySubject(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new ExternalIdentity('github', '');
    }

    public function testRejectsAnInvalidEmail(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new ExternalIdentity('github', 'subject-1', 'not-an-email');
    }

    public function testRejectsVerifiedEmailWhenEmailIsMissing(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new ExternalIdentity('github', 'subject-1', emailVerified: true);
    }

    public function testRejectsNonHttpsAvatarUrls(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new ExternalIdentity(
            'github',
            'subject-1',
            avatarUrl: 'http://images.example.test/avatar.png',
        );
    }
}
