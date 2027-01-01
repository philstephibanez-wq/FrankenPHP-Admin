<?php

declare(strict_types=1);

namespace App\Service;

use DateTimeImmutable;
use DateTimeZone;
use Doctrine\DBAL\Connection;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use Throwable;

/**
 * Vérification d'adresse e-mail par lien signé envoyé par e-mail.
 * Le lien porte la locale choisie par l'utilisateur : l'e-mail et la page
 * de confirmation sont rendus dans cette langue.
 */
final class EmailVerificationService
{
    private const TOKEN_TTL_SECONDS = 1800;

    /**
     * @param list<string> $enabledLocales
     */
    public function __construct(
        private readonly Connection $connection,
        private readonly MailQueueService $mailQueue,
        private readonly UrlGeneratorInterface $urlGenerator,
        private readonly ?TranslatorInterface $translator = null,
        private readonly array $enabledLocales = [],
        private readonly string $defaultLocale = 'fr_FR',
    ) {
    }

    public function normalizeLocale(string $locale): string
    {
        $locale = str_replace('-', '_', trim($locale));
        if ($this->enabledLocales === []) {
            return in_array($locale, ['fr_FR', 'en_GB'], true) ? $locale : $this->defaultLocale;
        }

        return in_array($locale, $this->enabledLocales, true) ? $locale : $this->defaultLocale;
    }

    public function requestVerification(string $subjectId, string $email, string $locale = 'fr_FR'): void
    {
        $subjectId = trim($subjectId);
        $email = trim($email);
        $locale = $this->normalizeLocale($locale);

        if ($subjectId === '' || mb_strlen($subjectId) > 128) {
            throw new \InvalidArgumentException('Identifiant de compte invalide.');
        }
        if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            throw new \InvalidArgumentException('Adresse e-mail invalide.');
        }

        $token = bin2hex(random_bytes(32));
        $tokenHash = hash('sha256', $token);
        $now = new DateTimeImmutable('now', new DateTimeZone('UTC'));
        $expiresAt = $now->modify('+' . self::TOKEN_TTL_SECONDS . ' seconds');
        $lastRequestAt = $this->connection->fetchOne(
            'SELECT created_at FROM admin_email_verifications WHERE subject_id = ? ORDER BY created_at DESC LIMIT 1',
            [$subjectId],
        );
        if (is_string($lastRequestAt)) {
            $lastRequest = new DateTimeImmutable($lastRequestAt, new DateTimeZone('UTC'));
            if (($now->getTimestamp() - $lastRequest->getTimestamp()) < 60) {
                throw new \RuntimeException('Une demande vient déjà d’être envoyée. Réessayez dans une minute.');
            }
        }

        $this->connection->beginTransaction();
        try {
            $this->connection->executeStatement(
                'UPDATE admin_email_verifications SET expires_at = ? WHERE subject_id = ? AND verified_at IS NULL AND expires_at > ?',
                [$now->format(DATE_ATOM), $subjectId, $now->format(DATE_ATOM)],
            );
            $this->connection->insert('admin_email_verifications', [
                'id' => bin2hex(random_bytes(16)),
                'subject_id' => $subjectId,
                'email' => $email,
                'token_hash' => $tokenHash,
                'created_at' => $now->format(DATE_ATOM),
                'expires_at' => $expiresAt->format(DATE_ATOM),
                'verified_at' => null,
            ]);

            $url = $this->urlGenerator->generate(
                'admin_email_verify',
                ['token' => $token, 'locale' => $locale],
                UrlGeneratorInterface::ABSOLUTE_URL,
            );
            $subject = $this->translator !== null
                ? $this->translator->trans('email.verify.subject', [], 'messages', $locale)
                : 'FrankenPHP Admin — confirmez votre adresse e-mail';
            $this->mailQueue->queue(
                $email,
                $subject,
                'email_verification',
                'account',
                [
                    'verify_url' => $url,
                    'expires_minutes' => (int) (self::TOKEN_TTL_SECONDS / 60),
                    'locale' => $locale,
                ],
            );
            $this->connection->commit();
        } catch (Throwable $exception) {
            if ($this->connection->isTransactionActive()) {
                $this->connection->rollBack();
            }
            throw $exception;
        }
    }

    public function isPending(string $token): bool
    {
        return $this->pendingRow($token) !== null;
    }

    /**
     * Vérifie le jeton et retourne l'identifiant du compte concerné, ou null.
     */
    public function verifyAndGetSubject(string $token): ?string
    {
        $row = $this->pendingRow($token);
        if ($row === null) {
            return null;
        }

        $updated = $this->connection->executeStatement(
            'UPDATE admin_email_verifications SET verified_at = ? WHERE id = ? AND verified_at IS NULL',
            [$this->utcNow(), $row['id']],
        );

        return $updated === 1 ? (string) $row['subject_id'] : null;
    }

    public function verify(string $token): bool
    {
        return $this->verifyAndGetSubject($token) !== null;
    }

    public function isVerified(string $subjectId, string $email): bool
    {
        return (bool) $this->connection->fetchOne(
            'SELECT 1 FROM admin_email_verifications WHERE subject_id = ? AND email = ? AND verified_at IS NOT NULL LIMIT 1',
            [trim($subjectId), trim($email)],
        );
    }

    /**
     * @return array{id: string, subject_id: string}|null
     */
    private function pendingRow(string $token): ?array
    {
        if (preg_match('/^[a-f0-9]{64}$/D', $token) !== 1) {
            return null;
        }

        $row = $this->connection->fetchAssociative(
            'SELECT id, subject_id FROM admin_email_verifications WHERE token_hash = ? AND verified_at IS NULL AND expires_at > ?',
            [hash('sha256', $token), $this->utcNow()],
        );

        return is_array($row) ? $row : null;
    }

    private function utcNow(): string
    {
        return (new DateTimeImmutable('now', new DateTimeZone('UTC')))->format(DATE_ATOM);
    }
}
