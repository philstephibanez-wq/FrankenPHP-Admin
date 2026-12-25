<?php

declare(strict_types=1);

namespace App\Identity\Provider;

use JsonException;
use RuntimeException;
use App\\Identity\\Provider\\TokenEndpointAuthenticationMethod;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Throwable;

final readonly class OidcProviderAdapter implements ExternalIdentityProviderInterface
{
    public function __construct(
        private OidcProviderConfiguration $configuration,
        private HttpClientInterface $httpClient,
    ) {
    }

    public function identifier(): string
    {
        return $this->configuration->identifier;
    }

    public function protocol(): ProviderProtocol
    {
        return ProviderProtocol::OPENID_CONNECT;
    }

    public function authorizationUrl(
        string $state,
        string $redirectUri,
        string $codeChallenge,
        ?string $nonce = null,
    ): string {
        $this->assertOpaqueValue($state, 'state');
        $this->assertOpaqueValue($nonce ?? '', 'nonce');
        $this->assertCodeChallenge($codeChallenge);
        $this->assertRedirectUri($redirectUri);

        $metadata = $this->discover();
        $parameters = [
            'client_id' => $this->configuration->clientId,
            'redirect_uri' => $redirectUri,
            'response_type' => 'code',
            'scope' => implode(' ', $this->configuration->scopes),
            'state' => $state,
            'nonce' => $nonce,
            'code_challenge' => $codeChallenge,
            'code_challenge_method' => 'S256',
        ];

        return $metadata['authorization_endpoint']
            . (str_contains($metadata['authorization_endpoint'], '?') ? '&' : '?')
            . http_build_query($parameters, '', '&', PHP_QUERY_RFC3986);
    }

    public function resolveIdentity(
        string $authorizationCode,
        string $redirectUri,
        string $codeVerifier,
        ?string $nonce = null,
    ): ExternalIdentity {
        if ($authorizationCode === '' || strlen($authorizationCode) > 2048) {
            throw new RuntimeException('Code d’autorisation OIDC invalide.');
        }

        $this->assertRedirectUri($redirectUri);
        $this->assertCodeVerifier($codeVerifier);
        $this->assertOpaqueValue($nonce ?? '', 'nonce');

        $metadata = $this->discover();
        $tokenParameters = [
            'grant_type' => 'authorization_code',
            'code' => $authorizationCode,
            'redirect_uri' => $redirectUri,
            'code_verifier' => $codeVerifier,
        ];
        $tokenOptions = [
            'headers' => ['Content-Type' => 'application/x-www-form-urlencoded'],
        ];

        if ($this->configuration->tokenAuthenticationMethod === TokenEndpointAuthenticationMethod::CLIENT_SECRET_BASIC) {
            $tokenOptions['auth_basic'] = [
                $this->configuration->clientId,
                $this->configuration->clientSecret,
            ];
        } else {
            $tokenParameters['client_id'] = $this->configuration->clientId;
            $tokenParameters['client_secret'] = $this->configuration->clientSecret;
        }
        $tokenOptions['body'] = $tokenParameters;

        $response = $this->requestJson('POST', $metadata['token_endpoint'], $tokenOptions);

        $idToken = $response['id_token'] ?? null;
        if (!is_string($idToken) || $idToken === '') {
            throw new RuntimeException('Le fournisseur OIDC n’a pas retourné d’ID Token.');
        }

        $claims = $this->verifyIdToken($idToken, $metadata, $nonce ?? '');

        $subject = $claims['sub'] ?? null;
        if (!is_string($subject) || $subject === '' || strlen($subject) > 255) {
            throw new RuntimeException('Le sujet de l’ID Token OIDC est invalide.');
        }

        $email = $claims['email'] ?? null;
        if ($email !== null && !is_string($email)) {
            throw new RuntimeException('Claim email OIDC invalide.');
        }

        $emailVerified = ($claims['email_verified'] ?? false) === true;
        $displayName = $claims['name'] ?? null;
        if ($displayName !== null && !is_string($displayName)) {
            throw new RuntimeException('Claim name OIDC invalide.');
        }

        $avatarUrl = $claims['picture'] ?? null;
        if ($avatarUrl !== null && !is_string($avatarUrl)) {
            throw new RuntimeException('Claim picture OIDC invalide.');
        }

        return new ExternalIdentity(
            providerIdentifier: $this->configuration->identifier,
            subject: $subject,
            email: $email,
            emailVerified: $emailVerified,
            displayName: $displayName,
            avatarUrl: $avatarUrl,
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function discover(): array
    {
        $discoveryUrl = rtrim($this->configuration->issuer, '/') . '/.well-known/openid-configuration';
        $metadata = $this->requestJson('GET', $discoveryUrl);

        if (($metadata['issuer'] ?? null) !== $this->configuration->issuer) {
            throw new RuntimeException('Issuer de découverte OIDC différent de celui configuré.');
        }

        foreach (['authorization_endpoint', 'token_endpoint', 'jwks_uri'] as $endpoint) {
            $value = $metadata[$endpoint] ?? null;
            if (!is_string($value) || !$this->isHttpsUrl($value)) {
                throw new RuntimeException(sprintf('Endpoint OIDC %s absent ou non HTTPS.', $endpoint));
            }
        }

        $algorithms = $metadata['id_token_signing_alg_values_supported'] ?? null;
        if (!is_array($algorithms) || !in_array('RS256', $algorithms, true)) {
            throw new RuntimeException('Le fournisseur OIDC ne déclare pas le support de RS256.');
        }

        return $metadata;
    }

    /**
     * @param array<string, mixed> $metadata
     * @return array<string, mixed>
     */
    private function verifyIdToken(string $token, array $metadata, string $expectedNonce): array
    {
        if (strlen($token) > 16384) {
            throw new RuntimeException('ID Token OIDC trop volumineux.');
        }

        $parts = explode('.', $token);
        if (count($parts) !== 3) {
            throw new RuntimeException('Format compact JWT invalide.');
        }

        $header = $this->decodeJsonSegment($parts[0]);
        $claims = $this->decodeJsonSegment($parts[1]);

        if (($header['alg'] ?? null) !== 'RS256' || !is_string($header['kid'] ?? null)) {
            throw new RuntimeException('Algorithme ou identifiant de clé JWT non autorisé.');
        }

        if (isset($header['crit']) || isset($header['jku']) || isset($header['x5u'])) {
            throw new RuntimeException('En-têtes JWT critiques ou références de clés distantes interdits.');
        }

        $jwks = $this->requestJson('GET', $metadata['jwks_uri']);
        $keys = $jwks['keys'] ?? null;
        if (!is_array($keys)) {
            throw new RuntimeException('JWKS OIDC invalide.');
        }

        $matchingKeys = [];
        foreach ($keys as $key) {
            if (
                is_array($key)
                && ($key['kid'] ?? null) === $header['kid']
                && ($key['kty'] ?? null) === 'RSA'
                && (!isset($key['use']) || $key['use'] === 'sig')
                && (!isset($key['alg']) || $key['alg'] === 'RS256')
                && (!isset($key['key_ops']) || (is_array($key['key_ops']) && in_array('verify', $key['key_ops'], true)))
            ) {
                $matchingKeys[] = $key;
            }
        }

        if (count($matchingKeys) !== 1) {
            throw new RuntimeException('La clé RSA de signature correspondant au kid est absente ou ambiguë.');
        }

        $publicKey = $this->rsaJwkToPem($matchingKeys[0]);
        $signature = $this->base64UrlDecode($parts[2]);
        if (!function_exists('openssl_verify')) {
            throw new RuntimeException('L’extension PHP OpenSSL est obligatoire pour valider les ID Tokens.');
        }

        $verified = openssl_verify(
            $parts[0] . '.' . $parts[1],
            $signature,
            $publicKey,
            OPENSSL_ALGO_SHA256,
        );

        if ($verified !== 1) {
            throw new RuntimeException('Signature de l’ID Token OIDC invalide.');
        }

        $now = time();
        $skew = $this->configuration->clockSkewSeconds;
        $issuer = $metadata['issuer'];
        $audience = $claims['aud'] ?? null;
        $audiences = is_string($audience) ? [$audience] : $audience;

        if (
            ($claims['iss'] ?? null) !== $issuer
            || !is_array($audiences)
            || !in_array($this->configuration->clientId, $audiences, true)
            || !is_string($claims['sub'] ?? null)
            || !is_int($claims['exp'] ?? null)
            || !is_int($claims['iat'] ?? null)
            || $claims['exp'] < ($now - $skew)
            || $claims['iat'] > ($now + $skew)
            || !is_string($claims['nonce'] ?? null)
            || !hash_equals($expectedNonce, $claims['nonce'])
        ) {
            throw new RuntimeException('Claims obligatoires de l’ID Token OIDC invalides.');
        }

        if (
            (count($audiences) > 1 && ($claims['azp'] ?? null) !== $this->configuration->clientId)
            || (isset($claims['azp']) && $claims['azp'] !== $this->configuration->clientId)
        ) {
            throw new RuntimeException('Claim azp absent ou invalide pour cet ID Token.');
        }

        if (isset($claims['nbf']) && (!is_int($claims['nbf']) || $claims['nbf'] > ($now + $skew))) {
            throw new RuntimeException('Claim nbf de l’ID Token OIDC invalide.');
        }

        return $claims;
    }

    /**
     * @return array<string, mixed>
     */
    private function requestJson(string $method, string $url, array $options = []): array
    {
        if (!$this->isHttpsUrl($url)) {
            throw new RuntimeException('Les communications avec un fournisseur OIDC exigent HTTPS.');
        }

        try {
            $response = $this->httpClient->request($method, $url, $options + [
                'timeout' => 8,
                'max_duration' => 12,
                'max_redirects' => 0,
            ]);
            $status = $response->getStatusCode();
            if ($status < 200 || $status >= 300) {
                throw new RuntimeException(sprintf('Réponse HTTP %d du fournisseur OIDC.', $status));
            }

            $data = $response->toArray(false);
        } catch (Throwable $exception) {
            if ($exception instanceof RuntimeException) {
                throw $exception;
            }

            throw new RuntimeException('Échec de communication avec le fournisseur OIDC.', 0, $exception);
        }

        if (!is_array($data)) {
            throw new RuntimeException('Réponse JSON OIDC invalide.');
        }

        return $data;
    }

    /**
     * @return array<string, mixed>
     */
    private function decodeJsonSegment(string $segment): array
    {
        try {
            $decoded = json_decode($this->base64UrlDecode($segment), true, 32, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new RuntimeException('Segment JSON du JWT invalide.', 0, $exception);
        }

        if (!is_array($decoded)) {
            throw new RuntimeException('Segment JSON du JWT invalide.');
        }

        return $decoded;
    }

    private function rsaJwkToPem(array $jwk): string
    {
        if (!is_string($jwk['n'] ?? null) || !is_string($jwk['e'] ?? null)) {
            throw new RuntimeException('Paramètres de clé RSA OIDC absents.');
        }

        $modulus = $this->base64UrlDecode($jwk['n']);
        $exponent = $this->base64UrlDecode($jwk['e']);

        if (strlen($modulus) < 256 || strlen($modulus) > 1024 || $exponent === '') {
            throw new RuntimeException('Paramètres de clé RSA OIDC invalides.');
        }

        $rsaPublicKey = $this->derSequence(
            $this->derInteger($modulus) . $this->derInteger($exponent),
        );
        $algorithmIdentifier = hex2bin('300d06092a864886f70d0101010500');
        if ($algorithmIdentifier === false) {
            throw new RuntimeException('Impossible de construire l’identifiant RSA.');
        }

        $subjectPublicKeyInfo = $this->derSequence(
            $algorithmIdentifier . "\x03" . $this->derLength(strlen($rsaPublicKey) + 1) . "\x00" . $rsaPublicKey,
        );

        return "-----BEGIN PUBLIC KEY-----\n"
            . chunk_split(base64_encode($subjectPublicKeyInfo), 64, "\n")
            . "-----END PUBLIC KEY-----\n";
    }

    private function derInteger(string $value): string
    {
        $value = ltrim($value, "\x00");
        if ($value === '') {
            $value = "\x00";
        } elseif ((ord($value[0]) & 0x80) !== 0) {
            $value = "\x00" . $value;
        }

        return "\x02" . $this->derLength(strlen($value)) . $value;
    }

    private function derSequence(string $value): string
    {
        return "\x30" . $this->derLength(strlen($value)) . $value;
    }

    private function derLength(int $length): string
    {
        if ($length < 0x80) {
            return chr($length);
        }

        $encoded = ltrim(pack('N', $length), "\x00");

        return chr(0x80 | strlen($encoded)) . $encoded;
    }

    private function base64UrlDecode(string $value): string
    {
        if ($value === '' || preg_match('/^[A-Za-z0-9_-]+$/D', $value) !== 1) {
            throw new RuntimeException('Encodage base64url invalide.');
        }

        $decoded = base64_decode(strtr($value, '-_', '+/') . str_repeat('=', (4 - strlen($value) % 4) % 4), true);
        if ($decoded === false) {
            throw new RuntimeException('Encodage base64url invalide.');
        }

        return $decoded;
    }

    private function assertOpaqueValue(string $value, string $name): void
    {
        if (strlen($value) < 32 || strlen($value) > 512 || preg_match('/^[A-Za-z0-9._~-]+$/D', $value) !== 1) {
            throw new RuntimeException(sprintf('Valeur %s absente ou invalide.', $name));
        }
    }

    private function assertCodeChallenge(string $challenge): void
    {
        if (preg_match('/^[A-Za-z0-9_-]{43}$/D', $challenge) !== 1) {
            throw new RuntimeException('Code challenge PKCE S256 invalide.');
        }
    }

    private function assertCodeVerifier(string $verifier): void
    {
        if (preg_match('/^[A-Za-z0-9._~-]{43,128}$/D', $verifier) !== 1) {
            throw new RuntimeException('Code verifier PKCE invalide.');
        }
    }

    private function assertRedirectUri(string $redirectUri): void
    {
        $parts = parse_url($redirectUri);
        if (
            filter_var($redirectUri, FILTER_VALIDATE_URL) === false
            || !is_array($parts)
            || isset($parts['fragment'])
            || isset($parts['user'])
            || isset($parts['pass'])
            || !in_array(strtolower((string) ($parts['scheme'] ?? '')), ['https', 'http'], true)
            || (
                strtolower((string) ($parts['scheme'] ?? '')) === 'http'
                && !in_array(strtolower((string) ($parts['host'] ?? '')), ['localhost', '127.0.0.1', '[::1]'], true)
            )
        ) {
            throw new RuntimeException('Redirect URI OIDC invalide : HTTPS obligatoire hors boucle locale.');
        }
    }

    private function isHttpsUrl(string $url): bool
    {
        $parts = parse_url($url);

        return filter_var($url, FILTER_VALIDATE_URL) !== false
            && is_array($parts)
            && strtolower((string) ($parts['scheme'] ?? '')) === 'https'
            && isset($parts['host'])
            && !isset($parts['user'])
            && !isset($parts['pass'])
            && !isset($parts['fragment']);
    }
}
