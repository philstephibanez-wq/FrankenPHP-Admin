<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Message\SendTransactionalEmail;
use App\Service\EmailVerificationService;
use App\Service\MailDeliveryStore;
use App\Service\MailQueueService;
use Doctrine\DBAL\DriverManager;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Routing\Generator\UrlGenerator;
use Symfony\Component\Routing\RequestContext;
use Symfony\Component\Routing\Route;
use Symfony\Component\Routing\RouteCollection;
use Symfony\Contracts\Translation\TranslatorInterface;

final class EmailVerificationLinkTest extends TestCase
{
    private const LOCALES = ['fr_FR', 'en_GB', 'de_DE'];

    public function testRequestVerificationSendsLocalizedLink(): void
    {
        $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        (new \App\Command\SetupMailingCommand($connection))->run(new \Symfony\Component\Console\Input\ArrayInput([]), new \Symfony\Component\Console\Output\NullOutput());

        $bus = new class implements MessageBusInterface {
            /** @var list<SendTransactionalEmail> */
            public array $sent = [];
            public function dispatch(object $message, array $stamps = []): Envelope
            {
                assert($message instanceof SendTransactionalEmail);
                $this->sent[] = $message;

                return new Envelope($message, $stamps);
            }
        };

        $translator = new class implements TranslatorInterface {
            public function trans(string $id, array $parameters = [], ?string $domain = null, ?string $locale = null): string
            {
                return $locale === 'en_GB' ? 'Confirm your e-mail address' : 'Confirmez votre adresse e-mail';
            }
            public function getLocale(): string
            {
                return 'fr_FR';
            }
        };

        $routes = new RouteCollection();
        $routes->add('admin_email_verify', new Route('/verify-email/confirm/{token}'));
        $urlGenerator = new UrlGenerator($routes, new RequestContext('', 'GET', 'frankenphp-admin.local', 'https'));

        $verifications = new EmailVerificationService(
            $connection,
            new MailQueueService(new MailDeliveryStore($connection), $bus),
            $urlGenerator,
            $translator,
            self::LOCALES,
        );

        $verifications->requestVerification('account-1', 'admin@example.test', 'en_GB');

        self::assertCount(1, $bus->sent);
        $message = $bus->sent[0];
        self::assertSame('Confirm your e-mail address', $message->subject, 'Le sujet doit être traduit dans la locale choisie.');
        self::assertStringContainsString('locale=en_GB', $message->context['verify_url']);
        self::assertStringContainsString('https://frankenphp-admin.local/verify-email/confirm/', $message->context['verify_url']);

        // Extraction du token depuis l'URL et vérification
        preg_match('#/confirm/([a-f0-9]{64})#', $message->context['verify_url'], $m);
        self::assertNotEmpty($m[1]);
        self::assertTrue($verifications->isPending($m[1]));
        self::assertSame('account-1', $verifications->verifyAndGetSubject($m[1]));
        self::assertFalse($verifications->isPending($m[1]), 'Le jeton doit être à usage unique.');
        self::assertNull($verifications->verifyAndGetSubject($m[1]));
    }

    public function testUnknownLocaleFallsBackToDefault(): void
    {
        $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $verifications = new EmailVerificationService(
            $connection,
            new MailQueueService(new MailDeliveryStore($connection), new class implements MessageBusInterface {
                public function dispatch(object $message, array $stamps = []): Envelope
                {
                    return new Envelope($message, $stamps);
                }
            }),
            new UrlGenerator(new RouteCollection(), new RequestContext()),
            null,
            self::LOCALES,
        );

        self::assertSame('fr_FR', $verifications->normalizeLocale('xx_XX'));
        self::assertSame('de_DE', $verifications->normalizeLocale('de-DE'));
    }
}
