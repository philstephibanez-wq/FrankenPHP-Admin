<?php

declare(strict_types=1);

use App\\Security\\TurnstileVerifier;
use Symfony\\Component\\HttpClient\\MockHttpClient;
use Symfony\\Component\\HttpClient\\Response\\MockResponse;

require dirname(__DIR__, 2) . '/vendor/autoload.php';

function assertTurnstile(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$capturedRequest = [];
$successClient = new MockHttpClient(static function (string $method, string $url, array $options) use (&$capturedRequest): MockResponse {
    $capturedRequest = ['method' => $method, 'url' => $url, 'options' => $options];

    return new MockResponse(json_encode([
        'success' => true,
        'hostname' => 'admin.logandplay.com',
        'action' => 'admin_login',
    ], JSON_THROW_ON_ERROR));
});

$verifier = new TurnstileVerifier($successClient, 'test-secret', 'admin.logandplay.com', true);
$validResult = $verifier->verify('test-token', 'admin_login', '192.0.2.10');
assertTurnstile($validResult->valid, 'Valid matching challenge must be accepted.');
assertTurnstile($capturedRequest['method'] === 'POST', 'Turnstile verification must use POST.');
assertTurnstile($capturedRequest['url'] === 'https://challenges.cloudflare.com/turnstile/v0/siteverify', 'Unexpected verification endpoint.');

$body = $capturedRequest['options']['body'] ?? null;
if (is_string($body)) {
    parse_str($body, $body);
}
assertTurnstile(is_array($body), 'Turnstile request body must be form data.');
assertTurnstile(($body['secret'] ?? null) === 'test-secret', 'Secret must be sent server-side.');
assertTurnstile(($body['response'] ?? null) === 'test-token', 'Challenge token must be forwarded.');
assertTurnstile(($body['remoteip'] ?? null) === '192.0.2.10', 'A valid remote IP must be forwarded.');

assertTurnstile(!$verifier->verify('', 'admin_login')->valid, 'Empty challenge must be rejected.');

$wrongHostname = new TurnstileVerifier(
    new MockHttpClient(static fn (): MockResponse => new MockResponse(json_encode([
        'success' => true, 'hostname' => 'evil.example', 'action' => 'admin_login',
    ], JSON_THROW_ON_ERROR))),
    'test-secret',
    'admin.logandplay.com',
    true,
);
assertTurnstile(!$wrongHostname->verify('token', 'admin_login')->valid, 'Hostname mismatch must be rejected.');

$wrongAction = new TurnstileVerifier(
    new MockHttpClient(static fn (): MockResponse => new MockResponse(json_encode([
        'success' => true, 'hostname' => 'admin.logandplay.com', 'action' => 'registration',
    ], JSON_THROW_ON_ERROR))),
    'test-secret',
    'admin.logandplay.com',
    true,
);
assertTurnstile(!$wrongAction->verify('token', 'admin_login')->valid, 'Action mismatch must be rejected.');

$unavailable = new TurnstileVerifier(
    new MockHttpClient(static fn (): MockResponse => new MockResponse('', ['http_code' => 503])),
    'test-secret',
    'admin.logandplay.com',
    true,
);
assertTurnstile(!$unavailable->verify('token', 'admin_login')->valid, 'Unavailable provider must fail closed.');

$disabled = new TurnstileVerifier($successClient, 'test-secret', 'admin.logandplay.com', false);
assertTurnstile(!$disabled->verify('test-token', 'admin_login')->valid, 'Disabled mode must never silently accept a challenge.');

echo "PASS: Cloudflare Turnstile verification contract\\n";
