<?php

declare(strict_types=1);

use App\Command\SetupIdentityCommand;
use App\Command\SetupMailingCommand;
use App\Kernel;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\NullOutput;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

require dirname(__DIR__, 2) . '/vendor/autoload.php';

$environment = [
    'APP_ENV' => 'test',
    'APP_DEBUG' => '1',
    'APP_SECRET' => 'admin-http-security-test-secret',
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

/**
 * Execute one isolated request through the real Symfony HTTP kernel.
 *
 * @param array<string, string> $parameters
 */
$httpRequest = static function (string $method, string $path, array $parameters = []): Response {
    $kernel = new Kernel('test', true);
    $kernel->boot();

    // BDD sqlite mémoire : schéma à chaque boot de kernel
    $testContainer = $kernel->getContainer()->get('test.service_container');
    $conn = $testContainer->get('doctrine.dbal.default_connection');
    (new SetupIdentityCommand($conn))->run(new ArrayInput([]), new NullOutput());
    (new SetupMailingCommand($conn))->run(new ArrayInput([]), new NullOutput());

    $server = [
        'HTTP_HOST' => 'identity.example.test',
        'HTTPS' => 'on',
        'SERVER_PORT' => '443',
        'REMOTE_ADDR' => '127.0.0.1',
    ];
    $request = Request::create($path, $method, $parameters, [], [], $server);

    try {
        $response = $kernel->handle($request);
        $kernel->terminate($request, $response);

        return $response;
    } finally {
        $kernel->shutdown();
    }
};

/**
 * @param list<int> $expected
 */
$expectStatus = static function (string $label, Response $response, array $expected): void {
    if (!in_array($response->getStatusCode(), $expected, true)) {
        throw new RuntimeException(sprintf(
            '%s : statut HTTP %d reçu, attendu parmi [%s].',
            $label,
            $response->getStatusCode(),
            implode(', ', $expected),
        ));
    }
};

$login = $httpRequest('GET', '/login');
$expectStatus('GET /login', $login, [Response::HTTP_OK]);
if (!str_contains((string) $login->headers->get('Cache-Control'), 'no-store')) {
    throw new RuntimeException('GET /login doit désactiver le cache.');
}

$legacyLogin = $httpRequest('GET', '/admin/login');
$expectStatus('GET /admin/login', $legacyLogin, [Response::HTTP_MOVED_PERMANENTLY]);
if ($legacyLogin->headers->get('Location') !== '/login') {
    throw new RuntimeException('GET /admin/login doit rediriger vers /login.');
}

$loginFailure = $httpRequest('GET', '/login/failed');
$expectStatus('GET /login/failed', $loginFailure, [Response::HTTP_UNAUTHORIZED]);

$legacyFailure = $httpRequest('GET', '/admin/login/failed');
$expectStatus('GET /admin/login/failed', $legacyFailure, [Response::HTTP_TEMPORARY_REDIRECT]);
if ($legacyFailure->headers->get('Location') !== '/login/failed') {
    throw new RuntimeException('GET /admin/login/failed doit rediriger vers /login/failed.');
}

$home = $httpRequest('GET', '/');
$expectStatus('GET / (accueil public)', $home, [Response::HTTP_OK]);

$mfaChallenge = $httpRequest('GET', '/admin/mfa/challenge');
$expectStatus('GET /admin/mfa/challenge anonyme', $mfaChallenge, [
    Response::HTTP_FOUND,
    Response::HTTP_UNAUTHORIZED,
    Response::HTTP_FORBIDDEN,
]);

$logoutGet = $httpRequest('GET', '/admin/logout');
$expectStatus('GET /admin/logout', $logoutGet, [Response::HTTP_METHOD_NOT_ALLOWED]);

$logoutAnonymous = $httpRequest('POST', '/admin/logout');
$expectStatus('POST /admin/logout anonyme', $logoutAnonymous, [
    Response::HTTP_FOUND,
    Response::HTTP_UNAUTHORIZED,
    Response::HTTP_FORBIDDEN,
]);

fwrite(STDOUT, "Tests HTTP Symfony administrateur réussis : login public, alias historiques, refus anonyme dashboard/MFA/logout et méthode POST de déconnexion." . PHP_EOL);
