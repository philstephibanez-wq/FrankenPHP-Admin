<?php

declare(strict_types=1);

use App\Platform\Model\Architecture;
use App\Platform\Model\OperatingSystem;
use App\Platform\Process\ExecutableResolver;
use App\Platform\Process\ProcessExecutorInterface;
use App\Platform\Process\ProcessResult;
use App\Runtime\Distribution\DistributionVerificationState;
use App\Runtime\Distribution\RuntimeInspection;
use App\Runtime\Instance\RuntimeServiceInstance;
use App\Runtime\Instance\RuntimeServiceInstanceState;
use App\Runtime\Instance\RuntimeServiceInstanceRegistry;
use App\Runtime\Instance\SystemdRuntimeInstanceObserver;
use App\Runtime\Instance\WindowsScmRuntimeInstanceObserver;
use App\Runtime\Registry\RuntimeRegistryService;
use DateTimeImmutable;
use RuntimeException;

$root = dirname(__DIR__, 2);
$files = [
    'src/Platform/Model/Architecture.php',
    'src/Platform/Model/OperatingSystem.php',
    'src/Platform/Process/ProcessResult.php',
    'src/Platform/Process/ExecutableResolver.php',
    'src/Platform/Process/ProcessExecutorInterface.php',
    'src/Runtime/Distribution/DistributionVerificationState.php',
    'src/Runtime/Distribution/RuntimeInspection.php',
    'src/Runtime/Instance/RuntimeServiceInstanceState.php',
    'src/Runtime/Instance/RuntimeServiceInstance.php',
    'src/Runtime/Instance/RuntimeInstanceObservation.php',
    'src/Runtime/Instance/RuntimeInstanceObserverInterface.php',
    'src/Runtime/Instance/RuntimeServiceInstanceRegistry.php',
    'src/Runtime/Instance/SystemdRuntimeInstanceObserver.php',
    'src/Runtime/Instance/WindowsScmRuntimeInstanceObserver.php',
    'src/Runtime/Registry/RuntimeRegistryService.php',
];
foreach ($files as $file) {
    require_once $root . '/' . $file;
}

/** @throws RuntimeException */
function assertRuntimeObserver(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$directory = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'frankenphp-observer-contract-' . bin2hex(random_bytes(8));
if (!mkdir($directory, 0700, true)) {
    throw new RuntimeException('Unable to create observer test directory.');
}

try {
    $executable = $directory . DIRECTORY_SEPARATOR . 'frankenphp';
    file_put_contents($executable, 'frankenphp-observer-test-binary');
    $digest = 'sha256:' . hash_file('sha256', $executable);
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
            'sha256:' . str_repeat('b', 64),
            $digest,
            $executable,
            DistributionVerificationState::ATTESTATION_VERIFIED,
        ),
        'observer-test',
    );

    $systemdInstance = new RuntimeServiceInstance(
        'systemd-instance',
        'systemd-target',
        'local:frankenphp-systemd',
        $runtime['id'],
        'systemd',
        'frankenphp-test',
        (new DateTimeImmutable())->format(DATE_ATOM),
    );

    $procRoot = $directory . '/proc';
    if (!mkdir($procRoot . '/2468', 0700, true)) {
        throw new RuntimeException('Unable to create fake proc directory.');
    }
    if (!copy($executable, $procRoot . '/2468/exe')) {
        throw new RuntimeException('Unable to create fake proc executable file.');
    }

    $linuxProcess = new class implements ProcessExecutorInterface {
        public function run(array $command, ?string $workingDirectory = null, array $environment = [], ?float $timeout = 30.0): ProcessResult
        {
            if (($command[0] ?? null) === '/test/systemctl') {
                return new ProcessResult(0, "LoadState=loaded\nActiveState=active\nMainPID=2468\n", '');
            }
            if (($command[0] ?? null) === '/test/ss') {
                return new ProcessResult(0, "LISTEN 0 4096 127.0.0.1:9085 0.0.0.0:* users:((\"frankenphp\",pid=2468,fd=5))\n", '');
            }
            return new ProcessResult(1, '', 'Unexpected process invocation');
        }
    };

    $linuxObserver = new SystemdRuntimeInstanceObserver(
        $runtimeRegistry,
        $linuxProcess,
        new ExecutableResolver(),
        $procRoot,
        '/test/systemctl',
        '/test/ss',
    );
    $linux = $linuxObserver->inspect($systemdInstance);
    assertRuntimeObserver($linux->state === RuntimeServiceInstanceState::RUNNING, 'systemd state was not observed as running.');
    assertRuntimeObserver($linux->ready, 'systemd listener was not marked ready.');
    assertRuntimeObserver($linux->host === '127.0.0.1' && $linux->port === 9085, 'systemd listener endpoint was not extracted.');
    assertRuntimeObserver($linux->executableDigest === $digest, 'systemd executable digest did not match.');

    $windowsInstance = new RuntimeServiceInstance(
        'windows-instance',
        'windows-target',
        'local:frankenphp-windows',
        $runtime['id'],
        'windows_scm',
        'FrankenPHP-Test',
        (new DateTimeImmutable())->format(DATE_ATOM),
    );
    $windowsProcess = new class($executable) implements ProcessExecutorInterface {
        public function __construct(private string $executable) {}
        public function run(array $command, ?string $workingDirectory = null, array $environment = [], ?float $timeout = 30.0): ProcessResult
        {
            if (($command[0] ?? null) === 'sc.exe') {
                return new ProcessResult(0, "SERVICE_NAME: FrankenPHP-Test\n        STATE              : 4  RUNNING\n        PID                : 4321\n", '');
            }
            if (($command[0] ?? null) === 'powershell.exe') {
                return new ProcessResult(0, json_encode([
                    'executable_path' => $this->executable,
                    'listeners' => [
                        ['LocalAddress' => '127.0.0.1', 'LocalPort' => 9086],
                    ],
                ], JSON_THROW_ON_ERROR), '');
            }
            return new ProcessResult(1, '', 'Unexpected process invocation');
        }
    };
    $windowsObserver = new WindowsScmRuntimeInstanceObserver(
        $runtimeRegistry,
        $windowsProcess,
        'sc.exe',
        'powershell.exe',
    );
    $windows = $windowsObserver->inspect($windowsInstance);
    assertRuntimeObserver($windows->state === RuntimeServiceInstanceState::RUNNING, 'Windows SCM state was not observed as running.');
    assertRuntimeObserver($windows->ready, 'Windows listener was not marked ready.');
    assertRuntimeObserver($windows->host === '127.0.0.1' && $windows->port === 9086, 'Windows listener endpoint was not extracted.');
    assertRuntimeObserver($windows->executableDigest === $digest, 'Windows executable digest did not match.');

    $tampered = $directory . DIRECTORY_SEPARATOR . 'tampered-frankenphp';
    file_put_contents($tampered, 'different executable');
    file_put_contents($procRoot . '/2468/exe', file_get_contents($tampered));
    $degraded = $linuxObserver->inspect($systemdInstance);
    assertRuntimeObserver($degraded->state === RuntimeServiceInstanceState::DEGRADED, 'Changed process executable must be degraded.');
    assertRuntimeObserver(!$degraded->ready, 'Changed process executable must not be ready.');

    echo "PASS: Linux systemd and Windows SCM read-only observer contracts\n";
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
