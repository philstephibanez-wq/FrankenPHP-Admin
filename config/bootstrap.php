<?php

use Symfony\Component\Dotenv\Dotenv;

require dirname(__DIR__).'/vendor/autoload.php';

if (is_array($env = @include dirname(__DIR__).'/.env.local.php')) {
    foreach ($env as $k => $v) {
        $_SERVER[$k] = $_ENV[$k] = $v;
    }
} elseif (!class_exists(Dotenv::class)) {
    throw new LogicException('Please run "composer require symfony/dotenv" to load the ".env" files.');
} else {
    (new Dotenv())->bootEnv(dirname(__DIR__).'/.env');
}

$_SERVER += $_ENV;
