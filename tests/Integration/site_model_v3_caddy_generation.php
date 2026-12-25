<?php

declare(strict_types=1);

use App\Service\SiteConfigurationBuilder;

require dirname(__DIR__, 2) . '/src/Service/SiteConfigurationBuilder.php';

/**
 * @throws RuntimeException
 */
function assertCaddyGeneration(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

/**
 * @throws RuntimeException
 */
function expectCaddyGenerationFailure(callable $operation, string $message): void
{
    try {
        $operation();
    } catch (RuntimeException) {
        return;
    }

    throw new RuntimeException($message);
}

$document = json_decode(<<<'JSON'
{
  "schema_version": 3,
  "site": {"id": "sample-site", "name": "Sample site", "protected": false},
  "virtual_hosts": [{
    "id": "public",
    "hostnames": ["sample.test", "www.sample.test"],
    "scheme": "https",
    "bind": "127.0.0.1",
    "port": 8443,
    "document_root": "/srv/sites/sample/public",
    "target": {"type": "runtime", "id": "runtime-85"},
    "tls": {"mode": "internal"}
  }],
  "runtime_targets": [{
    "id": "runtime-85",
    "type": "frankenphp",
    "reference": "runtime-registry:runtime-85"
  }],
  "maintenance": {
    "contract": "frankenphp-admin-maintenance-v1",
    "endpoint": "/.well-known/frankenphp-admin/maintenance"
  }
}
JSON
);

if (!$document instanceof stdClass) {
    throw new RuntimeException('Invalid test Site Model V3 fixture.');
}

$builder = new SiteConfigurationBuilder();
$upstreams = ['runtime-85' => '127.0.0.1:9085'];

$maintenance = $builder->buildSiteModelV3([$document], $upstreams, ['sample-site' => true]);
assertCaddyGeneration(
    str_contains($maintenance, 'method GET HEAD'),
    'The static maintenance endpoint must only serve safe methods.'
);
assertCaddyGeneration(
    str_contains($maintenance, 'root * "/srv/sites/sample/public"'),
    'Maintenance page must be served from the VirtualHost document root.'
);
assertCaddyGeneration(
    str_contains($maintenance, 'rewrite * /.well-known/frankenphp-admin/maintenance.html'),
    'Maintenance endpoint must resolve to the Site-owned static page.'
);
assertCaddyGeneration(
    str_contains($maintenance, 'redir /.well-known/frankenphp-admin/maintenance 302'),
    'HTML navigation must be redirected with HTTP 302.'
);
assertCaddyGeneration(
    str_contains($maintenance, 'respond "Service Unavailable" 503'),
    'Non-HTML and unsafe requests must receive HTTP 503.'
);
assertCaddyGeneration(
    !str_contains($maintenance, 'reverse_proxy'),
    'Maintenance mode must not forward requests to the application runtime.'
);

$normal = $builder->buildSiteModelV3([$document], $upstreams);
assertCaddyGeneration(
    str_contains($normal, 'reverse_proxy 127.0.0.1:9085'),
    'Normal traffic must be routed to the resolved Runtime Target upstream.'
);
assertCaddyGeneration(
    str_contains($normal, 'handle @maintenanceEndpoint'),
    'The static maintenance endpoint must remain directly available when maintenance is disabled.'
);

$secondSite = json_decode(json_encode($document, JSON_THROW_ON_ERROR), false, 512, JSON_THROW_ON_ERROR);
$secondSite->site->id = 'second-site';
$secondSite->site->name = 'Second site';
$secondSite->virtual_hosts[0]->hostnames = ['second.test'];
$secondSite->virtual_hosts[0]->document_root = '/srv/second/public';
$multiSite = $builder->buildSiteModelV3(
    [$document, $secondSite],
    [
        'sample-site:runtime-85' => '127.0.0.1:9085',
        'second-site:runtime-85' => '127.0.0.1:9086',
    ],
);
assertCaddyGeneration(
    str_contains($multiSite, 'reverse_proxy 127.0.0.1:9085')
        && str_contains($multiSite, 'reverse_proxy 127.0.0.1:9086'),
    'Runtime Target IDs scoped to different Sites must resolve to independent upstreams.'
);

$windowsDocument = json_decode(json_encode($document, JSON_THROW_ON_ERROR), false, 512, JSON_THROW_ON_ERROR);
$windowsDocument->virtual_hosts[0]->document_root = 'C:\\Sites\\Sample\\public';
$windows = $builder->buildSiteModelV3([$windowsDocument], $upstreams);
assertCaddyGeneration(
    str_contains($windows, 'root * "C:/Sites/Sample/public"'),
    'Windows document roots must be normalized for Caddyfile output.'
);

$relativeDocument = json_decode(json_encode($document, JSON_THROW_ON_ERROR), false, 512, JSON_THROW_ON_ERROR);
$relativeDocument->virtual_hosts[0]->document_root = '../outside';
expectCaddyGenerationFailure(
    static fn (): string => $builder->buildSiteModelV3([$relativeDocument], $upstreams),
    'Relative document roots must be rejected.'
);

$protectedDocument = json_decode(json_encode($document, JSON_THROW_ON_ERROR), false, 512, JSON_THROW_ON_ERROR);
$protectedDocument->site->protected = true;
expectCaddyGenerationFailure(
    static fn (): string => $builder->buildSiteModelV3([$protectedDocument], $upstreams, ['sample-site' => true]),
    'Protected Sites must not enter maintenance.'
);

expectCaddyGenerationFailure(
    static fn (): string => $builder->buildSiteModelV3([$document], ['runtime-85' => "127.0.0.1:9085\nrespond injected 200"]),
    'Caddy directive injection through a runtime upstream must be rejected.'
);

echo "PASS: Site Model V3 Caddy generation contract\n";
