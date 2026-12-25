<?php

declare(strict_types=1);

namespace App\Security;

use DateTimeImmutable;
use DateTimeZone;
use Doctrine\DBAL\Connection;
use RuntimeException;

final readonly class AdministratorMfaService
{
    private const TOTP_PERIOD = 30;
    private const TOTP_DIGITS = 6;
    private const RECOVERY_CODE_COUNT = 10;

    public function __construct(
        private Connection $connection,
        private string $encryptionKey,
        private SecurityAuditLogger $audit,
        private SecurityRateLimiter $rateLimiter,
    ) {
    }

    /**
     * Starts or restarts an unconfirmed enrollment. An enabled factor cannot be
     * silently replaced; recovery must be performed through an audited flow.
     *
     * @return array{secret: string, otpauth_uri: string}
     */
    public function beginEnrollment(string $accountId, string $issuer = 'FrankenPHP Admin'): array
    {
        $this->assertActiveAdministrator($accountId);
        $this->encryptionKeyBytes();

        $existing = $this->connection->fetchAssociative(
            'SELECT enabled_at FROM fpa_admin_mfa_factors WHERE account_id = ?',
            [$accountId],
        );
        if (is_array($existing) && $existing['enabled_at'] !== null) {
            throw new RuntimeException('Un facteur MFA est déjà activé pour ce compte.');
        }

        $secret = $this->base32Encode(random_bytes(20));
        $ciphertext = $this->encrypt($secret);
        $now = $this->utcNow();

        if (is_array($existing)) {
            $this->connection->update('fpa_admin_mfa_factors', [
                'secret_ciphertext' => $ciphertext,
                'last_accepted_step' => null,
                'updated_at' => $now,
            ], ['account_id' => $accountId]);
        } else {
            $this->connection->insert('fpa_admin_mfa_factors', [
                'account_id' => $accountId,
                'secret_ciphertext' => $ciphertext,
                'enabled_at' => null,
                'last_accepted_step' => null,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        $this->audit->record($accountId, 'admin.mfa.enrollment.started', ['factor' => 'totp']);

        $label = rawurlencode($issuer . ':' . $accountId);
        $uri = 'otpauth://totp/' . $label . '?' . http_build_query([
            'secret' => $secret,
            'issuer' => $issuer,
            'algorithm' => 'SHA1',
            'digits' => (string) self::TOTP_DIGITS,
            'period' => (string) self::TOTP_PERIOD,
        ], '', '&', PHP_QUERY_RFC3986);

        return ['secret' => $secret, 'otpauth_uri' => $uri];
    }

    public function confirmEnrollment(string $accountId, string $code): bool
    {
        $this->assertActiveAdministrator($accountId);
        if (!$this->rateLimiter->consume('admin_mfa_enrollment', $accountId, 5, 300, 300)) {
            $this->audit->record($accountId, 'admin.mfa.enrollment.rate_limited', ['factor' => 'totp']);
            return false;
        }
        $factor = $this->factor($accountId);
        if ($factor === null || $factor['enabled_at'] !== null) {
            return false;
        }

        $secret = $this->decrypt((string) $factor['secret_ciphertext']);
        $step = $this->matchingStep($secret, $code);
        if ($step === null) {
            $this->audit->record($accountId, 'admin.mfa.enrollment.rejected', ['factor' => 'totp', 'result' => 'invalid_code']);
            return false;
        }

        $now = $this->utcNow();
        $enabled = $this->connection->executeStatement(
            'UPDATE fpa_admin_mfa_factors SET enabled_at = ?, last_accepted_step = ?, updated_at = ? '
            . 'WHERE account_id = ? AND enabled_at IS NULL',
            [$now, $step, $now, $accountId],
        ) === 1;
        $this->audit->record($accountId, $enabled ? 'admin.mfa.enrollment.completed' : 'admin.mfa.enrollment.rejected', ['factor' => 'totp']);

        return $enabled;
    }

    public function hasEnabledFactor(string $accountId): bool
    {
        $this->assertActiveAdministrator($accountId);
        $factor = $this->factor($accountId);

        return $factor !== null && $factor['enabled_at'] !== null;
    }

    public function verifyCode(string $accountId, string $code): bool
    {
        $this->assertActiveAdministrator($accountId);
        if (!$this->rateLimiter->consume('admin_mfa_challenge', $accountId, 5, 300, 300)) {
            $this->audit->record($accountId, 'admin.mfa.challenge.rate_limited', ['factor' => 'totp']);
            return false;
        }
        $factor = $this->factor($accountId);
        if ($factor === null || $factor['enabled_at'] === null) {
            return false;
        }

        $secret = $this->decrypt((string) $factor['secret_ciphertext']);
        $step = $this->matchingStep($secret, $code);
        if ($step === null) {
            $this->audit->record($accountId, 'admin.mfa.challenge.rejected', ['factor' => 'totp', 'result' => 'invalid_code']);
            return false;
        }

        $accepted = $this->connection->executeStatement(
            'UPDATE fpa_admin_mfa_factors SET last_accepted_step = ?, updated_at = ? '
            . 'WHERE account_id = ? AND enabled_at IS NOT NULL '
            . 'AND (last_accepted_step IS NULL OR last_accepted_step < ?)',
            [$step, $this->utcNow(), $accountId, $step],
        ) === 1;
        $this->audit->record($accountId, $accepted ? 'admin.mfa.challenge.accepted' : 'admin.mfa.challenge.rejected', [
            'factor' => 'totp',
            'result' => $accepted ? 'accepted' : 'replayed',
        ]);

        return $accepted;
    }

    /** @return list<string> Recovery codes are returned once and must be shown once. */
    public function regenerateRecoveryCodes(string $accountId): array
    {
        $this->assertEnabledFactor($accountId);
        if (!$this->rateLimiter->consume('admin_mfa_recovery_regenerate', $accountId, 3, 3600, 3600)) {
            $this->audit->record($accountId, 'admin.mfa.recovery.regeneration.rate_limited', ['result' => 'blocked']);
            throw new RuntimeException('Régénération des codes de récupération temporairement bloquée.');
        }
        $codes = [];
        $now = $this->utcNow();

        $this->connection->beginTransaction();
        try {
            $this->connection->delete('fpa_admin_mfa_recovery_codes', ['account_id' => $accountId]);
            for ($index = 0; $index < self::RECOVERY_CODE_COUNT; ++$index) {
                $code = strtoupper(bin2hex(random_bytes(16)));
                $codes[] = $code;
                $this->connection->insert('fpa_admin_mfa_recovery_codes', [
                    'id' => bin2hex(random_bytes(16)),
                    'account_id' => $accountId,
                    'code_hash' => password_hash($code, PASSWORD_DEFAULT),
                    'created_at' => $now,
                    'used_at' => null,
                ]);
            }
            $this->audit->record($accountId, 'admin.mfa.recovery.regenerated', ['result' => 'success']);
            $this->connection->commit();
        } catch (\Throwable $exception) {
            if ($this->connection->isTransactionActive()) {
                $this->connection->rollBack();
            }
            throw $exception;
        }

        return $codes;
    }

    public function consumeRecoveryCode(string $accountId, string $code): bool
    {
        $this->assertEnabledFactor($accountId);
        if (!$this->rateLimiter->consume('admin_mfa_recovery', $accountId, 5, 900, 900)) {
            $this->audit->record($accountId, 'admin.mfa.recovery.rate_limited', ['factor' => 'recovery_code']);
            return false;
        }
        if (preg_match('/^[A-F0-9]{32}$/D', $code) !== 1) {
            return false;
        }

        $rows = $this->connection->fetchAllAssociative(
            'SELECT id, code_hash FROM fpa_admin_mfa_recovery_codes '
            . 'WHERE account_id = ? AND used_at IS NULL',
            [$accountId],
        );

        foreach ($rows as $row) {
            if (!password_verify($code, (string) $row['code_hash'])) {
                continue;
            }

            $consumed = $this->connection->executeStatement(
                'UPDATE fpa_admin_mfa_recovery_codes SET used_at = ? WHERE id = ? AND account_id = ? AND used_at IS NULL',
                [$this->utcNow(), $row['id'], $accountId],
            ) === 1;
            if ($consumed) {
                $this->audit->record($accountId, 'admin.mfa.recovery.consumed', ['result' => 'success']);
            }

            return $consumed;
        }

        return false;
    }

    private function assertEnabledFactor(string $accountId): void
    {
        $this->assertActiveAdministrator($accountId);
        $factor = $this->factor($accountId);
        if ($factor === null || $factor['enabled_at'] === null) {
            throw new RuntimeException('Le facteur TOTP n’est pas activé.');
        }
    }

    private function assertActiveAdministrator(string $accountId): void
    {
        $account = $this->connection->fetchAssociative(
            'SELECT account_type, status FROM fpa_identity_accounts WHERE id = ?',
            [$accountId],
        );
        if (!is_array($account)
            || $account['account_type'] !== 'ADMINISTRATOR'
            || $account['status'] !== 'ACTIVE'
        ) {
            throw new RuntimeException('Compte administrateur actif requis.');
        }
    }

    /** @return array<string, mixed>|null */
    private function factor(string $accountId): ?array
    {
        $factor = $this->connection->fetchAssociative(
            'SELECT secret_ciphertext, enabled_at, last_accepted_step '
            . 'FROM fpa_admin_mfa_factors WHERE account_id = ?',
            [$accountId],
        );

        return $factor === false ? null : $factor;
    }

    private function matchingStep(string $secret, string $code): ?int
    {
        if (preg_match('/^[0-9]{6}$/D', $code) !== 1) {
            return null;
        }

        $currentStep = intdiv(time(), self::TOTP_PERIOD);
        $matched = null;
        for ($offset = -1; $offset <= 1; ++$offset) {
            $step = $currentStep + $offset;
            if ($step >= 0 && hash_equals($this->totp($secret, $step), $code)) {
                $matched = $step;
            }
        }

        return $matched;
    }

    private function totp(string $secret, int $step): string
    {
        $key = $this->base32Decode($secret);
        $counter = pack('N2', intdiv($step, 0x100000000), $step % 0x100000000);
        $hash = hash_hmac('sha1', $counter, $key, true);
        $offset = ord($hash[19]) & 0x0f;
        $binary = ((ord($hash[$offset]) & 0x7f) << 24)
            | ((ord($hash[$offset + 1]) & 0xff) << 16)
            | ((ord($hash[$offset + 2]) & 0xff) << 8)
            | (ord($hash[$offset + 3]) & 0xff);

        return str_pad((string) ($binary % (10 ** self::TOTP_DIGITS)), self::TOTP_DIGITS, '0', STR_PAD_LEFT);
    }

    private function encrypt(string $secret): string
    {
        $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        $ciphertext = sodium_crypto_secretbox($secret, $nonce, $this->encryptionKeyBytes());

        return base64_encode($nonce . $ciphertext);
    }

    private function decrypt(string $payload): string
    {
        $decoded = base64_decode($payload, true);
        if (!is_string($decoded) || strlen($decoded) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES) {
            throw new RuntimeException('Secret MFA chiffré invalide.');
        }

        $nonce = substr($decoded, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        $ciphertext = substr($decoded, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        $plaintext = sodium_crypto_secretbox_open($ciphertext, $nonce, $this->encryptionKeyBytes());
        if (!is_string($plaintext)) {
            throw new RuntimeException('Impossible de déchiffrer le secret MFA : clé incorrecte ou données altérées.');
        }

        return $plaintext;
    }

    private function encryptionKeyBytes(): string
    {
        if (!function_exists('sodium_crypto_secretbox')) {
            throw new RuntimeException('L’extension PHP sodium est obligatoire pour le MFA.');
        }

        $key = base64_decode($this->encryptionKey, true);
        if (!is_string($key) || strlen($key) !== SODIUM_CRYPTO_SECRETBOX_KEYBYTES) {
            throw new RuntimeException('ADMIN_MFA_ENCRYPTION_KEY doit être un Base64 de 32 octets aléatoires.');
        }

        return $key;
    }

    private function base32Encode(string $value): string
    {
        $alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
        $bits = '';
        foreach (str_split($value) as $character) {
            $bits .= str_pad(decbin(ord($character)), 8, '0', STR_PAD_LEFT);
        }

        $encoded = '';
        foreach (str_split($bits, 5) as $chunk) {
            if (strlen($chunk) === 5) {
                $encoded .= $alphabet[bindec($chunk)];
            }
        }

        return $encoded;
    }

    private function base32Decode(string $value): string
    {
        $alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
        $bits = '';
        foreach (str_split(rtrim($value, '=')) as $character) {
            $position = strpos($alphabet, $character);
            if ($position === false) {
                throw new RuntimeException('Secret TOTP Base32 invalide.');
            }
            $bits .= str_pad(decbin($position), 5, '0', STR_PAD_LEFT);
        }

        $decoded = '';
        foreach (str_split($bits, 8) as $chunk) {
            if (strlen($chunk) === 8) {
                $decoded .= chr(bindec($chunk));
            }
        }

        return $decoded;
    }

    private function utcNow(): string
    {
        return (new DateTimeImmutable('now', new DateTimeZone('UTC')))->format(DATE_ATOM);
    }
}
