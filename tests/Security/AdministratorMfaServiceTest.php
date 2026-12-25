<?php

declare(strict_types=1);

namespace App\Tests\Security;

use App\Security\AdministratorMfaService;
use App\Security\SecurityAuditLogger;
use App\Security\SecurityRateLimiter;
use Doctrine\DBAL\DriverManager;
use PHPUnit\Framework\TestCase;

final class AdministratorMfaServiceTest extends TestCase
{
    public function testTotpEnrollmentAndAntiReplayAndRecoveryCodeConsumption(): void
    {
        $connection = DriverManager::getConnection([
            'driver' => 'pdo_sqlite',
            'memory' => true,
        ]);
        $connection->executeStatement(
            'CREATE TABLE fpa_identity_accounts (id VARCHAR(32) PRIMARY KEY, account_type VARCHAR(24), status VARCHAR(16))',
        );
        $connection->executeStatement(
            'CREATE TABLE fpa_admin_mfa_factors (account_id VARCHAR(32) PRIMARY KEY, secret_ciphertext TEXT NOT NULL, enabled_at VARCHAR(40) NULL, last_accepted_step BIGINT NULL, created_at VARCHAR(40), updated_at VARCHAR(40))',
        );
        $connection->executeStatement(
            'CREATE TABLE fpa_security_rate_limits (bucket_key VARCHAR(64) PRIMARY KEY, scope VARCHAR(80), subject_hash VARCHAR(64), window_started_at INTEGER, attempt_count INTEGER, blocked_until INTEGER NULL, updated_at VARCHAR(40))',
        );
        $connection->executeStatement(
            'CREATE TABLE fpa_security_audit_events (id VARCHAR(32) PRIMARY KEY, actor_account_id VARCHAR(32) NULL, event_type VARCHAR(80), occurred_at VARCHAR(40), details_json TEXT)',
        );
        $connection->executeStatement(
            'CREATE TABLE fpa_admin_mfa_recovery_codes (id VARCHAR(32) PRIMARY KEY, account_id VARCHAR(32), code_hash VARCHAR(255), created_at VARCHAR(40), used_at VARCHAR(40) NULL)',
        );
        $accountId = str_repeat('a', 32);
        $connection->insert('fpa_identity_accounts', [
            'id' => $accountId,
            'account_type' => 'ADMINISTRATOR',
            'status' => 'ACTIVE',
        ]);
        $service = new AdministratorMfaService($connection, base64_encode(random_bytes(32)), new SecurityAuditLogger($connection), new SecurityRateLimiter($connection, 'test-application-secret'));

        $enrollment = $service->beginEnrollment($accountId);
        self::assertStringStartsWith('otpauth://totp/', $enrollment['otpauth_uri']);
        parse_str((string) parse_url($enrollment['otpauth_uri'], PHP_URL_QUERY), $query);
        $secret = (string) ($query['secret'] ?? '');
        self::assertNotSame('', $secret);

        $code = $this->totp($secret, intdiv(time(), 30));
        self::assertTrue($service->confirmEnrollment($accountId, $code));
        self::assertFalse($service->verifyCode($accountId, $code));

        $nextStep = intdiv(time(), 30) + 1;
        $nextCode = $this->totp($secret, $nextStep);
        self::assertTrue($service->verifyCode($accountId, $nextCode));
        self::assertFalse($service->verifyCode($accountId, $nextCode));

        $recoveryCodes = $service->regenerateRecoveryCodes($accountId);
        self::assertCount(10, $recoveryCodes);
        self::assertTrue($service->consumeRecoveryCode($accountId, $recoveryCodes[0]));
        self::assertFalse($service->consumeRecoveryCode($accountId, $recoveryCodes[0]));
        self::assertGreaterThanOrEqual(4, (int) $connection->fetchOne('SELECT COUNT(*) FROM fpa_security_audit_events'));
        $details = (string) $connection->fetchOne('SELECT details_json FROM fpa_security_audit_events LIMIT 1');
        self::assertStringNotContainsString($secret, $details);
    }

    public function testRateLimiterBlocksAttemptsAfterTheConfiguredThreshold(): void
    {
        $connection = DriverManager::getConnection([
            'driver' => 'pdo_sqlite',
            'memory' => true,
        ]);
        $connection->executeStatement(
            'CREATE TABLE fpa_security_rate_limits (bucket_key VARCHAR(64) PRIMARY KEY, scope VARCHAR(80), subject_hash VARCHAR(64), window_started_at INTEGER, attempt_count INTEGER, blocked_until INTEGER NULL, updated_at VARCHAR(40))',
        );
        $limiter = new SecurityRateLimiter($connection, 'test-application-secret');

        for ($attempt = 0; $attempt < 5; ++$attempt) {
            self::assertTrue($limiter->consume('admin_login', 'subject-1', 5, 300, 300));
        }

        self::assertFalse($limiter->consume('admin_login', 'subject-1', 5, 300, 300));
        self::assertTrue($limiter->consume('admin_login', 'subject-2', 5, 300, 300));
    }

    private function totp(string $secret, int $step): string
    {
        $alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
        $bits = '';
        foreach (str_split($secret) as $character) {
            $position = strpos($alphabet, $character);
            if ($position === false) {
                self::fail('Invalid Base32 test secret.');
            }
            $bits .= str_pad(decbin($position), 5, '0', STR_PAD_LEFT);
        }
        $key = '';
        foreach (str_split($bits, 8) as $chunk) {
            if (strlen($chunk) === 8) {
                $key .= chr(bindec($chunk));
            }
        }
        $counter = pack('N2', intdiv($step, 0x100000000), $step % 0x100000000);
        $hash = hash_hmac('sha1', $counter, $key, true);
        $offset = ord($hash[19]) & 0x0f;
        $binary = ((ord($hash[$offset]) & 0x7f) << 24)
            | ((ord($hash[$offset + 1]) & 0xff) << 16)
            | ((ord($hash[$offset + 2]) & 0xff) << 8)
            | (ord($hash[$offset + 3]) & 0xff);

        return str_pad((string) ($binary % 1_000_000), 6, '0', STR_PAD_LEFT);
    }
}
