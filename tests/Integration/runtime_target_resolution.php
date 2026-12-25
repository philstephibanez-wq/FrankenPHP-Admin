<?php

declare(strict_types=1);

use App\Platform\Model\Architecture;
use App\Platform\Model\OperatingSystem;
use App\Runtime\Distribution\DistributionVerificationState;
use App\Runtime\Distribution\RuntimeInspection;
use App\Runtime\Instance\RuntimeInstanceObservation;
use App\Runtime\Instance\RuntimeInstanceObserverInterface;
use App\Runtime\Instance\RuntimeServiceInstance;
use App\Runtime\Instance\RuntimeServiceInstanceRegistry;
use App\Runtime\Instance\RuntimeServiceInstanceState;
use App\Runtime\Instance\RuntimeTargetResolver;
use App\Runtime\Registry\RuntimeRegistryService;
use App\Service\SiteModelV3DomainValidator;
use DateTimeImmutable;
use RuntimeException;

$root = dirname(__DIR__, 2);
$files = [
    'src/Platform/Model/Architecture.php',
    'src/Platform/Model/OperatingSystem.php',
    'src/Runtime/Distribution/DistributionVerificationState.php',
    'src/Runtime/Distribution/RuntimeInspection.php',
    'src/Runtime/Instance/RuntimeServiceInstanceState.php',
    'src/Runtime/Instance/RuntimeServiceInstance.php',
    'src/Runtime/Instance/RuntimeInstanceObservation.php',
    'src/Runtime/Instance/RuntimeInstanceObserverInterface.php',
    'src/Runtime/Instance/RuntimeTargetResolution.php',
    'src/Runtime/Instance/RuntimeServiceInstanceRegistry.php',
    'src/Runtime/Registry/RuntimeRegistryService.php',
    'src/Service/SiteModelV3DomainValidator.php',
    'src/Runtime/Instance/RuntimeTargetResolver.php',
];
foreach ($files as $file) {
    require_once $root . '/' . $file;
}

