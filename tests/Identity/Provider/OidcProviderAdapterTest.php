<?php

declare(strict_types=1);

namespace App\Tests\Identity\Provider;

use App\Identity\Provider\OidcProviderAdapter;
use App\Identity\Provider\OidcProviderConfiguration;
use App\Identity\Provider\ProviderProtocol;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class OidcProviderAdapterTest extends TestCase
{
    private const ISSUER = 'https://identity.example.test';
    private const CLIENT_ID = 'fpa-test-client';
    private const NONCE = 'nonce-value-012345678901234567890123';
    private const VERIFIER = 'verifier-value-0123456789012345678901234567890123456789';

    private \OpenSSLAsymmetricKey $privateKey;
    private array $jwk;

    protected function setUp(): void
    {
        if (!function_exists('openssl_pkey_new')) {
            self::markTestSkipped('OpenSSL extension is required.');
        }

        $key = openssl_pkey_new([
            'private_key_type' => OPENSSL_KEYTYPE_RSA,
            'private_key_bits' => 2048,
        ]);
        self::assertNotFalse($key);

        $details = openssl_pkey_get_details($key);
        self::assertIsArray($details);
        self::assertIsArray($details['rsa'] ?? null);

        $this->privateKey = $key;
        $this->jwk = [
            'kty' => 'RSA',
            'use' => 'sig',
            'alg' => 'RS256',
            'kid' => 'test-key-1',
            'n' => $this->base64UrlEncode($details['rsa']['n']),
            'e' => $this->base64UrlEncode($details['rsa']['e']),
        ];
    }

    public function testExposesAuthorizationCodePkceUrl(): void
    {
        $adapter = $this->createAdapter([
            $this->jsonResponse($this->discovery()),
        ]);

        $challenge = $this->base64UrlEncode(hash('sha256', self::VERIFIER, true));
        $url = $adapter->authorizationUrl(
            str_repeat('s', 32),
            'https://app.example.test/auth/callback',
            $challenge,
            self::NONCE,
        );

        self::assertStringStartsWith('https://identity.example.test/authorize?', $url);
        self::assertStringContainsString('response_type=code', $url);
        self::assertStringContainsString('code_challenge_method=S256', $url);
        self::assertStringContainsString('nonce=' . rawurlencode(self::NONCE), $url);
        self::assertSame(ProviderProtocol::OPENID_CONNECT, $adapter->protocol());
    }

    public function testResolvesIdentityOnlyAfterSignatureAndClaimsValidation(): void
    {
        $claims = $this->validClaims();
        $token = $this->signedToken($claims);
        $adapter = $this->createAdapter([
            $this->jsonResponse($this->discovery()),
            $this->jsonResponse(['token_type' => 'Bearer', 'expires_in' => 3600, 'id_token' => $token]),
            $this->jsonResponse(['keys' => [$this->jwk]]),
        ]);

        $identity = $adapter->resolveIdentity(
            'authorization-code',
            'https://app.example.test/auth/callback',
            self::VERIFIER,
            self::NONCE,
        );

        self::assertSame('google', $identity->providerIdentifier);
        self::assertSame('provider-subject-123', $identity->subject);
        self::assertSame('person@example.test', $identity->email);
        self::assertTrue($identity->emailVerified);
        self::assertSame('Example Person', $identity->displayName);
        self::assertSame('https://images.example.test/avatar.png', $identity->avatarUrl);
    }

    public function testRejectsAnInvalidSignature(): void
    {
        $otherKey = openssl_pkey_new([
            'private_key_type' => OPENSSL_KEYTYPE_RSA,
            'private_key_bits' => 2048,
        ]);
        self::assertNotFalse($otherKey);

        $adapter = $this->createAdapter([
            $this->jsonResponse($this->discovery()),
            $this->jsonResponse([
                'id_token' => $this->signedToken($this->validClaims(), $otherKey),
            ]),
            $this->jsonResponse(['keys' => [$this->jwk]]),
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Signature de l’ID Token OIDC invalide');

        $adapter->resolveIdentity(
            'authorization-code',
            'https://app.example.test/auth/callback',
            self::VERIFIER,
            self::NONCE,
        );
    }

    public function testRejectsAnIssuerMismatch(): void
    {
        $claims = $this->validClaims();
        $claims['iss'] = 'https://attacker.example.test';

        $adapter = $this->createAdapter([
            $this->jsonResponse($this->discovery()),
            $this->jsonResponse(['id_token' => $this->signedToken($claims)]),
            $this->jsonResponse(['keys' => [$this->jwk]]),
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Claims obligatoires');

        $adapter->resolveIdentity(
            'authorization-code',
            'https://app.example.test/auth/callback',
            self::VERIFIER,
            self::NONCE,
        );
    }

    public function testRejectsAnAudienceMismatch(): void
    {
        $claims = $this->validClaims();
        $claims['aud'] = 'another-client';

        $adapter = $this->createAdapter([
            $this->jsonResponse($this->discovery()),
            $this->jsonResponse(['id_token' => $this->signedToken($claims)]),
            $this->jsonResponse(['keys' => [$this->jwk]]),
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Claims obligatoires');

        $adapter->resolveIdentity(
            'authorization-code',
            'https://app.example.test/auth/callback',
            self::VERIFIER,
            self::NONCE,
        );
    }

    public function testRejectsANonceMismatch(): void
    {
        $claims = $this->validClaims();
        $claims['nonce'] = 'different-nonce-value-012345678901';

        $adapter = $this->createAdapter([
            $this->jsonResponse($this->discovery()),
            $this->jsonResponse(['id_token' => $this->signedToken($claims)]),
            $this->jsonResponse(['keys' => [$this->jwk]]),
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Claims obligatoires');

        $adapter->resolveIdentity(
            'authorization-code',
            'https://app.example.test/auth/callback',
            self::VERIFIER,
            self::NONCE,
        );
    }

    public function testRejectsAnExpiredIdToken(): void
    {
        $claims = $this->validClaims();
        $claims['exp'] = time() - 600;

        $adapter = $this->createAdapter([
            $this->jsonResponse($this->discovery()),
            $this->jsonResponse(['id_token' => $this->signedToken($claims)]),
            $this->jsonResponse(['keys' => [$this->jwk]]),
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Claims obligatoires');

        $adapter->resolveIdentity(
            'authorization-code',
            'https://app.example.test/auth/callback',
            self::VERIFIER,
            self::NONCE,
        );
    }

    public function testRejectsAnUnknownSigningKey(): void
    {
        $adapter = $this->createAdapter([
            $this->jsonResponse($this->discovery()),
            $this->jsonResponse(['id_token' => $this->signedToken($this->validClaims())]),
            $this->jsonResponse(['keys' => []]),
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('clé RSA de signature');

        $adapter->resolveIdentity(
            'authorization-code',
            'https://app.example.test/auth/callback',
            self::VERIFIER,
            self::NONCE,
        );
    }

    public function testRejectsAnIssuerMismatchInDiscoveryMetadata(): void
    {
        $discovery = $this->discovery();
        $discovery['issuer'] = 'https://other.example.test';

        $adapter = $this->createAdapter([
            $this->jsonResponse($discovery),
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Issuer de découverte');

        $adapter->authorizationUrl(
            str_repeat('s', 32),
            'https://app.example.test/auth/callback',
            $this->base64UrlEncode(hash('sha256', self::VERIFIER, true)),
            self::NONCE,
        );
    }

    private function createAdapter(array $responses): OidcProviderAdapter
    {
        return new OidcProviderAdapter(
            new OidcProviderConfiguration(
                identifier: 'google',
                issuer: self::ISSUER,
                clientId: self::CLIENT_ID,
                clientSecret: 'test-client-secret',
            ),
            new MockHttpClient($responses),
        );
    }

    private function jsonResponse(array $data): MockResponse
    {
        return new MockResponse(
            json_encode($data, JSON_THROW_ON_ERROR),
            ['http_code' => 200],
        );
    }

    private function discovery(): array
    {
        return [
            'issuer' => self::ISSUER,
            'authorization_endpoint' => self::ISSUER . '/authorize',
            'token_endpoint' => self::ISSUER . '/token',
            'jwks_uri' => self::ISSUER . '/jwks',
            'id_token_signing_alg_values_supported' => ['RS256'],
        ];
    }

    private function validClaims(): array
    {
        $now = time();

        return [
            'iss' => self::ISSUER,
            'sub' => 'provider-subject-123',
            'aud' => self::CLIENT_ID,
            'exp' => $now + 600,
            'iat' => $now,
            'nonce' => self::NONCE,
            'email' => 'person@example.test',
            'email_verified' => true,
            'name' => 'Example Person',
            'picture' => 'https://images.example.test/avatar.png',
        ];
    }

    private function signedToken(array $claims, ?\OpenSSLAsymmetricKey $signingKey = null): string
    {
        $header = ['alg' => 'RS256', 'typ' => 'JWT', 'kid' => 'test-key-1'];
        $input = $this->base64UrlEncode(json_encode($header, JSON_THROW_ON_ERROR))
            . '.'
            . $this->base64UrlEncode(json_encode($claims, JSON_THROW_ON_ERROR));

        $signature = '';
        $signed = openssl_sign($input, $signature, $signingKey ?? $this->privateKey, OPENSSL_ALGO_SHA256);
        self::assertTrue($signed);

        return $input . '.' . $this->base64UrlEncode($signature);
    }

    private function base64UrlEncode(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }
}
