<?php

declare(strict_types=1);

use App\Service\SiteModelV3DomainValidator;
use App\Service\SiteModelV3RegistryService;
use RuntimeException;

require dirname(__DIR__, 2) . '/src/Service/SiteModelV3DomainValidator.php';
require dirname(__DIR__, 2) . '/src/Service/SiteModelV3RegistryService.php';

function assertSiteV3Registry(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

function expectSiteV3RegistryFailure(callable $operation, string $message): void
{
    try {
        $operation();
    } catch (RuntimeException) {
        return;
    }
    throw new RuntimeException($message);
}

$directory = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'frankenphp-site-v3-registry-' . bin2hex(random_bytes(8));
if (!mkdir($directory, 0700, true)) {
    throw new RuntimeException('Unable to create Site V3 registry test directory.');
}

try {
    $registry = new SiteModelV3RegistryService(
        $directory . DIRECTORY_SEPARATOR . 'registry.json',
        new SiteModelV3DomainValidator(),
    );

    $document = static fn (string $id, bool $protected = false): stdClass => json_decode(
        sprintf(
            <<<'JSON'
{
  "schema_version": 3,
  "site": {"id": "%s", "name": "%s", "protected": %s},
  "virtual_hosts": [{
    "id": "web",
    "hostnames": ["%s.test"],
    "scheme": "http",
    "bind": "127.0.0.1",
    "port": 8080,
    "target": {"type": "runtime", "id": "runtime"},
    "tls": {"mode": "off"},
    "document_root": "/srv/%s/public"
  }],
  "runtime_targets": [{"id": "runtime", "type": "frankenphp", "reference": "local:runtime"}],
  "maintenance": {
    "contract": "frankenphp-admin-maintenance-v1",
    "endpoint": "/.well-known/frankenphp-admin/maintenance"
  }
}
JSON,
            $id,
            $id,
            $protected ? 'true' : 'false',
            $id,
            $id,
        ),
        false,
        512,
        JSON_THROW_ON_ERROR,
    );

    $registry->replaceDocuments([$document('alpha'), $document('beta'), $document('protected', true)]);
    assertSiteV3Registry(count($registry->listDocuments()) === 3, 'Site V3 registry round-trip failed.');

    $registry->setMaintenanceState('alpha', true);
    assertSiteV3Registry(
        ($registry->listMaintenanceStates()['alpha'] ?? false) === true,
        'Desired maintenance state was not persisted.',
    );

    $registry->replaceDocuments([$document('alpha'), $document('beta'), $document('protected', true)]);
    assertSiteV3Registry(
        ($registry->listMaintenanceStates()['alpha'] ?? false) === true,
        'Replacing documents must preserve state for unchanged Site IDs.',
    );

    expectSiteV3RegistryFailure(
        static function () use ($registry): void { $registry->setMaintenanceState('unknown', true); },
        'Unknown Site IDs must not receive state.',
    );

    expectSiteV3RegistryFailure(
        static function () use ($registry): void { $registry->setMaintenanceState('protected', true); },
        'Protected Sites must not enter maintenance.',
    );

    $registry->saveDocument($document('gamma'));
    assertSiteV3Registry(count($registry->listDocuments()) === 4, 'Creating one Site must preserve the existing collection.');

    $updatedGamma = $document('gamma');
    $updatedGamma->site->name = 'Gamma updated';
    $registry->saveDocument($updatedGamma);
    assertSiteV3Registry(
        $registry->getDocument('gamma')->site->name === 'Gamma updated',
        'Saving an existing Site ID must update that document.',
    );
    assertSiteV3Registry(count($registry->listDocuments()) === 4, 'Updating one Site must not duplicate it.');

    $registry->setMaintenanceState('beta', true);
    $registry->deleteDocument('beta');
    assertSiteV3Registry(count($registry->listDocuments()) === 3, 'Deleting one Site must remove only that Site.');
    assertSiteV3Registry(
        !array_key_exists('beta', $registry->listMaintenanceStates()),
        'Deleting a Site must also remove its desired maintenance state.',
    );

    $demotedProtected = $document('protected', false);
    expectSiteV3RegistryFailure(
        static function () use ($registry, $demotedProtected): void { $registry->saveDocument($demotedProtected); },
        'A protected Site must not lose its protection flag.',
    );

    expectSiteV3RegistryFailure(
        static function () use ($registry, $document): void { $registry->replaceDocuments([$document('alpha'), $document('gamma')]); },
        'Bulk replacement must not remove a protected Site.',
    );
    expectSiteV3RegistryFailure(
        static function () use ($registry, $document): void { $registry->replaceDocuments([$document('alpha'), $document('beta'), $document('protected', false), $document('gamma')]); },
        'Bulk replacement must not demote a protected Site.',
    );

    expectSiteV3RegistryFailure(
        static function () use ($registry): void { $registry->deleteDocument('protected'); },
        'Protected Sites must not be deleted.',
    );
    expectSiteV3RegistryFailure(
        static function () use ($registry): void { $registry->deleteDocument('unknown'); },
        'Unknown Sites must not be deleted.',
    );

    expectSiteV3RegistryFailure(
        static function () use ($registry, $document): void { $registry->replaceDocuments([$document('duplicate'), $document('duplicate')]); },
        'Duplicate Site IDs must be rejected.',
    );

    expectSiteV3RegistryFailure(
        static function () use ($registry): void { $registry->replaceDocuments([json_decode('{"schema_version":2}', false, 512, JSON_THROW_ON_ERROR)]); },
        'Legacy documents must not enter the V3 registry.',
    );

    echo "PASS: Isolated Site Model V3 registry contract\n";
} finally {
    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST,
    );
    foreach ($iterator as $item) {
        $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname());
    }
    rmdir($directory);
}
