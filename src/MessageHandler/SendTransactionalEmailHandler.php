<?php

declare(strict_types=1);

namespace App\MessageHandler;

use App\Message\SendTransactionalEmail;
use App\Service\MailDeliveryStore;
use Symfony\Component\Mailer\Envelope;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mailer\Transport\TransportNameStamp;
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
        private readonly string $transport = 'main',
        private readonly string $logoPath = '',
    ) {
    }

    public function __invoke(SendTransactionalEmail $message): void
    {
        if (!$this->deliveries->markSending($message->deliveryId)) {
            return;
        }

        try {
            $context = $message->context + ['recipient' => $message->recipient];
            $html = $this->twig->render($message->template . '.html.twig', $context);
            $text = $this->twig->render($message->template . '.text.twig', $context);

            $email = (new Email())
                ->from(new Address($this->fromAddress, $this->fromName))
                ->to($message->recipient)
                ->replyTo(new Address($this->fromAddress, $this->fromName))
                ->subject($message->subject)
                ->html($html)
                ->text($text);
            // En-têtes de deliverability (anti-spam) : message transactionnel généré automatiquement
            $email->getHeaders()->addTextHeader('Auto-Submitted', 'auto-generated');
            $email->getHeaders()->addTextHeader('X-Auto-Response-Suppress', 'DR, RN, NRN, OOF, AutoReply');
            $email->getHeaders()->addTextHeader('Precedence', 'transactional');
            if ($this->logoPath !== '' && is_file($this->logoPath)) {
                $email->embed(fopen($this->logoPath, 'rb'), 'frankenphp-admin-logo', 'image/png');
            }

            $envelope = Envelope::create($email);
            if ($this->transport !== '' && $this->transport !== 'main') {
                $email->getHeaders()->addTextHeader('X-Transport', $this->transport);
                $envelope = $envelope->with(new TransportNameStamp($this->transport));
            }
            $this->mailer->send($email, $envelope);
            $this->deliveries->markSent($message->deliveryId);
        } catch (Throwable $exception) {
            // Do not persist transport exception text: it can contain host or credential data.
            $this->deliveries->markFailed($message->deliveryId, 'Delivery failure: ' . $exception::class);
            throw $exception;
        }
    }
}
