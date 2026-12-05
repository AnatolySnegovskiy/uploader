<?php

declare(strict_types=1);

use CarrionGrow\Uploader\Upload;

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || ($_SERVER['REQUEST_URI'] ?? '') !== '/multipart') {
    return false;
}

require dirname(__DIR__) . '/vendor/autoload.php';

$destination = getenv('UPLOADER_TEST_DESTINATION');
if ($destination === false || !is_dir($destination)) {
    throw new RuntimeException('Missing test destination');
}

$fromHttp = is_uploaded_file($_FILES['actual']['tmp_name']);
$upload = new Upload();
$upload->getConfigs()->new('actual')->image()->setUploadPath($destination)->setAllowedTypes('jpg')->save();
$image = $upload->uploadFiles()->get('actual');

header('Content-Type: application/json');
echo json_encode([
    'fromHttp' => $fromHttp,
    'name' => $image->getName(),
    'mime' => $image->getType(),
    'checksum' => hash_file('sha256', $image->getFilePath()),
], JSON_THROW_ON_ERROR);
