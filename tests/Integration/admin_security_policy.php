<?php

declare(strict_types=1);

use Symfony\Component\Yaml\Yaml;

require dirname(__DIR__, 2) . '/vendor/autoload.php';

$configRoot = dirname(__DIR__, 2);
$config = Yaml::parseFile($configRoot . '/config/packages/security.yaml');
$security = $config['security'] ?? [];
$firewalls = $security['firewalls'] ?? [];
$accessControl = $security['access_control'] ?? [];
$oidc = $firewalls['main']['oidc_login'] ?? [];

if (!isset($firewalls['main']) || ($firewalls['main']['lazy'] ?? false) !== true) {
    throw new RuntimeException('Le firewall principal doit être activé en mode lazy.');
}

if (($firewalls['main']['provider'] ?? null) !== 'administrator_provider') {
    throw new RuntimeException('Le firewall doit utiliser le provider administrateur DBAL.');
}

if (($security['providers']['administrator_provider']['id'] ?? null) !== 'App\\Security\\AdministratorUserProvider') {
    throw new RuntimeException('Le provider administrateur propriétaire est absent.');
}

$expectedAccessControl = [
    ['path' => '^/identity/personal/google/(start|callback)$', 'roles' => 'PUBLIC_ACCESS'],
    ['path' => '^/identity/personal/logout$', 'roles' => 'PUBLIC_ACCESS'],
    ['path' => '^/login(?:/failed)?
    ['path' => '^/oidc/callback$', 'roles' => 'PUBLIC_ACCESS'],
    ['path' => '^/admin/mfa/', 'roles' => 'ROLE_ADMIN_PRE_MFA'],
    ['path' => '^/admin/logout$', 'roles' => 'ROLE_ADMIN_PRE_MFA'],
    ['path' => '^/', 'roles' => 'ROLE_ADMIN'],
];

if ($accessControl !== $expectedAccessControl) {
    throw new RuntimeException('La politique doit limiter les routes publiques, autoriser uniquement le périmètre pré-MFA et protéger le reste par ROLE_ADMIN.');
}

if (($firewalls['main']['logout']['path'] ?? null) !== 'admin_logout'
    || ($firewalls['main']['logout']['enable_csrf'] ?? false) !== true
    || ($firewalls['main']['logout']['csrf_token_id'] ?? null) !== 'admin_logout'
) {
    throw new RuntimeException('La déconnexion administrateur doit être protégée par CSRF.');
}

if (($security['role_hierarchy']['ROLE_ADMIN'] ?? null) !== ['ROLE_ADMIN_PRE_MFA']) {
    throw new RuntimeException('ROLE_ADMIN doit hériter uniquement du périmètre pré-MFA.');
}

$expectedOidc = [
    'provider_uri' => 'https://accounts.google.com',
    'scope' => ['openid', 'email'],
    'user_identifier_claim' => 'sub',
    'check_path' => '/oidc/callback',
    'start_path' => '/login/oidc/start',
    'failure_path' => '/login/failed',
    'default_target_path' => '/admin/mfa/challenge',
    'always_use_default_target_path' => true,
];
foreach ($expectedOidc as $key => $expectedValue) {
    if (($oidc[$key] ?? null) !== $expectedValue) {
        throw new RuntimeException(sprintf('Configuration Google OIDC incorrecte : %s.', $key));
    }
}

if (($oidc['client_authentication']['client_secret_basic'] ?? null)
    !== '%env(default:identity_provider_empty:GOOGLE_OIDC_CLIENT_SECRET)%'
) {
    throw new RuntimeException('L’authentification du token endpoint Google doit utiliser client_secret_basic.');
}

$routes = Yaml::parseFile($configRoot . '/config/routes.yaml');
if (($routes['_security']['resource'] ?? null) !== 'security.route_loader'
    || ($routes['_security']['type'] ?? null) !== 'service'
) {
    throw new RuntimeException('Les routes natives de démarrage et callback OIDC ne sont pas importées.');
}

$logoutRoute = $routes['admin_logout'] ?? [];
if (($logoutRoute['path'] ?? null) !== '/admin/logout'
    || ($logoutRoute['methods'] ?? null) !== ['POST']
) {
    throw new RuntimeException('La route de déconnexion doit refuser GET et accepter uniquement POST.');
}

fwrite(STDOUT, "Politique administrateur, Google OIDC, MFA et déconnexion vérifiés.\n");
, 'roles' => 'PUBLIC_ACCESS'],
    ['path' => '^/admin/login(?:/failed)?
    ['path' => '^/oidc/callback$', 'roles' => 'PUBLIC_ACCESS'],
    ['path' => '^/admin/mfa/', 'roles' => 'ROLE_ADMIN_PRE_MFA'],
    ['path' => '^/admin/logout$', 'roles' => 'ROLE_ADMIN_PRE_MFA'],
    ['path' => '^/', 'roles' => 'ROLE_ADMIN'],
];

