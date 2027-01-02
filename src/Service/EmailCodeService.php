<?php

declare(strict_types=1);

namespace App\Service;

use Doctrine\DBAL\Connection;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Environment;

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
        private ?Environment $twig = null,
        private ?TranslatorInterface $translator = null,
        private string $logoPath = '',
    ) {
    }

    /**
     * @return string le code généré (retourné pour les tests ; jamais affiché côté UI)
     */
    public function issue(string $purpose, ?string $subjectId, string $email, string $subjectLabel, string $locale = 'fr_FR'): string
    {
        $code = $this->createCode($purpose, $subjectId, $email);

        if ($this->twig !== null) {
            // Rendu via le layout e-mail (joli encadré violet, logo CID, traductions).
            $context = [
                'code' => $code,
                'expires_minutes' => (int) (self::TTL_SECONDS / 60),
                'locale' => $locale,
                'recipient' => $email,
                'purpose_label' => $subjectLabel,
            ];
            $subject = $this->translator !== null
                ? $this->translator->trans('email.code.subject', ['label' => $subjectLabel], 'messages', $locale)
                : 'FrankenPHP Admin — votre code ('.$subjectLabel.')';
            $mail = (new Email())
                ->from(new Address($this->fromAddress, $this->fromName))
                ->to($email)
                ->subject($subject)
                ->html($this->twig->render('emails/security_code.html.twig', $context))
                ->text($this->twig->render('emails/security_code.text.twig', $context));
            if ($this->logoPath !== '' && is_file($this->logoPath)) {
                $mail->embed(fopen($this->logoPath, 'rb'), 'frankenphp-admin-logo', 'image/png');
            }
        } else {
            $mail = (new Email())
                ->from(new Address($this->fromAddress, $this->fromName))
                ->to($email)
                ->subject('FrankenPHP Admin — votre code ('.$subjectLabel.')')
                ->text("Votre code est : $code\nValable 10 minutes, usage unique.")
                ->html('<p>Votre code est : <strong style="font-size:22px;letter-spacing:4px;">'.$code.'</strong></p><p>Valable 10 minutes, usage unique.</p>');
        }
        $transport = getenv('MAILER_TRANSPORT') ?: $this->transport;
        if ($transport !== '' && $transport !== 'main') {
            $mail->getHeaders()->addTextHeader('X-Transport', $transport);
        }
        $this->mailer->send($mail);

        return $code;
    }

    /**
     * Génère et stocke un code à 6 chiffres (hashé) sans envoyer d'e-mail :
     * utilisé quand l'e-mail est envoyé via un template localisé (MailQueueService).
     *
     * @return string le code en clair (à transmettre uniquement dans l'e-mail)
     */
    public function createCode(string $purpose, ?string $subjectId, string $email): string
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
