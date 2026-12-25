<?php

declare(strict_types=1);

use App\Command\SetupMailingCommand;
use App\Message\SendTransactionalEmail;
use App\MessageHandler\SendTransactionalEmailHandler;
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
$routes = new RouteCollection();
$routes->add('admin_email_verify', new Route('/email/verify/{token}'));
$context = new RequestContext();
$context->setHost('admin.example.test');
$context->setScheme('https');
$context->setHttpsPort(443);
$urlGenerator = new UrlGenerator($routes, $context);

$verification = new EmailVerificationService($connection, $mailQueue, $urlGenerator);
$verification->requestVerification('account-123', 'admin@example.test');
$message = $bus->messages[0] ?? null;
assertMailingDatabase($message instanceof SendTransactionalEmail, 'Verification must dispatch a typed mail message.');

$path = parse_url((string) ($message->context['verify_url'] ?? ''), PHP_URL_PATH);
assertMailingDatabase(is_string($path), 'Verification URL must be absolute.');
assertMailingDatabase(
    preg_match('~/email/verify/([a-f0-9]{64})$~D', $path, $matches) === 1,
    'Verification URL must contain a 256-bit hexadecimal token.',
);
$token = $matches[1];
$storedHash = (string) $connection->fetchOne(
    'SELECT token_hash FROM admin_email_verifications WHERE subject_id = ?',
    ['account-123'],
);
assertMailingDatabase($storedHash === hash('sha256', $token), 'Only the token hash may be persisted.');
assertMailingDatabase($verification->isPending($token), 'A newly issued verification token must be pending.');
$rateLimited = false;
try {
    $verification->requestVerification('account-123', 'admin@example.test');
} catch (RuntimeException) {
    $rateLimited = true;
}
assertMailingDatabase($rateLimited, 'Verification requests must be rate-limited per account.');
assertMailingDatabase($verification->verify($token), 'A valid token must be consumable.');
assertMailingDatabase(!$verification->verify($token), 'A verification token must be single-use.');
assertMailingDatabase(
    $verification->isVerified('account-123', 'admin@example.test'),
    'The verified account/email pair must be queryable.',
);

$twig = new Environment(new FilesystemLoader(dirname(__DIR__, 2) . '/templates'));
foreach ([
    ['emails/email_verification.html.twig', ['verify_url' => 'https://admin.example.test/email/verify/token', 'expires_minutes' => 30]],
    ['emails/email_verification.text.twig', ['verify_url' => 'https://admin.example.test/email/verify/token', 'expires_minutes' => 30]],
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
