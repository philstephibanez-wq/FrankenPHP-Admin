<?php

declare(strict_types=1);

use App\Command\SetupIdentityCommand;
use App\Command\SetupMailingCommand;
use App\Message\SendTransactionalEmail;
use App\MessageHandler\SendTransactionalEmailHandler;
use App\Service\EmailCodeService;
use App\Service\EmailVerificationService;
use App\Service\MailDeliveryStore;
use App\Service\MailQueueService;
use Doctrine\DBAL\DriverManager;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;
use Symfony\Component\Mailer\Mailer;
use Symfony\Component\Mailer\Transport\NullTransport;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Routing\Generator\UrlGenerator;
use Symfony\Component\Routing\RequestContext;
use Symfony\Component\Routing\Route;
use Symfony\Component\Routing\RouteCollection;
use Symfony\Bridge\Twig\Extension\TranslationExtension;
use Symfony\Component\Translation\Loader\YamlFileLoader;
use Symfony\Component\Translation\Translator;
use Twig\Environment;
use Twig\Loader\FilesystemLoader;

require dirname(__DIR__, 2) . '/vendor/autoload.php';

function assertMailingDatabase(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$connection = DriverManager::getConnection([
    'driver' => 'pdo_sqlite',
    'memory' => true,
]);

$setup = new SetupMailingCommand($connection);
assertMailingDatabase(
    $setup->run(new ArrayInput([]), new BufferedOutput()) === 0,
    'Mailing schema setup must complete.',
);
$identitySetup = new SetupIdentityCommand($connection);
assertMailingDatabase(
    $identitySetup->run(new ArrayInput([]), new BufferedOutput()) === 0,
    'Identity schema setup must complete.',
);

$deliveries = new MailDeliveryStore($connection);
$deliveries->create('aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa', 'admin@example.test', 'Test', 'emails/security_notification', 'security');
assertMailingDatabase(
    $deliveries->markSending('aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa'),
    'A pending delivery must be claimed by the worker.',
);
$deliveries->markSent('aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa');
assertMailingDatabase(
    ($deliveries->getRecent(1)[0]['status'] ?? null) === 'SENT',
    'Successful transport must be recorded.',
);

$bus = new class implements MessageBusInterface {
    /** @var list<object> */
    public array $messages = [];

    public function dispatch(object $message, array $stamps = []): Envelope
    {
        $this->messages[] = $message;
        return new Envelope($message, $stamps);
    }
};

$mailQueue = new MailQueueService($deliveries, $bus);
$codes = new EmailCodeService($connection, new Mailer(new NullTransport()), 'no-reply@example.test', 'FrankenPHP Admin', 'main');
$verification = new EmailVerificationService($mailQueue, $codes);
$verification->requestVerification('account-123', 'admin@example.test');
$message = $bus->messages[0] ?? null;
assertMailingDatabase($message instanceof SendTransactionalEmail, 'Verification must dispatch a typed mail message.');
assertMailingDatabase(
    preg_match('/^[0-9]{6}$/', (string) ($message->context['code'] ?? '')) === 1,
    'Verification must carry a 6-digit code, not a link.',
);
$code = (string) $message->context['code'];
$storedHash = (string) $connection->fetchOne(
    'SELECT code_hash FROM fpa_email_codes WHERE purpose = ? AND subject_id = ?',
    ['email_verification', 'account-123'],
);
assertMailingDatabase($storedHash !== '' && $storedHash !== $code && password_verify($code, $storedHash), 'Only the code hash may be persisted.');
$rateLimited = false;
try {
    $verification->requestVerification('account-123', 'admin@example.test');
} catch (RuntimeException) {
    $rateLimited = true;
}
assertMailingDatabase($rateLimited, 'Verification requests must be rate-limited per account.');
assertMailingDatabase($verification->verifyCode('account-123', 'admin@example.test', $code), 'A valid code must be consumable.');
assertMailingDatabase(!$verification->verifyCode('account-123', 'admin@example.test', $code), 'A verification code must be single-use.');

$translator = new Translator('fr_FR');
$translator->addLoader('yaml', new YamlFileLoader());
foreach (glob(dirname(__DIR__, 2) . '/translations/messages+intl-icu.*.yaml') as $translationFile) {
    $translator->addResource('yaml', $translationFile, substr(basename($translationFile), 18, 5), 'messages+intl-icu');
}
$translator->addResource('yaml', dirname(__DIR__, 2) . '/translations/messages+intl-icu.fr_FR.yaml', 'fr_FR', 'messages');
$twig = new Environment(new FilesystemLoader(dirname(__DIR__, 2) . '/templates'));
$twig->addExtension(new TranslationExtension($translator));
foreach ([
    ['emails/email_verification.html.twig', ['code' => '123456', 'expires_minutes' => 10, 'locale' => 'fr_FR']],
    ['emails/email_verification.text.twig', ['code' => '123456', 'expires_minutes' => 10, 'locale' => 'fr_FR']],
    ['emails/security_code.html.twig', ['code' => '123456', 'expires_minutes' => 10, 'locale' => 'fr_FR', 'recipient' => 'admin@example.test', 'purpose_label' => 'double authentification']],
    ['emails/security_code.text.twig', ['code' => '123456', 'expires_minutes' => 10, 'locale' => 'fr_FR', 'recipient' => 'admin@example.test', 'purpose_label' => 'double authentification']],
    ['emails/security_notification.html.twig', ['event' => 'Connexion', 'details' => 'Nouvelle connexion', 'occurred_at' => '2026-12-25T00:00:00+00:00']],
    ['emails/security_notification.text.twig', ['event' => 'Connexion', 'details' => 'Nouvelle connexion', 'occurred_at' => '2026-12-25T00:00:00+00:00']],
    ['emails/operation_failed.html.twig', ['site_id' => 'demo', 'operation_id' => 'op-123', 'summary' => 'Échec contrôlé', 'occurred_at' => '2026-12-25T00:00:00+00:00']],
    ['emails/operation_failed.text.twig', ['site_id' => 'demo', 'operation_id' => 'op-123', 'summary' => 'Échec contrôlé', 'occurred_at' => '2026-12-25T00:00:00+00:00']],
] as [$template, $variables]) {
    assertMailingDatabase(trim($twig->render($template, $variables)) !== '', sprintf('Template %s must render.', $template));
}

$handler = new SendTransactionalEmailHandler(
    new Mailer(new NullTransport()),
    $twig,
    $deliveries,
    'no-reply@example.test',
    'FrankenPHP Admin',
);
$handler($message);
$verificationDelivery = array_values(array_filter(
    $deliveries->getRecent(10),
    static fn (array $delivery): bool => $delivery['id'] === $message->deliveryId,
))[0] ?? [];
assertMailingDatabase(($verificationDelivery['status'] ?? null) === 'SENT', 'Null transport must exercise the complete delivery handler.');

echo "PASS: Transactional mailing database, verification and rendering contract\n";
