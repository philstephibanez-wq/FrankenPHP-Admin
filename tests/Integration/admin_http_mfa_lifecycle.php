<?php

declare(strict_types=1);

use App\Command\SetupIdentityCommand;
use App\Command\SetupMailingCommand;
use App\Identity\Provider\ExternalIdentity;
use App\Security\AdministratorMfaService;
use App\Security\AdministratorUser;
use App\Service\IdentityAccountStore;
use Doctrine\DBAL\Connection;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\NullOutput;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\Component\Security\Http\Authenticator\Token\PostAuthenticationToken;

require dirname(__DIR__, 2) . '/vendor/autoload.php';

$environment = [
    'APP_ENV' => 'test',
    'APP_DEBUG' => '1',
    'APP_SECRET' => 'admin-http-mfa-test-secret',
    'DEFAULT_URI' => 'https://identity.example.test',
    'DATABASE_URL' => 'sqlite:///:memory:',
    'MAILER_DSN' => 'null://null',
    'MAILER_FROM_ADDRESS' => 'noreply@example.test',
    'MAILER_FROM_NAME' => 'FrankenPHP Admin Tests',
    'MESSENGER_TRANSPORT_DSN' => 'sync://',
    'MAILER_TRANSPORT' => 'main',
    'MAILER_GMAIL_DSN' => 'null://null',
    'PERSONAL_OIDC_BASE_URL' => 'https://identity.example.test',
    'GOOGLE_OIDC_CLIENT_ID' => 'google-oidc-test-client',
    'GOOGLE_OIDC_CLIENT_SECRET' => 'google-oidc-test-client-secret-only-for-tests',
    'ADMIN_MFA_ENCRYPTION_KEY' => 'AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA=',
];

foreach ($environment as $name => $value) {
    $_SERVER[$name] = $value;
    $_ENV[$name] = $value;
    putenv($name . '=' . $value);
}

$kernel = new App\Kernel('test', true);
$kernel->boot();