/** @throws RuntimeException */
function assertRuntimeInstance(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

/** @throws RuntimeException */
function expectRuntimeInstanceFailure(callable $operation, string $message): void
{
    try {
        $operation();
    } catch (RuntimeException) {
        return;
    }
    throw new RuntimeException($message);
}

$directory = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'frankenphp-instance-contract-' . bin2hex(random_bytes(8));
if (!mkdir($directory, 0700, true)) {
    throw new RuntimeException('Unable to create test directory.');
}

try {
    $executable = $directory . DIRECTORY_SEPARATOR . 'frankenphp';
    file_put_contents($executable, 'verified-runtime-binary');
    $executableDigest = 'sha256:' . hash_file('sha256', $executable);

    $runtimeRegistry = new RuntimeRegistryService($directory . '/runtime/runtimes.json');
    $runtime = $runtimeRegistry->register(
        new RuntimeInspection(
            '1.2.3',
            '8.4.1',
            80401,
            true,
            'cli',
            OperatingSystem::LINUX,
            Architecture::X86_64,
            ['curl', 'json'],
            'sha256:' . str_repeat('a', 64),
            $executableDigest,
            $executable,
            DistributionVerificationState::ATTESTATION_VERIFIED,
        ),
        'test-candidate',
    );

    $instanceRegistry = new RuntimeServiceInstanceRegistry($directory . '/instances/service-instances.json');
    $instance = new RuntimeServiceInstance(
        'instance-85',
        'target-85',
        'local:frankenphp-php85',
        $runtime['id'],
        'test',
        'test-instance-85',
        (new DateTimeImmutable())->format(DATE_ATOM),
    );
    $instanceRegistry->register($instance);
    assertRuntimeInstance(count($instanceRegistry->listInstances()) === 1, 'Service Instance registry round-trip failed.');

    $site = json_decode(<<<'JSON'
{
  "schema_version": 3,
  "site": {"id": "sample-site", "name": "Sample site", "protected": false},
  "virtual_hosts": [{
    "id": "web",
    "hostnames": ["sample.test"],
    "scheme": "https",
    "bind": "127.0.0.1",
    "port": 8443,
    "target": {"type": "runtime", "id": "target-85"},
    "tls": {"mode": "internal"},
    "document_root": "/srv/sites/sample/public"
  }],
  "runtime_targets": [{
    "id": "target-85",
    "type": "frankenphp",
    "reference": "local:frankenphp-php85"
  }],
  "maintenance": {
    "contract": "frankenphp-admin-maintenance-v1",
    "endpoint": "/.well-known/frankenphp-admin/maintenance"
  }
}
JSON
    );
    if (!$site instanceof stdClass) {
        throw new RuntimeException('Invalid test Site Model V3 document.');
    }

    $observation = new RuntimeInstanceObservation(
        RuntimeServiceInstanceState::RUNNING,
        'target-85',
        $runtime['id'],
        $executableDigest,
        '127.0.0.1',
        9085,
        true,
        new DateTimeImmutable(),
    );
    $observer = new class($observation) implements RuntimeInstanceObserverInterface {
        public function __construct(private RuntimeInstanceObservation $observation) {}
        public function inspect(RuntimeServiceInstance $instance): RuntimeInstanceObservation
        {
            return $this->observation;
        }
    };

    $resolver = new RuntimeTargetResolver(
        $runtimeRegistry,
        $instanceRegistry,
        $observer,
        new SiteModelV3DomainValidator(),
    );
    $resolutions = $resolver->resolveSite($site);
    assertRuntimeInstance(($resolutions['target-85']->upstream ?? null) === '127.0.0.1:9085', 'Verified Runtime Target resolution failed.');
    assertRuntimeInstance(($resolutions['target-85']->serviceInstanceId ?? null) === 'instance-85', 'Resolved Service Instance identity was not preserved.');

    $staleObservation = new RuntimeInstanceObservation(
        RuntimeServiceInstanceState::RUNNING,
        'target-85',
        $runtime['id'],
        $executableDigest,
        '127.0.0.1',
        9085,
        true,
        new DateTimeImmutable('-2 minutes'),
    );
    $staleObserver = new class($staleObservation) implements RuntimeInstanceObserverInterface {
        public function __construct(private RuntimeInstanceObservation $observation) {}
        public function inspect(RuntimeServiceInstance $instance): RuntimeInstanceObservation
        {
            return $this->observation;
        }
    };
    $staleResolver = new RuntimeTargetResolver(
        $runtimeRegistry,
        $instanceRegistry,
        $staleObserver,
        new SiteModelV3DomainValidator(),
    );
    expectRuntimeInstanceFailure(
        static fn (): array => $staleResolver->resolveSite($site),
        'Stale observations must be rejected.',
    );

    $identityMismatch = new RuntimeInstanceObservation(
        RuntimeServiceInstanceState::RUNNING,
        'another-target',
        $runtime['id'],
        $executableDigest,
        '127.0.0.1',
        9085,
        true,
        new DateTimeImmutable(),
    );
    $mismatchObserver = new class($identityMismatch) implements RuntimeInstanceObserverInterface {
        public function __construct(private RuntimeInstanceObservation $observation) {}
        public function inspect(RuntimeServiceInstance $instance): RuntimeInstanceObservation
        {
            return $this->observation;
        }
    };
    $mismatchResolver = new RuntimeTargetResolver(
        $runtimeRegistry,
        $instanceRegistry,
        $mismatchObserver,
        new SiteModelV3DomainValidator(),
    );
    expectRuntimeInstanceFailure(
        static fn (): array => $mismatchResolver->resolveSite($site),
        'Runtime identity mismatches must be rejected.',
    );

    $instanceRegistry->register(new RuntimeServiceInstance(
        'instance-85-b',
        'target-85',
        'local:frankenphp-php85',
        $runtime['id'],
        'test',
        'test-instance-85-b',
        (new DateTimeImmutable())->format(DATE_ATOM),
    ));
    expectRuntimeInstanceFailure(
        static fn (): array => $resolver->resolveSite($site),
        'Ambiguous Runtime Target matches must be rejected.',
    );

    echo "PASS: Runtime Service Instance registry and Runtime Target resolution contract\n";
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
