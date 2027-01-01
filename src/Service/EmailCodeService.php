<?php

declare(strict_types=1);

namespace App\Service;

use Doctrine\DBAL\Connection;
use Symfony\Component\Mailer\Envelope;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mailer\Transport\TransportNameStamp;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;

/**
 * Codes à usage unique envoyés par e-mail (inscription, MFA), avec expiration et rate-limit.
 */
final readonly class EmailCodeService
{
    private const TTL_SECONDS = 600;
    private const RESEND_DELAY_SECONDS = 60;

    public function __construct(
        private Connection $connection,
        private MailerInterface $mailer,
        private string $fromAddress,
        private string $fromName,
        private string $transport = 'main',
    ) {
    }

    /**
     * @return string le code généré (retourné pour les tests ; jamais affiché côté UI)
     */
    public function issue(string $purpose, ?string $subjectId, string $email, string $subjectLabel): string
    {
        $now = time();
        $last = $this->connection->fetchOne(
            'SELECT created_at FROM fpa_email_codes WHERE purpose = ? AND COALESCE(subject_id, email) = ? ORDER BY created_at DESC LIMIT 1',
            [$purpose, $subjectId ?? $email],
        );
        if (is_string($last) && $now - (int) $last < self::RESEND_DELAY_SECONDS) {
            throw new \RuntimeException('Un code vient déjà d\'être envoyé. Réessayez dans une minute.');
        }

        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $this->connection->insert('fpa_email_codes', [
            'id' => bin2hex(random_bytes(16)),
            'purpose' => $purpose,
            'subject_id' => $subjectId,
            'email' => $email,
            'code_hash' => password_hash($code, PASSWORD_DEFAULT),
            'expires_at' => (string) ($now + self::TTL_SECONDS),
            'used_at' => null,
            'created_at' => (string) $now,
        ]);

        $mail = (new Email())
            ->from(new Address($this->fromAddress, $this->fromName))
            ->to($email)
            ->subject('FrankenPHP Admin — votre code ('.$subjectLabel.')')
            ->text("Votre code est : $code\nValable 10 minutes, usage unique.")
            ->html('<p>Votre code est : <strong style="font-size:22px;letter-spacing:4px;">'.$code.'</strong></p><p>Valable 10 minutes, usage unique.</p>');
        $envelope = Envelope::create($mail);
        if ($this->transport !== '' && $this->transport !== 'main') {
            $mail->getHeaders()->addTextHeader('X-Transport', $this->transport);
            $envelope = $envelope->with(new TransportNameStamp($this->transport));
        }
        $this->mailer->send($mail, $envelope);

        return $code;
    }

    public function verify(string $purpose, ?string $subjectId, string $email, string $code): bool
    {
        $row = $this->connection->fetchAssociative(
            'SELECT id, code_hash, expires_at, used_at FROM fpa_email_codes '
            . 'WHERE purpose = ? AND COALESCE(subject_id, email) = ? AND used_at IS NULL ORDER BY created_at DESC LIMIT 1',
            [$purpose, $subjectId ?? $email],
        );
        if ($row === false || !is_string($row['code_hash'])) {
            return false;
        }
        if ((int) $row['expires_at'] < time()) {
            return false;
        }
        if (!password_verify($code, $row['code_hash'])) {
            return false;
        }
        $this->connection->update('fpa_email_codes', ['used_at' => (string) time()], ['id' => $row['id']]);

        return true;
    }
}
