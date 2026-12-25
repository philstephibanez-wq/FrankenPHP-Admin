<?php

declare(strict_types=1);

namespace App\MessageHandler;

use App\Message\SendTransactionalEmail;
use App\Service\MailDeliveryStore;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Twig\Environment;
use Throwable;

#[AsMessageHandler]
final class SendTransactionalEmailHandler
{
    public function __construct(
        private readonly MailerInterface $mailer,
        private readonly Environment $twig,
        private readonly MailDeliveryStore $deliveries,
        private readonly string $fromAddress,
        private readonly string $fromName,
    ) {
    }

    public function __invoke(SendTransactionalEmail $message): void
    {
        if (!$this->deliveries->markSending($message->deliveryId)) {
            return;
        }

        try {
            $html = $this->twig->render($message->template . '.html.twig', $message->context);
            $text = $this->twig->render($message->template . '.text.twig', $message->context);

            $email = (new Email())
                ->from(new Address($this->fromAddress, $this->fromName))
                ->to($message->recipient)
                ->subject($message->subject)
                ->html($html)
                ->text($text);

            $this->mailer->send($email);
            $this->deliveries->markSent($message->deliveryId);
        } catch (Throwable $exception) {
            // Do not persist transport exception text: it can contain host or credential data.
            $this->deliveries->markFailed($message->deliveryId, 'Delivery failure: ' . $exception::class);
            throw $exception;
        }
    }
}
