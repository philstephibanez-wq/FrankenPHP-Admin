<?php

declare(strict_types=1);

use App\Message\SendTransactionalEmail;
use App\Service\MailTemplateCatalog;
use InvalidArgumentException;
use RuntimeException;

require dirname(__DIR__, 2) . '/src/Message/SendTransactionalEmail.php';
require dirname(__DIR__, 2) . '/src/Service/MailTemplateCatalog.php';

function assertMailingContract(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

assertMailingContract(
    MailTemplateCatalog::resolve('email_verification') === 'emails/email_verification',
    'Email verification template must be registered.',
);
assertMailingContract(
    MailTemplateCatalog::resolve('security_notification') === 'emails/security_notification',
    'Security notification template must be registered.',
);
assertMailingContract(
    MailTemplateCatalog::resolve('operation_failed') === 'emails/operation_failed',
    'Operation failure template must be registered.',
);

try {
    MailTemplateCatalog::resolve('../config/secrets');
    throw new RuntimeException('Template traversal must be rejected.');
} catch (InvalidArgumentException) {
}

$message = new SendTransactionalEmail(
    str_repeat('a', 32),
    'admin@example.test',
    'Security alert',
    'emails/security_notification',
    'security',
    ['event' => 'login', 'details' => 'New login'],
);
assertMailingContract($message->deliveryId === str_repeat('a', 32), 'Message identifier must be retained.');
assertMailingContract($message->context['event'] === 'login', 'Template context must be retained.');

echo "PASS: Transactional mailing contract\n";