if ($accessControl !== $expectedAccessControl) {
    throw new RuntimeException('La politique doit limiter les routes publiques, autoriser uniquement le périmètre pré-MFA et protéger le reste par ROLE_ADMIN.');
}

if (($firewalls['main']['logout']['path'] ?? null) !== 'admin_logout'
    || ($firewalls['main']['logout']['enable_csrf'] ?? false) !== true
    || ($firewalls['main']['logout']['csrf_token_id'] ?? null) !== 'admin_logout'
) {
    throw new RuntimeException('La déconnexion administrateur doit être protégée par CSRF.');
}

if (($security['role_hierarchy']['ROLE_ADMIN'] ?? null) !== ['ROLE_ADMIN_PRE_MFA']) {
    throw new RuntimeException('ROLE_ADMIN doit hériter uniquement du périmètre pré-MFA.');
}

$expectedOidc = [
    'provider_uri' => 'https://accounts.google.com',
    'scope' => ['openid', 'email'],
    'user_identifier_claim' => 'sub',
    'check_path' => '/oidc/callback',
    'start_path' => '/admin/login/oidc/start',
    'failure_path' => '/admin/login/failed',
    'default_target_path' => '/admin/mfa/challenge',
    'always_use_default_target_path' => true,
];
foreach ($expectedOidc as $key => $expectedValue) {
    if (($oidc[$key] ?? null) !== $expectedValue) {
        throw new RuntimeException(sprintf('Configuration Google OIDC incorrecte : %s.', $key));
    }
}

if (($oidc['client_authentication']['client_secret_basic'] ?? null)
    !== '%env(default:identity_provider_empty:GOOGLE_OIDC_CLIENT_SECRET)%'
) {
    throw new RuntimeException('L’authentification du token endpoint Google doit utiliser client_secret_basic.');
}

$routes = Yaml::parseFile($configRoot . '/config/routes.yaml');
if (($routes['_security']['resource'] ?? null) !== 'security.route_loader'
    || ($routes['_security']['type'] ?? null) !== 'service'
) {
    throw new RuntimeException('Les routes natives de démarrage et callback OIDC ne sont pas importées.');
}

$logoutRoute = $routes['admin_logout'] ?? [];
if (($logoutRoute['path'] ?? null) !== '/admin/logout'
    || ($logoutRoute['methods'] ?? null) !== ['POST']
) {
    throw new RuntimeException('La route de déconnexion doit refuser GET et accepter uniquement POST.');
}

fwrite(STDOUT, "Politique administrateur, Google OIDC, MFA et déconnexion vérifiés.\n");
, 'roles' => 'PUBLIC_ACCESS'],
    ['path' => '^/login/oidc/start
    ['path' => '^/oidc/callback$', 'roles' => 'PUBLIC_ACCESS'],
    ['path' => '^/admin/mfa/', 'roles' => 'ROLE_ADMIN_PRE_MFA'],
    ['path' => '^/admin/logout$', 'roles' => 'ROLE_ADMIN_PRE_MFA'],
    ['path' => '^/', 'roles' => 'ROLE_ADMIN'],
];

if ($accessControl !== $expectedAccessControl) {
    throw new RuntimeException('La politique doit limiter les routes publiques, autoriser uniquement le périmètre pré-MFA et protéger le reste par ROLE_ADMIN.');
}

if (($firewalls['main']['logout']['path'] ?? null) !== 'admin_logout'
    || ($firewalls['main']['logout']['enable_csrf'] ?? false) !== true
    || ($firewalls['main']['logout']['csrf_token_id'] ?? null) !== 'admin_logout'
) {
    throw new RuntimeException('La déconnexion administrateur doit être protégée par CSRF.');
}

if (($security['role_hierarchy']['ROLE_ADMIN'] ?? null) !== ['ROLE_ADMIN_PRE_MFA']) {
    throw new RuntimeException('ROLE_ADMIN doit hériter uniquement du périmètre pré-MFA.');
}

