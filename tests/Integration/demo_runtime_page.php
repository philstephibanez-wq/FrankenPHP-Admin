<?php

declare(strict_types=1);

function assertDemo(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

function reserveDemoPort(): int
{
    $socket = stream_socket_server('tcp://127.0.0.1:0', $errno, $error);
    if ($socket === false) {
        throw new RuntimeException("Unable to reserve demo test port: {$error}");
    }
    $address = stream_socket_get_name($socket, false);
    fclose($socket);

    return (int) substr(strrchr((string) $address, ':'), 1);
}

function requestDemo(int $port): array
{
    $socket = @stream_socket_client("tcp://127.0.0.1:{$port}", $errno, $error, 2);
    if ($socket === false) {
        throw new RuntimeException("Demo HTTP connection failed: {$error} ({$errno})");
    }

    fwrite($socket, "GET / HTTP/1.1\r\nHost: 127.0.0.1\r\nConnection: close\r\n\r\n");
    $response = stream_get_contents($socket);
    fclose($socket);

    if (!is_string($response) || !preg_match('/^HTTP\/\d(?:\.\d)?\s+(\d{3})\s/m', $response, $matches)) {
        throw new RuntimeException('Invalid demo HTTP response.');
    }

    [$rawHeaders, $body] = array_pad(preg_split("/\r\n\r\n/", $response, 2), 2, '');
    $headers = [];
    foreach (explode("\r\n", (string) $rawHeaders) as $line) {
        if (str_contains($line, ':')) {
            [$name, $value] = explode(':', $line, 2);
            $headers[strtolower(trim($name))] = trim($value);
        }
    }

    return ['status' => (int) $matches[1], 'headers' => $headers, 'body' => (string) $body];
}

$port = reserveDemoPort();
$logPath = sys_get_temp_dir() . '/fpa-demo-' . bin2hex(random_bytes(5)) . '.log';
$log = fopen($logPath, 'ab');
if ($log === false) {
    throw new RuntimeException('Unable to open demo server log.');
}

$process = proc_open(
    [PHP_BINARY, '-S', "127.0.0.1:{$port}", '-t', dirname(__DIR__, 2) . '/demo/public'],
    [0 => ['pipe', 'r'], 1 => $log, 2 => $log],
    $pipes,
);
fclose($log);

if (!is_resource($process)) {
    throw new RuntimeException('Unable to start PHP demo server.');
}
fclose($pipes[0]);

try {
    $response = null;
    $deadline = microtime(true) + 8;
    do {
        $status = proc_get_status($process);
        if (!$status['running']) {
            throw new RuntimeException('PHP demo server exited: ' . (string) file_get_contents($logPath));
        }
        try {
            $response = requestDemo($port);
        } catch (Throwable) {
            usleep(100000);
        }
    } while ($response === null && microtime(true) < $deadline);

    assertDemo($response !== null, 'PHP demo server did not become ready.');
    assertDemo($response['status'] === 200, 'Local demo request must return HTTP 200.');
    assertDemo(str_contains($response['body'], 'PHP runtime'), 'Runtime heading is missing.');
    assertDemo(str_contains($response['body'], PHP_VERSION), 'PHP version is missing.');
    assertDemo(str_contains($response['body'], PHP_SAPI), 'SAPI is missing.');
    assertDemo(str_contains($response['body'], 'Loaded PHP extensions'), 'Extension list is missing.');
    assertDemo(($response['headers']['cache-control'] ?? '') === 'no-store', 'Demo response must be no-store.');
    assertDemo(isset($response['headers']['content-security-policy']), 'Content Security Policy is missing.');
    assertDemo(!str_contains(strtolower($response['body']), 'phpinfo()'), 'The demo must not expose phpinfo().');

    echo "PASS: standalone PHP runtime demo integration contract\n";
} finally {
    if (is_resource($process)) {
        proc_terminate($process);
        proc_close($process);
    }
    if (is_file($logPath)) {
        unlink($logPath);
    }
}
