<?php



declare(strict_types=1);



namespace App\Tests\Service;



use App\Command\SetupIdentityCommand;

use App\Command\SetupMailingCommand;

use App\Message\SendTransactionalEmail;

use App\Service\EmailCodeService;

use App\Service\EmailVerificationService;

use App\Service\MailDeliveryStore;

use App\Service\MailQueueService;

use Doctrine\DBAL\DriverManager;

use PHPUnit\Framework\TestCase;

use Symfony\Component\Console\Input\ArrayInput;

use Symfony\Component\Console\Output\NullOutput;

use Symfony\Component\Mailer\MailerInterface;

use Symfony\Component\Messenger\Envelope;

use Symfony\Component\Messenger\MessageBusInterface;

use Symfony\Contracts\Translation\TranslatorInterface;



final class EmailVerificationCodeTest extends TestCase

{

    private const LOCALES = ['fr_FR', 'en_GB', 'de_DE'];



    public function testRequestVerificationSendsLocalizedSixDigitCode(): void

    {

        $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);

        (new SetupMailingCommand($connection))->run(new ArrayInput([]), new NullOutput());

        (new SetupIdentityCommand($connection))->run(new ArrayInput([]), new NullOutput());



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



        $mailer = $this->createMock(MailerInterface::class);

        $codes = new EmailCodeService($connection, $mailer, 'no-reply@example.test', 'FrankenPHP Admin', 'main');

        $verifications = new EmailVerificationService(

            new MailQueueService(new MailDeliveryStore($connection), $bus),

            $codes,

            $translator,

            self::LOCALES,

        );



        $verifications->requestVerification('account-1', 'admin@example.test', 'en_GB');



        self::assertCount(1, $bus->sent);

        $message = $bus->sent[0];

        self::assertSame('Confirm your e-mail address', $message->subject, 'Le sujet doit être traduit dans la locale choisie.');

        self::assertMatchesRegularExpression('/^[0-9]{6}$/', (string) $message->context['code'], 'Le contexte doit contenir un code à 6 chiffres.');

        self::assertSame(10, $message->context['expires_minutes']);

        self::assertSame('en_GB', $message->context['locale']);

        self::assertArrayNotHasKey('verify_url', $message->context, 'Aucun lien ne doit plus être envoyé.');



        $code = (string) $message->context['code'];



        // Seul le hash du code est persisté.

        $stored = $connection->fetchOne('SELECT code_hash FROM fpa_email_codes WHERE purpose = ? AND subject_id = ?', ['email_verification', 'account-1']);

        self::assertIsString($stored);

        self::assertNotSame($code, $stored, 'Seul le hash du code peut être persisté.');

        self::assertTrue(password_verify($code, $stored));



        // Vérification du code : valide une fois, puis usage unique.

        self::assertTrue($verifications->verifyCode('account-1', 'admin@example.test', $code));

        self::assertFalse($verifications->verifyCode('account-1', 'admin@example.test', $code), 'Le code doit être à usage unique.');

        self::assertFalse($verifications->verifyCode('account-1', 'admin@example.test', '000000'), 'Un mauvais code doit être rejeté.');



        // Rate-limit : une nouvelle demande dans la minute est refusée.

        $rateLimited = false;

        try {

            $verifications->requestVerification('account-1', 'admin@example.test', 'en_GB');

        } catch (\RuntimeException) {

            $rateLimited = true;

        }

        self::assertTrue($rateLimited, 'Les demandes de code doivent être rate-limitées.');

    }



    public function testUnknownLocaleFallsBackToDefault(): void

    {

        $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);

        $verifications = new EmailVerificationService(

            new MailQueueService(new MailDeliveryStore($connection), new class implements MessageBusInterface {

                public function dispatch(object $message, array $stamps = []): Envelope

                {

                    return new Envelope($message, $stamps);

                }

            }),

            new EmailCodeService($connection, $this->createMock(MailerInterface::class), 'no-reply@example.test', 'Test', 'main'),

            null,

            self::LOCALES,

        );



        self::assertSame('fr_FR', $verifications->normalizeLocale('xx_XX'));

        self::assertSame('de_DE', $verifications->normalizeLocale('de-DE'));

    }

}

