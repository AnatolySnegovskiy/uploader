<?php

declare(strict_types=1);

use CarrionGrow\Uploader\Entity\Configs\Config;
use CarrionGrow\Uploader\Entity\Configs\VideoConfig;
use CarrionGrow\Uploader\Entity\Files\Image;
use CarrionGrow\Uploader\Entity\Files\Video;
use CarrionGrow\Uploader\Entity\Mimes;
use CarrionGrow\Uploader\Exception\Code;
use CarrionGrow\Uploader\Exception\Exception as UploadException;
use CarrionGrow\Uploader\Exception\FilesException;
use CarrionGrow\Uploader\Upload;
use CarrionGrow\Uploader\Utilities\UrlHelper;

require dirname(__DIR__) . '/vendor/autoload.php';

// Treat PHP warnings and deprecations as failures, but respect explicit @.
set_error_handler(static function (int $severity, string $message, string $file, int $line): bool {
    if (error_reporting() & $severity) {
        throw new ErrorException($message, 0, $severity, $file, $line);
    }

    return false;
});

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

$destination = sys_get_temp_dir() . '/uploader-php8-' . bin2hex(random_bytes(8));
mkdir($destination);
$imageFixture = __DIR__ . '/Files/maxresdefault.jpg';
$videoFixture = __DIR__ . '/Files/synthetic-sample.mp4';

try {
    $upload = new Upload();
    $upload->getConfigs()->new('photos')->image()->setUploadPath($destination)->setAllowedTypes('jpg')->save();
    $rejected = (new Config())->setUploadPath($destination)->setSkipError(true);
    $upload->getConfigs()->set('failed', $rejected);

    $_FILES = [
        'photos' => array_map(
            static fn (mixed $value): array => [$value, $value],
            uploadData($imageFixture, 'sample photo.jpg')
        ),
        'failed' => uploadData($imageFixture, 'rejected.jpg', UPLOAD_ERR_PARTIAL),
    ];
    $_POST = ['filters' => ['category' => 'images'], 'name' => 'Example file'];
    $_GET = ['ordinary' => ['nested']];

    $result = $upload->uploadAll();
    same(3, count($result));
    same(['photos||0', 'photos||1'], array_keys($result->getImages()));
    same(['photos||0', 'photos||1', 'failed'], array_keys($result->slice(0, null)));
    foreach (['sample_photo.jpg', 'sample_photo_1.jpg'] as $index => $name) {
        $image = $result->get('photos||' . $index);
        same(true, $image instanceof Image);
        same($name, $image->getName());
        same('image/jpeg', $image->getType());
        same(600, $image->getWidth());
        same(540, $image->getHeight());
        same(hash_file('sha256', $imageFixture), hash_file('sha256', $image->getFilePath()));
        same('image/jpeg', $image->toArray()['type']);
    }
    same(Code::ONLY_PARTIALLY->value, $result->getErrors()['failed']->getCode());
    same(null, $result->get('missing'));

    expectUploadException(FilesException::class, Code::NOT_FILE, $upload->uploadPost(...));
    expectUploadException(FilesException::class, Code::NOT_FILE, $upload->uploadGet(...));

    withLocalServer($destination, static function (string $server) use ($destination, $imageFixture): void {
        $remote = new Upload();
        $remote->getConfigs()->set('postPhoto', (new Config())->setUploadPath($destination));
        $remote->getConfigs()->set('getPhoto', (new Config())->setUploadPath($destination));
        $_FILES = [];
        $_POST = ['postPhoto' => $server . '/maxresdefault.jpg?source=post'];
        $_GET = ['getPhoto' => $server . '/maxresdefault.jpg?source=get'];

        $downloaded = $remote->uploadAll();
        $postPhoto = $downloaded->get('postPhoto');
        $getPhoto = $downloaded->get('getPhoto');
        same('maxresdefault.jpg', $postPhoto->getName());
        same('maxresdefault_1.jpg', $getPhoto->getName());
        same(true, $postPhoto->getTempPath() !== $getPhoto->getTempPath());
        same(hash_file('sha256', $imageFixture), hash_file('sha256', $postPhoto->getFilePath()));
        same(hash_file('sha256', $imageFixture), hash_file('sha256', $getPhoto->getFilePath()));

        $boundary = 'uploader-' . bin2hex(random_bytes(8));
        $contents = file_get_contents($imageFixture);
        $body = "--$boundary\r\n"
            . "Content-Disposition: form-data; name=\"actual\"; filename=\"actual.jpg\"\r\n"
            . "Content-Type: image/jpeg\r\n\r\n"
            . $contents
            . "\r\n--$boundary--\r\n";
        $reply = file_get_contents($server . '/multipart', context: stream_context_create([
            'http' => [
                'method' => 'POST',
                'header' => 'Content-Type: multipart/form-data; boundary=' . $boundary,
                'content' => $body,
            ],
        ]));
        same([
            'fromHttp' => true,
            'name' => 'actual.jpg',
            'mime' => 'image/jpeg',
            'checksum' => hash_file('sha256', $imageFixture),
        ], json_decode($reply, true, flags: JSON_THROW_ON_ERROR));
    });

    $videoUpload = new Upload();
    $videoUpload->getConfigs()->set('video', (new VideoConfig())->setUploadPath($destination));
    $_FILES = ['video' => uploadData($videoFixture, 'video.mp4')];
    $video = $videoUpload->uploadFiles()->get('video');
    same(true, $video instanceof Video);
    same(16, $video->getWidth());
    same(16, $video->getHeight());
    same(1.0, $video->getDuration());
    same(true, $video->getBitrate() > 0);
    same(hash_file('sha256', $videoFixture), hash_file('sha256', $video->getFilePath()));

    $invalidConfig = new Upload();
    $invalidConfig->getConfigs()->set('photo', (new Config())->setUploadPath(''));
    $_FILES = ['photo' => uploadData($imageFixture, 'source.jpg')];
    expectUploadException(UploadException::class, Code::REMOTE_URI, $invalidConfig->uploadFiles(...));

    $pathConfig = new Config();
    same('', $pathConfig->setUploadPath('')->getUploadPath());
    same('/', $pathConfig->setUploadPath('/')->getUploadPath());
    same('uploads/', $pathConfig->setUploadPath('uploads///')->getUploadPath());

    same('application/octet-stream', Mimes::getFileType([
        'tmp_name' => $destination . '/missing-file',
        'type' => 'application/octet-stream',
    ]));

    $malformed = 'https://example.org:99999/a%20b.jpg';
    same('  ' . $malformed . '  ', UrlHelper::toUrl('  ' . $malformed . '  '));
    same($malformed, UrlHelper::punycodeDecode($malformed));
    same('https://пример.рф/a b', UrlHelper::punycodeDecode('https://xn--e1afmkfd.xn--p1ai/a%20b'));
    same('https://xn--e1afmkfd.xn--p1ai/a%20b', UrlHelper::toUrl('https://пример.рф/a b'));

    same('some text', UrlHelper::toUrl('some text'));
    same('/relative%20path', UrlHelper::punycodeDecode('/relative%20path'));
    same('https://example.org/a%20b.jpg', UrlHelper::toUrl('https://example.org/a b.jpg'));

    fwrite(STDOUT, 'Multipart, URL upload, image, video, collection and invalid input checks passed.' . PHP_EOL);
} finally {
    foreach (glob($destination . '/*') ?: [] as $path) {
        unlink($path);
    }
    rmdir($destination);
    restore_error_handler();
}
