<?php

declare(strict_types=1);

namespace App\Service;

use App\Message\SendTransactionalEmail;
use InvalidArgumentException;
use Symfony\Component\Messenger\MessageBusInterface;
use Throwable;

final class MailQueueService
{
    public function __construct(
        private readonly MailDeliveryStore $deliveries,
        private readonly MessageBusInterface $bus,
    ) {
    }

    /**
     * @param array<string, scalar|null> $context
     */
    public function queue(
        string $recipient,
        string $subject,
        string $templateName,
        string $purpose,
        array $context = [],
    ): string {
        $recipient = trim($recipient);
        $subject = trim($subject);

        if (filter_var($recipient, FILTER_VALIDATE_EMAIL) === false) {
            throw new InvalidArgumentException('Adresse destinataire invalide.');
        }
        if ($subject === '' || mb_strlen($subject) > 200) {
            throw new InvalidArgumentException('Objet du courriel invalide.');
        }
        if (!in_array($purpose, ['security', 'account', 'operations'], true)) {
            throw new InvalidArgumentException('Finalité du courriel non autorisée.');
        }

        $template = MailTemplateCatalog::resolve($templateName);
        $deliveryId = bin2hex(random_bytes(16));
        $this->deliveries->create($deliveryId, $recipient, $subject, $template, $purpose, $context);

        try {
            $this->bus->dispatch(new SendTransactionalEmail(
                $deliveryId,
                $recipient,
                $subject,
                $template,
                $purpose,
                $context,
            ));
        } catch (Throwable $exception) {
            $this->deliveries->markFailed($deliveryId, 'Dispatch failure: ' . $exception::class);
            throw $exception;
        }

        return $deliveryId;
    }
}
