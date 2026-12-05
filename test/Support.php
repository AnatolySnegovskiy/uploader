<?php

declare(strict_types=1);

use CarrionGrow\Uploader\Exception\Code;
use CarrionGrow\Uploader\Exception\Exception as UploadException;

function same(mixed $expected, mixed $actual): void
{
    if ($expected !== $actual) {
        throw new RuntimeException(
            'Expected ' . var_export($expected, true) . ', got ' . var_export($actual, true)
        );
    }
}

function expectUploadException(string $class, Code $code, Closure $call): void
{
    try {
        $call();
    } catch (UploadException $error) {
        if (!$error instanceof $class) {
            throw $error;
        }
        same($code->value, $error->getCode());
        return;
    }
    throw new RuntimeException('Expected ' . $class . ' with code ' . $code->name);
}

function uploadData(string $source, string $name, int $error = UPLOAD_ERR_OK): array
{
    return [
        'name' => $name,
        // Detection must come from Fileinfo, not this client-supplied type.
        'type' => 'application/octet-stream',
        'tmp_name' => $source,
        'error' => $error,
        'size' => filesize($source),
    ];
}

function withLocalServer(string $destination, Closure $test): void
{
    $socket = stream_socket_server('tcp://127.0.0.1:0');
    if ($socket === false) {
        throw new RuntimeException('Could not reserve a local HTTP port');
    }
    $address = stream_socket_get_name($socket, false);
    fclose($socket);
    if ($address === false) {
        throw new RuntimeException('Could not determine the local HTTP address');
    }

    $server = proc_open(
        [PHP_BINARY, '-S', $address, '-t', __DIR__ . '/Files', __DIR__ . '/HttpRouter.php'],
        [
            0 => ['pipe', 'r'],
            1 => ['file', $destination . '/server.log', 'a'],
            2 => ['file', $destination . '/server.log', 'a'],
        ],
        $pipes,
        null,
        array_merge(getenv(), ['UPLOADER_TEST_DESTINATION' => $destination])
    );
    if (!is_resource($server)) {
        throw new RuntimeException('Could not start local HTTP server');
    }
    fclose($pipes[0]);

    try {
        for ($attempt = 0; $attempt < 100; $attempt++) {
            $probe = @stream_socket_client('tcp://' . $address, timeout: 0.1);
            if (is_resource($probe)) {
                fclose($probe);
                $test('http://' . $address);
                return;
            }
            usleep(20_000);
        }
        throw new RuntimeException('Local HTTP server did not start');
    } finally {
        proc_terminate($server);
        proc_close($server);
    }
}
