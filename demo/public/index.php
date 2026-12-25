<?php

declare(strict_types=1);

$remoteAddress = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
$isLocalRequest = in_array($remoteAddress, ['127.0.0.1', '::1'], true);

if (!$isLocalRequest) {
    $username = (string) getenv('FPA_DEMO_USERNAME');
    $passwordHash = (string) getenv('FPA_DEMO_PASSWORD_HASH');
    $providedUsername = (string) ($_SERVER['PHP_AUTH_USER'] ?? '');
    $providedPassword = (string) ($_SERVER['PHP_AUTH_PW'] ?? '');

    if (
        $username === ''
        || $passwordHash === ''
        || !hash_equals($username, $providedUsername)
        || !password_verify($providedPassword, $passwordHash)
    ) {
        header('WWW-Authenticate: Basic realm="FrankenPHP runtime demo"');
        http_response_code(401);
        header('Cache-Control: no-store');
        header('Content-Type: text/plain; charset=utf-8');
        echo "Authentication required.\n";
        exit;
    }
}

header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');
header("Content-Security-Policy: default-src 'self'; style-src 'self'; base-uri 'none'; frame-ancestors 'none'");
header('Content-Type: text/html; charset=utf-8');

$extensions = get_loaded_extensions();
sort($extensions, SORT_NATURAL | SORT_FLAG_CASE);

$opcacheLoaded = extension_loaded('Zend OPcache');
$opcacheEnabled = $opcacheLoaded && filter_var((string) ini_get('opcache.enable'), FILTER_VALIDATE_BOOL);

$details = [
    'PHP version' => PHP_VERSION,
    'SAPI' => PHP_SAPI,
    'Thread safety (ZTS)' => PHP_ZTS ? 'Enabled' : 'Disabled',
    'Architecture' => PHP_INT_SIZE * 8 . '-bit',
    'Operating system family' => PHP_OS_FAMILY,
    'Operating system identifier' => PHP_OS,
    'OPcache extension' => $opcacheLoaded ? 'Loaded' : 'Not loaded',
    'OPcache enabled' => $opcacheEnabled ? 'Yes' : 'No',
];

function escapeDemoValue(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>FrankenPHP runtime demo</title>
    <link rel="stylesheet" href="/assets/demo.css">
</head>
<body>
<main class="container">
    <header class="hero">
        <p class="eyebrow">FRANKENPHP ADMIN · INTEGRATED DEMO</p>
        <h1>PHP runtime</h1>
        <p class="intro">This page reports the runtime serving this request. It does not expose phpinfo(), environment variables, filesystem paths or server configuration.</p>
    </header>

    <section class="panel" aria-labelledby="runtime-title">
        <h2 id="runtime-title">Runtime details</h2>
        <dl class="details">
            <?php foreach ($details as $label => $value): ?>
                <div class="detail">
                    <dt><?= escapeDemoValue($label) ?></dt>
                    <dd><?= escapeDemoValue($value) ?></dd>
                </div>
            <?php endforeach; ?>
        </dl>
    </section>

    <section class="panel" aria-labelledby="extensions-title">
        <h2 id="extensions-title">Loaded PHP extensions <span class="count"><?= count($extensions) ?></span></h2>
        <ul class="extensions">
            <?php foreach ($extensions as $extension): ?>
                <li><?= escapeDemoValue($extension) ?></li>
            <?php endforeach; ?>
        </ul>
    </section>

    <footer>Generated at request time · <?= escapeDemoValue(gmdate('Y-m-d H:i:s')) ?> UTC</footer>
</main>
</body>
</html>