try {
    $container = $kernel->getContainer()->get('test.service_container');
    $connection = $container->get('doctrine.dbal.default_connection');
    $setup = new SetupIdentityCommand($connection);
    if ($setup->run(new ArrayInput([]), new NullOutput()) !== 0) {
        throw new RuntimeException('Initialisation du schéma Identity/MFA impossible.');
    }
    (new SetupMailingCommand($connection))->run(new ArrayInput([]), new NullOutput());

    $accountId = (new IdentityAccountStore($connection))->createAccount(
        App\Identity\IdentityAccountType::ADMINISTRATOR,
        App\Identity\IdentityAccountStatus::ACTIVE,
        'admin@example.test',
        true,
        'HTTP MFA Test',
    );
    (new IdentityAccountStore($connection))->linkProvider(
        $accountId,
        new ExternalIdentity('google', 'google-http-mfa-subject', 'admin@example.test', true),
    );

    $emailCodes = $container->get(App\Service\EmailCodeService::class);
    $mfaCode = $emailCodes->issue('mfa', $accountId, 'admin@example.test', 'double authentification');
    if (preg_match('/^[0-9]{6}$/D', $mfaCode) !== 1) {
        throw new RuntimeException('Code MFA de test mal formé.');
    }

    $session = new Session(new MockArraySessionStorage());
    $session->start();
    $preMfaUser = new AdministratorUser(
        $accountId,
        'admin@example.test',
        'HTTP MFA Test',
        'google-http-mfa-subject',
    );
    $session->set('_security_main', serialize(new PostAuthenticationToken(
        $preMfaUser,
        'main',
        $preMfaUser->getRoles(),
    )));
    $initialSessionId = $session->getId();

    $httpRequest = static function (string $method, string $path, array $parameters = []) use ($kernel, $session): Response {
        $request = Request::create($path, $method, $parameters, [], [], [
            'HTTP_HOST' => 'identity.example.test',
            'HTTPS' => 'on',
            'SERVER_PORT' => '443',
            'REMOTE_ADDR' => '127.0.0.1',
        ]);
        $request->setSession($session);
        $request->cookies->set($session->getName(), $session->getId());
        $response = $kernel->handle($request);
        $kernel->terminate($request, $response);

        return $response;
    };

    $challenge = $httpRequest('GET', '/admin/mfa/challenge');
    if ($challenge->getStatusCode() !== Response::HTTP_OK
        || !str_contains((string) $challenge->headers->get('Cache-Control'), 'no-store')
    ) {
        throw new RuntimeException(sprintf(
            'Le principal pré-MFA doit accéder au challenge sans cache (HTTP %d).',
            $challenge->getStatusCode(),
        ));
    }
    if (preg_match('/name="_token" value="([^"]+)"/', $challenge->getContent() ?? '', $matches) !== 1) {
        throw new RuntimeException('Jeton CSRF du challenge absent de la réponse HTTP.');
    }
    $csrfToken = html_entity_decode($matches[1], ENT_QUOTES | ENT_HTML5);

    $invalidCsrf = $httpRequest('POST', '/admin/mfa/challenge', [
        '_token' => 'invalid-csrf-token',
        'code' => '000000',
    ]);
    if ($invalidCsrf->getStatusCode() !== Response::HTTP_FORBIDDEN) {
        throw new RuntimeException(sprintf(
            'Un challenge MFA sans CSRF valide doit être refusé (HTTP %d).',
            $invalidCsrf->getStatusCode(),
        ));
    }

    $wrongCode = $mfaCode === '000000' ? '000001' : '000000';
    $rejected = $httpRequest('POST', '/admin/mfa/challenge', [
        '_token' => $csrfToken,
        'code' => $wrongCode,
    ]);
    if ($rejected->getStatusCode() !== Response::HTTP_UNAUTHORIZED) {
        throw new RuntimeException(sprintf(
            'Un mauvais code MFA doit être refusé (HTTP %d).',
            $rejected->getStatusCode(),
        ));
    }

    $resendLimited = $httpRequest('POST', '/admin/mfa/resend-code', [
        '_csrf_token' => 'invalid',
    ]);
    if ($resendLimited->getStatusCode() !== Response::HTTP_FORBIDDEN) {
        throw new RuntimeException(sprintf(
            'Un renvoi de code sans CSRF valide doit être refusé (HTTP %d).',
            $resendLimited->getStatusCode(),
        ));
    }

    $verified = $httpRequest('POST', '/admin/mfa/challenge', [
        '_token' => $csrfToken,
        'code' => $mfaCode,
    ]);
    if ($verified->getStatusCode() !== Response::HTTP_FOUND
        || $verified->headers->get('Location') !== '/admin'
    ) {
        throw new RuntimeException(sprintf(
            'La validation du code e-mail doit élever la session puis rediriger vers le dashboard (HTTP %d).',
            $verified->getStatusCode(),
        ));
    }
    if ($session->getId() === $initialSessionId) {
        throw new RuntimeException('La session doit être renouvelée après validation MFA.');
    }

    $storedToken = unserialize((string) $session->get('_security_main'), ['allowed_classes' => true]);
    if (!$storedToken instanceof PostAuthenticationToken
        || !in_array('ROLE_ADMIN', $storedToken->getRoleNames(), true)
        || !$storedToken->getUser() instanceof AdministratorUser
        || !$storedToken->getUser()->isMfaAuthenticated()
    ) {
        throw new RuntimeException('La session persistée doit contenir le principal ROLE_ADMIN après MFA.');
    }

    $postMfaChallenge = $httpRequest('GET', '/admin/mfa/challenge');
    if ($postMfaChallenge->getStatusCode() !== Response::HTTP_FOUND
        || $postMfaChallenge->headers->get('Location') !== '/admin'
    ) {
        throw new RuntimeException('Une session MFA élevée doit quitter le challenge.');
    }

    $expiredUser = new AdministratorUser(
        $accountId,
        'admin@example.test',
        'HTTP MFA Test',
        'google-http-mfa-subject',
        time() - 28_801,
    );
    $session->set('_security_main', serialize(new PostAuthenticationToken(
        $expiredUser,
        'main',
        $expiredUser->getRoles(),
    )));
    $expiredChallenge = $httpRequest('GET', '/admin/mfa/challenge');
    if ($expiredChallenge->getStatusCode() !== Response::HTTP_OK) {
        throw new RuntimeException(sprintf(
            'Une élévation MFA expirée doit revenir au challenge (HTTP %d).',
            $expiredChallenge->getStatusCode(),
        ));
    }

    fwrite(STDOUT, "Tests HTTP MFA administrateur réussis : session pré-MFA, CSRF, validation par code e-mail, rotation de session, élévation et expiration. L’échange OIDC externe n’est pas simulé.\n");
} finally {
    $kernel->shutdown();
}

/**
 * Generate an RFC 6238 test code for a Base32 secret and counter step.
 */
function thisTotp(string $secret, int $step): string
{
    $alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
    $bits = '';
    foreach (str_split($secret) as $character) {
        $position = strpos($alphabet, $character);
        if ($position === false) {
            throw new RuntimeException('Secret Base32 de test invalide.');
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
