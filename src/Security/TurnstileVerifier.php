<?php

declare(strict_types=1);

namespace App\Security;

use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Throwable;

final class TurnstileVerifier
{
    private const VERIFY_URL = 'https://challenges.cloudflare.com/turnstile/v0/siteverify';

    public function __construct(
        private readonly HttpClientInterface $httpClient,
        private readonly string $secretKey,
        private readonly string $expectedHostname,
        private readonly bool $enabled,
    ) {
    }

    public function isEnabled(): bool
    {
        return $this->enabled;
    }

    public function verify(string $token, string $expectedAction, ?string $remoteIp = null): TurnstileVerificationResult
    {
        if (!$this->enabled) {
            return TurnstileVerificationResult::rejected('disabled');
        }

        if ($this->secretKey === '' || $this->expectedHostname === '') {
            return TurnstileVerificationResult::rejected('configuration');
        }

        $token = trim($token);
        if ($token === '' || strlen($token) > 2048 || $expectedAction === '') {
            return TurnstileVerificationResult::rejected('invalid_input');
        }

        $payload = [
            'secret' => $this->secretKey,
            'response' => $token,
        ];
        if ($remoteIp !== null && filter_var($remoteIp, FILTER_VALIDATE_IP) !== false) {
            $payload['remoteip'] = $remoteIp;
        }

        try {
            $response = $this->httpClient->request('POST', self::VERIFY_URL, [
                'body' => $payload,
                'timeout' => 5.0,
            ]);
            $statusCode = $response->getStatusCode();
            if ($statusCode !== 200) {
                return TurnstileVerificationResult::rejected('upstream_status');
            }

            $data = $response->toArray(false);
        } catch (Throwable) {
            return TurnstileVerificationResult::rejected('upstream_error');
        }

        if (($data['success'] ?? false) !== true) {
            return TurnstileVerificationResult::rejected('challenge_failed');
        }

        if (!is_string($data['hostname'] ?? null)
            || !hash_equals(strtolower($this->expectedHostname), strtolower($data['hostname']))) {
            return TurnstileVerificationResult::rejected('hostname_mismatch');
        }

        if (!is_string($data['action'] ?? null)
            || !hash_equals($expectedAction, $data['action'])) {
            return TurnstileVerificationResult::rejected('action_mismatch');
        }

        return TurnstileVerificationResult::accepted();
    }
}
