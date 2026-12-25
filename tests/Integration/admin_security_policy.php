<?php

declare(strict_types=1);

use Symfony\Component\Yaml\Yaml;

require dirname(__DIR__, 2) . '/vendor/autoload.php';

$config = Yaml::parseFile(dirname(__DIR__, 2) . '/config/packages/security.yaml');
$firewalls = $config['security']['firewalls'] ?? [];
$accessControl = $config['security']['access_control'] ?? [];

if (!isset($firewalls['main']) || ($firewalls['main']['lazy'] ?? false) !== true) {
    throw new RuntimeException('Le firewall principal doit être activé en mode lazy.');
}

$expected = [
    ['path' => '^/identity/personal/google/(start|callback)$', 'roles' => 'PUBLIC_ACCESS'],
    ['path' => '^/identity/personal/logout$', 'roles' => 'PUBLIC_ACCESS'],
    ['path' => '^/', 'roles' => 'ROLE_ADMIN'],
];

if ($accessControl !== $expected) {
    throw new RuntimeException('La politique doit limiter les routes publiques au parcours OIDC personnel et protéger toutes les autres routes par ROLE_ADMIN.');
}

if (($accessControl[array_key_last($accessControl)]['roles'] ?? null) !== 'ROLE_ADMIN') {
    throw new RuntimeException('La règle de refus par défaut ROLE_ADMIN est absente.');
}

fwrite(STDOUT, "Politique de sécurité administrateur : refus par défaut vérifié.\n");