$expectedOidc = [
    'provider_uri' => 'https://accounts.google.com',
    'scope' => ['openid', 'email'],
    'user_identifier_claim' => 'sub',
    'check_path' => '/oidc/callback',
    'start_path' => '/admin/login/oidc/start',
    'failure_path' => '/admin/login/failed',
    'default_target_path' => '/admin/mfa/challenge',
    'always_use_default_target_path' => true,
];
foreach ($expectedOidc as $key => $expectedValue) {
    if (($oidc[$key] ?? null) !== $expectedValue) {
        throw new RuntimeException(sprintf('Configuration Google OIDC incorrecte : %s.', $key));
    }
}

if (($oidc['client_authentication']['client_secret_basic'] ?? null)
    !== '%env(default:identity_provider_empty:GOOGLE_OIDC_CLIENT_SECRET)%'
) {
    throw new RuntimeException('L’authentification du token endpoint Google doit utiliser client_secret_basic.');
}

$routes = Yaml::parseFile($configRoot . '/config/routes.yaml');
if (($routes['_security']['resource'] ?? null) !== 'security.route_loader'
    || ($routes['_security']['type'] ?? null) !== 'service'
) {
    throw new RuntimeException('Les routes natives de démarrage et callback OIDC ne sont pas importées.');
}

$logoutRoute = $routes['admin_logout'] ?? [];
if (($logoutRoute['path'] ?? null) !== '/admin/logout'
    || ($logoutRoute['methods'] ?? null) !== ['POST']
) {
    throw new RuntimeException('La route de déconnexion doit refuser GET et accepter uniquement POST.');
}

fwrite(STDOUT, "Politique administrateur, Google OIDC, MFA et déconnexion vérifiés.\n");
, 'roles' => 'PUBLIC_ACCESS'],
    ['path' => '^/oidc/callback$', 'roles' => 'PUBLIC_ACCESS'],
    ['path' => '^/admin/mfa/', 'roles' => 'ROLE_ADMIN_PRE_MFA'],
    ['path' => '^/admin/logout$', 'roles' => 'ROLE_ADMIN_PRE_MFA'],
    ['path' => '^/', 'roles' => 'ROLE_ADMIN'],
];

if ($accessControl !== $expectedAccessControl) {
    throw new RuntimeException('La politique doit limiter les routes publiques, autoriser uniquement le périmètre pré-MFA et protéger le reste par ROLE_ADMIN.');
}

if (($firewalls['main']['logout']['path'] ?? null) !== 'admin_logout'
    || ($firewalls['main']['logout']['enable_csrf'] ?? false) !== true
    || ($firewalls['main']['logout']['csrf_token_id'] ?? null) !== 'admin_logout'
) {
    throw new RuntimeException('La déconnexion administrateur doit être protégée par CSRF.');
}

if (($security['role_hierarchy']['ROLE_ADMIN'] ?? null) !== ['ROLE_ADMIN_PRE_MFA']) {
    throw new RuntimeException('ROLE_ADMIN doit hériter uniquement du périmètre pré-MFA.');
}

$expectedOidc = [
    'provider_uri' => 'https://accounts.google.com',
    'scope' => ['openid', 'email'],
    'user_identifier_claim' => 'sub',
    'check_path' => '/oidc/callback',
    'start_path' => '/admin/login/oidc/start',
    'failure_path' => '/admin/login/failed',
    'default_target_path' => '/admin/mfa/challenge',
    'always_use_default_target_path' => true,
];
foreach ($expectedOidc as $key => $expectedValue) {
    if (($oidc[$key] ?? null) !== $expectedValue) {
        throw new RuntimeException(sprintf('Configuration Google OIDC incorrecte : %s.', $key));
    }
}

if (($oidc['client_authentication']['client_secret_basic'] ?? null)
    !== '%env(default:identity_provider_empty:GOOGLE_OIDC_CLIENT_SECRET)%'
) {
    throw new RuntimeException('L’authentification du token endpoint Google doit utiliser client_secret_basic.');
}

$routes = Yaml::parseFile($configRoot . '/config/routes.yaml');
if (($routes['_security']['resource'] ?? null) !== 'security.route_loader'
    || ($routes['_security']['type'] ?? null) !== 'service'
) {
    throw new RuntimeException('Les routes natives de démarrage et callback OIDC ne sont pas importées.');
}

$logoutRoute = $routes['admin_logout'] ?? [];
if (($logoutRoute['path'] ?? null) !== '/admin/logout'
    || ($logoutRoute['methods'] ?? null) !== ['POST']
) {
    throw new RuntimeException('La route de déconnexion doit refuser GET et accepter uniquement POST.');
}

fwrite(STDOUT, "Politique administrateur, Google OIDC, MFA et déconnexion vérifiés.\n");
