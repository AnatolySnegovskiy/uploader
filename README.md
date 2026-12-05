# Uploader

An Object-Oriented library to upload files

Requires PHP 8.1 or later in the PHP 8 series and the Fileinfo extension.
Use a [currently supported PHP release](https://www.php.net/supported-versions.php) for production.

## Installation
```bash
composer require carriongrow/uploader
```

## Basic Usage

```php
use CarrionGrow\Uploader\Entity\Configs\VideoConfig;
use CarrionGrow\Uploader\Upload;


//<input type = "file" name = "test">
//<input type = "text" name = "test_text">
//<input type = "text" name = "video_test">
        
        $upload = new Upload();
        $newVideoConfig = new VideoConfig();
        $newVideoConfig->setMaxBitrate(100000);
        
        ## Default set config in collection ##
        $upload->getConfigs()->set('video_test', $newVideoConfig);
        
        ## BUILDER ##
        $upload->getConfigs() 
            ->new('test')->image() //new it's, set - input name field
            ->setUploadPath(__DIR__ . '/download') // path saved files, default: /yourProject/uploaded
            ->setFileName('newName') // the new name, if omitted, will be saved with the original name
            ->setMaxSize(1000) // max 1000 KiB
            ->setOverwrite(true)// Overwrite file
            ->save()

            ->new('test_text')->other()
            ->setAllowedTypes('doc|txt')
            ->save();

 
        $result = $upload->uploadAll();
        $testText = $result->get('test_text');
        $textPath = $testText->getFilePath();

        foreach ($result->getImages() as $image) {
            $a[] =
                [
                    $image->getName(),
                    $image->getRawName(),
                    $image->getWidth(),
                    $image->getHeight(),
                    $image->getSize()
                ];
            $image->toArray();
        }
```
Use `uploadFiles()` if the endpoint accepts only multipart file uploads.
`uploadAll()` also tries to fetch URL fields from `$_POST` and `$_GET`; use
`uploadPost()` or `uploadGet()` to select one source. Only pass trusted URLs
(or enforce your own hostname, network and redirect restrictions before using
these URL modes). Non-URL form fields are ignored.

### Custom Config Class

```php
use CarrionGrow\Uploader\Entity\Configs\Config;
use CarrionGrow\Uploader\Entity\Files\File;
use CarrionGrow\Uploader\Upload;

class HandlerCustom extends File
{
    public function behave(array $file): void
    {
        parent::behave($file);
        // Add validation or populate custom metadata.
    }
}

class ConfigCustom extends Config
{
    public function __construct()
    {
        parent::__construct();
        $this->handler = new HandlerCustom($this);
    }
}

$upload = new Upload();
$config = (new ConfigCustom())->setUploadPath(__DIR__ . '/download');
$upload->getConfigs()->set('custom_config', $config);
$result = $upload->uploadFiles();
```

## Tests

```bash
composer install
composer test
```

The test suite uses bundled local image and generated video fixtures. URL
upload tests use a temporary server bound to loopback, not third-party download
links.
