# Uploader

[![PHP compatibility](https://github.com/AnatolySnegovskiy/uploader/actions/workflows/ci.yml/badge.svg?branch=master)](https://github.com/AnatolySnegovskiy/uploader/actions/workflows/ci.yml)
[![Code quality](https://github.com/AnatolySnegovskiy/uploader/actions/workflows/quality.yml/badge.svg?branch=master)](https://github.com/AnatolySnegovskiy/uploader/actions/workflows/quality.yml)
[![Packagist version](https://img.shields.io/packagist/v/carriongrow/uploader)](https://packagist.org/packages/carriongrow/uploader)
[![PHP 8.1+](https://img.shields.io/badge/PHP-8.1%2B-777BB4?logo=php&logoColor=white)](composer.json)
[![MIT license](https://img.shields.io/badge/license-MIT-blue)](LICENSE.md)

A framework-independent PHP library for receiving files from multipart forms and,
when explicitly needed, importing files from URLs. Configure each form field
independently, inspect image or video metadata, and choose how to handle failures.

## Installation

Install the published package with [Composer](https://getcomposer.org/):

```sh
composer require carriongrow/uploader
```

The default branch requires PHP 8.1–8.x and the Fileinfo extension and is tested
on PHP 8.1 through 8.6. Use a
[currently supported PHP release](https://www.php.net/supported-versions.php)
in production. The stable badge reflects the latest tagged release, not
unreleased changes. To try fixes from the default branch before a tag is
published, explicitly opt into the development version:

```sh
composer require carriongrow/uploader:dev-master
```

## Quick start

Send a multipart form with a file field named `photo` (for example,
`<input type="file" name="photo">`). The destination should be outside the
public web root.

```php
<?php

use CarrionGrow\Uploader\Upload;

require __DIR__ . '/vendor/autoload.php';

$upload = new Upload();
$upload->getConfigs()
    ->new('photo')->image()
    ->setUploadPath(dirname(__DIR__) . '/private-uploads')
    ->setAllowedTypes('jpg|png')
    ->setMaxSize(2048) // KiB
    ->save();

$photos = $upload->uploadFiles()->getImages();
$photo = $photos['photo'];
printf(
    "Saved %s (%d × %d)\n",
    $photo->getName(),
    $photo->getWidth(),
    $photo->getHeight(),
);
```

Use `other()` for general files. For video, configure the existing
`VideoConfig` directly:

```php
<?php

use CarrionGrow\Uploader\Entity\Configs\VideoConfig;
use CarrionGrow\Uploader\Upload;

require __DIR__ . '/vendor/autoload.php';

$upload = new Upload();
$video = (new VideoConfig())
    ->setUploadPath(dirname(__DIR__) . '/private-uploads')
    ->setAllowedTypes('mp4')
    ->setEncryptName(true)
    ->setMaxDuration(30)
    ->setSkipError(true);

$upload->getConfigs()->set('clip', $video);
$result = $upload->uploadFiles();

foreach ($result->getVideos() as $uploadedVideo) {
    printf("Saved %s (%.1f s)\n", $uploadedVideo->getName(), $uploadedVideo->getDuration());
}

foreach ($result->getErrors() as $field => $error) {
    printf("%s: %s\n", $field, $error->getMessage());
}
```

| Method | Input |
| --- | --- |
| `uploadFiles()` | Multipart files in `$_FILES` |
| `uploadPost()` | URL fields in `$_POST` |
| `uploadGet()` | URL fields in `$_GET` |
| `uploadAll()` | Files and URL fields from all three inputs |

On failure, the library throws an upload exception unless the corresponding
configuration enables `setSkipError(true)`, in which case the failure is
available in `getErrors()`. With no uploads at all, it throws
`FilesException` with `Code::NOT_FILE`.

Only enable the URL methods for trusted URLs or after applying your own
hostname, network, and redirect restrictions. For ordinary uploads, use
`uploadFiles()` and set an explicit type allowlist and file-size limit.

## Development

```sh
composer install
composer check
```

| Command | Check |
| --- | --- |
| `composer test` | Integration tests and regression checks |
| `composer lint` | PSR-12 style via PHP_CodeSniffer |
| `composer lint:fix` | Apply available PHP_CodeSniffer fixes |
| `composer analyse` | PHPStan (level 5) across `src/` |
| `composer check` | Run lint, analysis, and tests |

Integration tests exercise real multipart requests and URL
imports on a temporary loopback server, and check image and video metadata
against bundled fixtures. They do not call any third-party servers.

## License

Released under the [MIT license](LICENSE.md).
