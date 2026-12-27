# File Bundle for Symfony

This bundle makes it easy to work with local and remote files in Symfony applications. It allows you to easily manage base64 encoded data URI's defined in [RFC 2397](https://www.rfc-editor.org/rfc/rfc2397.html), to parse and extract EXIF data from JPEG and TIFF images, to rasterize PDF documents as images, to extract text from PDF documents, and to upload and download files with remote storage services like Amazon S3 and Cloudflare R2.

## Installation

Install the bundle using Composer:

```sh
composer require 1tomany/file-bundle
```

## Basic usage

Every service is registered with its arguments and tags, so no additional service configuration is necessary. Inject the services you need by type:

```php
<?php

namespace App\File\Action\Handler;

use OneToMany\FileBundle\DataUri\DataDecoder;
use OneToMany\FileBundle\Exif\Contract\Reader\ExifTagReaderInterface;
use OneToMany\FileBundle\Pdf\Contract\PdfClientInterface;
use OneToMany\FileBundle\Storage\Contract\StorageClientInterface;

final readonly class UploadFileHandler
{
    public function __construct(
        private DataDecoder $dataDecoder,
        private ExifTagReaderInterface $exifTagReader,
        private PdfClientInterface $pdfClient,
        private StorageClientInterface $storageClient,
    ) {
    }
}
```

The `StorageClientInterface` service is only available when [storage is enabled](#enabling-storage).

## Configuration

Below is the complete configuration for this bundle with its default values. To customize it, create a file named `onetomany_file.yaml` in `config/packages/` and make the necessary changes.

```yaml
onetomany_file:
    pdf_client:
        vendor: 'poppler'

        poppler_client:
            pdfinfo_executable: 'pdfinfo'
            pdftoppm_executable: 'pdftoppm'
            pdftotext_executable: 'pdftotext'

    storage_client:
        enabled: false
        vendor: ~
        bucket: '@@not-a-real-bucket'
        custom_url: ~
        signed_url_lifetime: 3600

        amazon_client:
            bucket: ~
            custom_url: ~
            signed_url_lifetime: ~
            version: 'latest'
            region: 'us-east-1'
            endpoint: ~
            use_path_style_endpoint: false
            credentials:
                key: ~
                secret: ~
                token: ~
            retries: 3
            http:
                connect_timeout: ~
                timeout: ~

        mock_client:
            bucket: ~
            custom_url: ~
            signed_url_lifetime: ~
```

#### `onetomany_file.pdf_client.vendor`

The vendor used to read and convert PDF files. Possible values are:

- `poppler` The Poppler command line tools (default)
- `mock` A mock client for testing

You can also [add your own vendor](#adding-a-vendor).

#### `onetomany_file.pdf_client.poppler_client`

The names or paths of the `pdfinfo`, `pdftoppm`, and `pdftotext` executables. Use an absolute path if an executable is not located in your `$PATH`.

#### `onetomany_file.storage_client.enabled`

Registers the [storage](#storage) services. It is `false` by default, and `true` if any other option in the `storage_client` section is configured.

#### `onetomany_file.storage_client.vendor`

The storage vendor to use, which is required when storage is enabled. Possible values are:

- `amazon` Amazon S3 compatible client
- `mock` A mock client for testing

You can also [add your own vendor](#adding-a-storage-vendor).

#### `onetomany_file.storage_client.bucket`

The bucket where files will be uploaded. The `bucket`, `custom_url`, and `signed_url_lifetime` options can also be set for each client.

#### `onetomany_file.storage_client.custom_url`

The URL used to reference an uploaded file instead of the canonical URL of the storage service, like an Amazon CloudFront or public Cloudflare R2 bucket domain. For example, if it is `https://files.app-cdn.com`, the URL of a file with the key `users/10/files/avatar.png` is `https://files.app-cdn.com/users/10/files/avatar.png`.

#### `onetomany_file.storage_client.signed_url_lifetime`

The default number of seconds a [signed URL](#signing-urls) is valid, from 1 to 604800 (seven days).

## Data URIs

```php
<?php

use OneToMany\FileBundle\DataUri\DataDecoder;

$file = new DataDecoder()->decode('data:text/plain,Hello%2C%20world%21', name: 'hello.txt');

echo $file->getName();     // hello.txt
echo $file->getMimeType(); // text/plain
echo $file->getSize();     // 13
echo $file->read();        // Hello, world!
echo $file->toDataUri();   // data:text/plain;base64,SGVsbG8sIHdvcmxkIQ==
```

The temporary file is deleted when `$file` is destructed. See [Temporary Files](#temporary-files) to keep it.

### Decoding data

The `OneToMany\FileBundle\DataUri\DataDecoder` class has four methods:

| Method                            | Use when the data is               |
| --------------------------------- | ---------------------------------- |
| [`decode()`](#decode)             | A data URI, file, or URL           |
| [`decodeBase64()`](#decodebase64) | Base64 encoded, but not a data URI |
| [`decodeText()`](#decodetext)     | Plaintext                          |
| [`fromMarkdown()`](#frommarkdown) | Markdown                           |

Each method returns an object that implements `OneToMany\FileBundle\DataUri\Contract\Record\TemporaryFileInterface`.

By default, files are written to a `1tomany-files` directory inside the system's temporary directory. Pass a different root directory, which must be a writable absolute path, to the constructor to change this:

```php
$dataDecoder = new DataDecoder(rootDirectory: '/path/to/directory');
```

#### `decode()`

Use this method when the type or source of the data is unknown. It accepts:

- A data URI defined in [RFC 2397](https://www.rfc-editor.org/rfc/rfc2397.html)
- A file from an accessible filesystem
- An HTTP or HTTPS URL

| Argument                              | Description                                                                               |
| ------------------------------------- | ----------------------------------------------------------------------------------------- |
| `mixed $data`                         | The data URI, file, or URL to decode. Must be a non-empty string or `\Stringable` object. |
| `string\|FileType\|null $type = null` | The type of the temporary file. Detected if `null`.                                       |
| `?string $name = null`                | The name of the temporary file. Resolved or generated if empty.                           |

> [!WARNING]
> `decode()` reads any local file or URL the PHP process can access. Validate untrusted input before passing it to this method.

##### Type detection

When `$type` is `null`, the type is detected with the `mime_content_type()` function, except for files with an `.htm`, `.jpg`, or `.sql` extension, which use the type of that extension. The MIME type declared in a data URI is not used.

Provide `$type` when a more specific type is needed. For example, `mime_content_type()` may return `text/plain` for Markdown or CSV files:

```php
<?php

use OneToMany\FileBundle\DataUri\Contract\Enum\FileType;

$file = $dataDecoder->decode('/path/to/notes', FileType::Markdown);
$file = $dataDecoder->decode('/path/to/notes', 'text/markdown');
```

Unrecognized types resolve to `FileType::Other`, which has the MIME type `application/octet-stream` and no extension.

##### Filenames

Providing `$name` is useful for handling file uploads where the original filename is preferred over the random one PHP assigns. If it is empty, the name is taken from the file or URL path, and a random name is generated if that is not possible.

Names are kept as they are, except that any directories and surrounding whitespace are removed. Names taken from a URL are also decoded, so `My%20File.txt` becomes `My File.txt`. An `InvalidArgumentException` is thrown if the name contains a `NULL` byte. Generated names are a random UUID followed by the type's extension, if it has one. The extension is never added to any other name.

The name is only available from the `$name` property and `getName()` method. The name of the file on disk is a random UUID followed by the type's extension, if it has one. For example, a PDF named `/tmp/Project Plans` has the name `Project Plans` and a path like `/tmp/1tomany-files/1a2b3c4d/0b3f8f5e-6c1d-4a57-9e0b-2f4d8c7a6b19.pdf`. Provide `$name` again if you decode the path of a temporary file and want to keep its name.

> [!WARNING]
> A name can contain any other character, including spaces, quotes, and HTML. Escape it before using it in a URL, a page, or a shell command.

#### `decodeBase64()`

Use this method when the data is known to be base64 encoded but **not** encoded as a data URI.

| Argument                 | Description                 |
| ------------------------ | --------------------------- |
| `?string $data`          | The base64 encoded string   |
| `string\|FileType $type` | The type of the data        |
| `?string $name = null`   | See [Filenames](#filenames) |

```php
$file = $dataDecoder->decodeBase64('SGVsbG8sIHdvcmxkIQ==', 'text/plain', 'hello.txt');
```

#### `decodeText()`

Use this method when the data is known to be plaintext. An `InvalidArgumentException` is thrown if the type is not a text type.

| Argument                                 | Description                 |
| ---------------------------------------- | --------------------------- |
| `?string $text`                          | The plaintext string        |
| `string\|FileType $type = FileType::Txt` | The type of the text        |
| `?string $name = null`                   | See [Filenames](#filenames) |

```php
$file = $dataDecoder->decodeText('{"id": 10}', FileType::Json, 'data.json');
```

#### `fromMarkdown()`

Use this method when the data is known to be Markdown. Leading and trailing whitespace is removed.

| Argument               | Description                 |
| ---------------------- | --------------------------- |
| `?string $markdown`    | The Markdown string         |
| `?string $name = null` | See [Filenames](#filenames) |

```php
$file = $dataDecoder->fromMarkdown('**Hello, world!**', 'hello.md');
```

### Temporary files

| Method           | Description                                                              |
| ---------------- | ------------------------------------------------------------------------ |
| `getPath()`      | The absolute path of the file, also returned when cast to a string       |
| `getBase()`      | The directory that contains the file                                     |
| `getName()`      | The original name of the file, or a generated one                        |
| `getSize()`      | The size of the file in bytes                                            |
| `getType()`      | The `FileType` of the file                                               |
| `getExtension()` | The extension of the file's type, or `null` if it is unknown             |
| `getMimeType()`  | The MIME type of the file                                                |
| `getHash()`      | The SHA-256 hash of the file                                             |
| `getKey()`       | A key derived from the hash and random values, useful for object storage |
| `isEqual($file)` | `true` if both files have the same hash                                  |
| `isSame($file)`  | `true` if both files have the same hash and path                         |
| `exists()`       | `true` if the file exists                                                |
| `read()`         | The contents of the file                                                 |
| `toBase64()`     | The contents of the file encoded as base64                               |
| `toDataUri()`    | The contents of the file encoded as a data URI                           |
| `delete()`       | Deletes the file, and its base directory if `DataDecoder` created it     |
| `detach()`       | Makes the caller responsible for deleting the file                       |
| `isManaged()`    | `true` if the file is deleted when the object is destructed              |

Each `get` method also has a read-only property: `$path`, `$base`, `$name`, `$size`, `$type`, `$extension`, `$mimeType`, `$hash`, and `$key`.

```php
echo $file->name;     // hello.txt
echo $file->mimeType; // text/plain
```

By default, the file is deleted when the object is destructed, along with its base directory if `DataDecoder` created it. Call `detach()` to keep them:

```php
$path = $dataDecoder->decode('/path/to/file.pdf')->detach()->getPath();
```

After calling `detach()`, `delete()` has no effect.

> [!WARNING]
> Assign the returned object to a variable for as long as you need the file. Without `detach()`, chaining a method such as `getPath()` returns the path of a file that has already been deleted:
>
> ```php
> $path = $dataDecoder->decode('/path/to/file.pdf')->getPath();
>
> file_exists($path); // false
> ```

The `DataDecoder` methods use the `#[\NoDiscard]` attribute, so PHP triggers a warning if the returned object is not used. Cast the call to `(void)` if this is intentional.

### Serializer

The bundle registers `OneToMany\FileBundle\DataUri\Serializer\TemporaryFileNormalizer` with Symfony's Serializer component.

Properties with the type `TemporaryFileInterface` can be denormalized from a data URI, an HTTP or HTTPS URL, or a Symfony `File` or `UploadedFile` object. Any other string, including a file path, is treated as plaintext.

Temporary files are normalized to their name, size, and MIME type:

```json
{
  "name": "hello.txt",
  "size": 13,
  "mimeType": "text/plain"
}
```

`TemporaryFile` objects return the same data when encoded with `json_encode()`.

### Console

Use the `data-uri:encode-file` command to output a file as a base64 encoded data URI:

```sh
php bin/console data-uri:encode-file /path/to/file.png
```

## EXIF data

Inject `OneToMany\FileBundle\Exif\Contract\Reader\ExifTagReaderInterface` to read the EXIF data from JPEG and TIFF files:

```php
<?php

// $exifTags is an ExifMap object
$exifTags = $this->exifTagReader->read('/path/to/photo.jpeg');

echo $exifTags->has('FileName') ? 'Yes' : 'No'; // Yes
echo $exifTags->get('FileName')->value();       // photo.jpeg

// Iterate over the tags
foreach ($exifTags as $tag => $value) {
    printf("%s: %s\n", $tag, $value);
}
```

The `read()` method throws an exception if the file is not readable, is not an image, or its EXIF data cannot be read, such as a PNG file. Use the `readSafely()` method to get an empty `ExifMap` object instead of an exception. A JPEG file without EXIF data does not throw an exception, and still has tags such as `FileName` and `FileSize`.

Each tag value is an `ExifValue` object. It can represent an integer, a float, a string, an `ExifList`, or an `ExifMap`. Each element of an `ExifList` or `ExifMap` object is also an `ExifValue` object.

### Timestamps

The `ExifMap::getCapturedAt()` method attempts to create a `\DateTimeImmutable` object that best represents when the photo was taken. It analyzes the `DateTimeOriginal`, `DateTimeDigitized`, and `DateTime` tags, in that order, and returns the first valid timestamp.

The `ExifMap::getTimestamp(string $tag)` method attempts to convert any tag to a `\DateTimeImmutable` object. Only integers and strings are converted; any other value returns `null`.

### GPS coordinates

The `ExifMap::gps()` method converts the `GPSLatitude`, `GPSLatitudeRef`, `GPSLongitude`, `GPSLongitudeRef`, `GPSAltitude`, `GPSAltitudeRef`, `GPSDateStamp`, and `GPSTimeStamp` tags to a `GpsValue` object. It has four properties:

- `int|float|null $latitude`
- `int|float|null $longitude`
- `int|float|null $altitude`
- `?\DateTimeImmutable $capturedAt`

A positive `$altitude` is the number of meters above sea level, and a negative `$altitude` is the number of meters below it. The `$capturedAt` timestamp is only available if both the `GPSDateStamp` and `GPSTimeStamp` tags are present, and can differ from the value returned by `ExifMap::getCapturedAt()`.

An exception is thrown if a latitude or longitude tag has the wrong type, or if the latitude, longitude, or altitude is out of range. Altitude and timestamp tags with the wrong type are ignored.

### Binary conversion

Some EXIF tags store data encoded as binary bytes. For example, the `ComponentsConfiguration` tag stores a list of numbers as a NUL-terminated string. Control characters are converted to an integer or a list of integers so the data can be safely encoded as JSON and stored in a database as text.

## PDF files

Inject `OneToMany\FileBundle\Pdf\Contract\PdfClientInterface` to:

- Read PDF metadata such as the page count
- Rasterize one or more pages to JPEG or PNG images
- Extract text from one or more pages

### Installing Poppler

The default vendor uses the [Symfony Process Component](https://symfony.com/doc/current/components/process.html) to run the [Poppler](https://poppler.freedesktop.org/) command line tools. Ensure the `pdfinfo`, `pdftoppm`, and `pdftotext` executables are installed.

macOS:

```sh
brew install poppler
```

Debian and Ubuntu:

```sh
apt-get install poppler-utils
```

### Reading and converting files

```php
<?php

use OneToMany\FileBundle\Pdf\Contract\Enum\OutputType;

$pdf = $this->pdfClient->files->read('/path/to/file.pdf');

echo $pdf->pageCount;

// Rasterize each page to a 150 DPI PNG
foreach ($this->pdfClient->files->convert($pdf->path, outputType: OutputType::Png, resolution: 150) as $page) {
    file_put_contents("/tmp/{$page->getName()}", $page->data);
}

// Extract the text from pages 2 through 4
foreach ($this->pdfClient->files->convert($pdf->path, 2, 4, OutputType::Text) as $page) {
    echo $page->data;
}
```

The `convert()` method has the following arguments:

| Argument                                    | Description                                         |
| ------------------------------------------- | --------------------------------------------------- |
| `string $path`                              | The path of the PDF file                            |
| `int $firstPage = 1`                        | The first page to convert                           |
| `?int $lastPage = null`                     | The last page to convert                            |
| `OutputType $outputType = OutputType::Jpeg` | Convert each page to `Jpeg`, `Png`, or `Text`       |
| `int $resolution = 72`                      | The resolution in DPI, between 48 and 300 inclusive |

The Poppler client converts all remaining pages if `$lastPage` is `null`.

Converted pages are stored in memory, so `convert()` returns a `\Generator` that converts each page only when it is requested. Write the data of a page to the filesystem or use the `Page::toDataUri()` method to encode it as a data URI.

### Changing the vendor

The PDF client has two properties:

- `$vendor` The name of the vendor being used
- `$files` The client used to read and convert files

They are set from the `onetomany_file.pdf_client.vendor` option, and can be overwritten at runtime with the `use()` method:

```php
$pdf = $this->pdfClient->use('mock')->files->read('/path/to/file.pdf');
```

The client is a shared service, so the vendor stays changed for every other service that uses it.

### Adding a vendor

Create a class that implements the `OneToMany\FileBundle\Pdf\Contract\Client\FileClientInterface` interface and use the `#[AsTaggedItem]` attribute to name the vendor. You can extend the `OneToMany\FileBundle\Pdf\Bridge\AbstractFileClient` class to validate the arguments the same way as the other clients.

```php
<?php

namespace App\Pdf;

use OneToMany\FileBundle\Pdf\Bridge\AbstractFileClient;
use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;

#[AsTaggedItem('imagick')]
final readonly class ImagickFileClient extends AbstractFileClient
{
    // Implement the methods to satisfy the interface
}
```

Next, set the `onetomany_file.pdf_client.vendor` option to the name of the vendor:

```yaml
onetomany_file:
    pdf_client:
        vendor: 'imagick'
```

If your service isn't autoconfigured, tag it with `onetomany.file.pdf_file_client` and set the `vendor` attribute to the name of the vendor.

## Storage

Upload, download, and delete files with a remote storage service, and sign their URLs. Amazon S3 and S3 compatible services like Cloudflare R2 are supported with a small client built on the [Symfony HttpClient component](https://symfony.com/doc/current/http_client.html), so the AWS SDK is not required.

Any mention of Amazon S3 or AWS assumes you're using Amazon S3 itself or a compatible service.

### Enabling storage

Storage is disabled by default and is enabled when the `onetomany_file.storage_client` section is configured. The `vendor` option is required:

```yaml
onetomany_file:
    storage_client:
        vendor: 'amazon'
        bucket: 'storage-bucket'

        amazon_client:
            region: 'us-east-1'
            credentials:
                key: '%env(AWS_KEY)%'
                secret: '%env(AWS_SECRET)%'

when@test:
    onetomany_file:
        storage_client:
            vendor: 'mock'
```

To disable it again, set either `storage_client` or `storage_client.enabled` to `false`. None of the storage services are registered when it is disabled, so injecting the storage client fails when the container is compiled.

### Configuring Amazon S3

The options in the `amazon_client` section have the same names and format as the ones in the `aws` section used by the `aws/aws-sdk-php-symfony` package:

| Option                    | Default     | Description                                                               |
| ------------------------- | ----------- | ------------------------------------------------------------------------- |
| `version`                 | `latest`    | Only exists for compatibility and has no effect                           |
| `region`                  | `us-east-1` | The region of the bucket                                                  |
| `endpoint`                |             | The URL of an S3 compatible provider                                      |
| `use_path_style_endpoint` | `false`     | Add the bucket to the path of the URL instead of the host                 |
| `credentials.key`         |             | The access key ID                                                         |
| `credentials.secret`      |             | The secret access key                                                     |
| `credentials.token`       |             | The session token, only required with temporary credentials               |
| `retries`                 | `3`         | How many times to retry a request that fails because of a temporary error |
| `http.connect_timeout`    |             | The number of seconds to wait to connect                                  |
| `http.timeout`            |             | The number of seconds a request can take, including sending the file      |

The credentials must be configured explicitly. Unlike the AWS SDK, they are not found automatically from a shared credentials file, or an IAM role attached to an EC2 instance, ECS task, or EKS pod.

I highly recommend taking advantage of [Symfony secrets](https://symfony.com/doc/current/configuration/secrets.html) to store encrypted values of the `AWS_KEY` and `AWS_SECRET` environment variables.

Requests are sent with the `http_client` service if your application has one, so any default options you've configured for it, like a proxy, are used. Set `retries` to `0` if it already retries failed requests.

The regions in China have a different domain and require the `endpoint` option, for example, `https://s3.cn-north-1.amazonaws.com.cn`.

### Configuring Cloudflare R2

The Cloudflare R2 service is an Amazon S3 compatible provider. Change the region to `auto` and set the endpoint:

```yaml
onetomany_file:
    storage_client:
        vendor: 'amazon'
        bucket: 'storage-bucket'

        amazon_client:
            region: auto
            endpoint: 'https://<account_id>.r2.cloudflarestorage.com'
            credentials:
                key: '%env(AWS_KEY)%'
                secret: '%env(AWS_SECRET)%'
```

Replace `<account_id>` with the account ID found in the Cloudflare R2 dashboard; it's usually a 32 character hexadecimal string like `45242ae44b7b9f01930a43d617f9f7a8`.

Cloudflare R2 does not support making individual files public or private. Use a public bucket and the `custom_url` option for public files, and a private bucket with [signed URLs](#signing-urls) for private files.

### Configuring other providers

Most self-hosted providers, like MinIO, don't have a subdomain for each bucket and require the `use_path_style_endpoint` option:

```yaml
onetomany_file:
    storage_client:
        vendor: 'amazon'

        amazon_client:
            endpoint: 'http://localhost:9000'
            use_path_style_endpoint: true
```

### Uploading files

Inject `OneToMany\FileBundle\Storage\Contract\StorageClientInterface` into any service. The first argument is either a temporary file or the path of a local file:

```php
<?php

namespace App\File\Action\Handler;

use OneToMany\FileBundle\DataUri\DataDecoder;
use OneToMany\FileBundle\Storage\Contract\StorageClientInterface;

final readonly class UploadFileHandler
{
    public function __construct(
        private DataDecoder $dataDecoder,
        private StorageClientInterface $storageClient,
    ) {
    }

    public function __invoke(string $data): string
    {
        $file = $this->dataDecoder->decode($data);

        return $this->storageClient->files->upload($file, $file->getKey())->getUrl();
    }
}
```

The `upload()` method has the following arguments:

| Argument                               | Description                                                          |
| -------------------------------------- | -------------------------------------------------------------------- |
| `string\|TemporaryFileInterface $file` | The temporary file, or the path of the local file                    |
| `string $remoteKey`                    | The key of the uploaded file                                         |
| `?string $mimeType = null`             | The MIME type of the uploaded file. Resolved if empty.               |
| `bool $isPublic = true`                | Determines if anyone can access the file, or if it needs a signature |

If `$mimeType` is empty, the MIME type of the temporary file is used. If that is unknown, or `$file` is a path, it is guessed from the contents of the file. Some text formats, like CSS, CSV, and Markdown, are detected as `text/plain`, so provide the type to the `DataDecoder` or the `upload()` method when it matters.

The response has the key the file was saved under and its URL. Store the key from the response instead of `$remoteKey` because surrounding whitespace and leading slashes are removed from it:

```php
$response = $this->storageClient->files->upload($file, '/users/10/files/avatar.png');

$response->getKey(); // users/10/files/avatar.png
$response->getUrl(); // https://storage-bucket.s3.amazonaws.com/users/10/files/avatar.png
```

Use the `uploadPublic()` and `uploadPrivate()` methods to be explicit:

```php
$this->storageClient->files->uploadPublic($file, $remoteKey);
$this->storageClient->files->uploadPrivate($file, $remoteKey);
```

The URL of a private file is permanent, but can't be accessed without a signature. Store the remote key and [sign the URL](#signing-urls) each time it's needed.

### Signing URLs

Create a temporary URL that gives anyone who has it access to a private file:

```php
<?php

// Uses the `signed_url_lifetime` option
$response = $this->storageClient->files->signUrl($remoteKey);

// Valid for five minutes
$response = $this->storageClient->files->signUrl($remoteKey, 300);

// https://storage-bucket.s3.amazonaws.com/users/10/files/avatar.png?X-Amz-Algorithm=...
$response->getUrl();
```

The lifetime can't be longer than seven days. A URL signed with temporary credentials also stops working when the credentials expire.

Signing a URL doesn't make a network request, so it doesn't verify the file exists. The `custom_url` option is not used because the signature is only valid for the host of the storage service.

### Downloading files

The `download()` method returns a [temporary file](#temporary-files) named after the remote key:

```php
<?php

$file = $this->storageClient->files->download('users/10/files/avatar.png');

echo $file->getName(); // avatar.png
echo $file->getPath(); // /tmp/1tomany-files/1a2b3c4d/0b3f8f5e-6c1d-4a57-9e0b-2f4d8c7a6b19.png
```

The file is deleted when `$file` is destructed. Provide a directory and call `detach()` to keep it:

```php
$path = $this->storageClient->files->download($remoteKey, '/path/to/directory')->detach()->getPath();
```

The file is written directly to the directory. If it is empty, does not exist, or is not writable, the file is written to a `1tomany-files` directory inside the system's temporary directory instead. The file is only readable by the user that downloaded it. The type is [detected](#type-detection) from the contents of the file.

The mock client does not support downloading files and will throw an exception.

### Deleting files

```php
$response = $this->storageClient->files->delete($remoteKey);

$response->getKey(); // users/10/files/avatar.png
```

### Adding a storage vendor

Create a class that extends the `OneToMany\FileBundle\Storage\Bridge\AbstractFileClient` class, or implements the `OneToMany\FileBundle\Storage\Contract\Client\FileClientInterface` interface, and use the `#[AsTaggedItem]` attribute to name the vendor:

```php
<?php

namespace App\Storage;

use OneToMany\FileBundle\Storage\Bridge\AbstractFileClient;
use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;

#[AsTaggedItem('dropbox')]
final readonly class DropboxFileClient extends AbstractFileClient
{
    // Implement doUpload(), doDownload(), doDelete(), and doSignUrl()
}
```

The `AbstractFileClient` class validates the arguments, resolves the MIME type, creates and cleans up temporary files, and creates the responses, so each method is only responsible for the request to the storage service:

| Method         | Description                                                                        |
| -------------- | ---------------------------------------------------------------------------------- |
| `doUpload()`   | Uploads the file and returns its canonical URL. The `$customUrl` is applied to it. |
| `doDownload()` | Writes the contents of the file to the path, which is an empty file                |
| `doDelete()`   | Deletes the file                                                                   |
| `doSignUrl()`  | Returns the signed URL                                                             |

Next, set the `onetomany_file.storage_client.vendor` option to the name of the vendor. The `storage_client` options are not passed to your own clients, so configure the `$bucket`, `$customUrl`, and `$signedUrlLifetime` arguments of your service if it uses the constructor of `AbstractFileClient`.

If your service isn't autoconfigured, tag it with `onetomany.file.storage_file_client` and set the `vendor` attribute to the name of the vendor.

## Twig filters

### `filesize`

Converts a number of bytes to a human readable string. The filter is registered automatically if the `symfony/twig-bundle` package is installed. It has the following arguments:

- `scale` The number of decimals to display, between 0 and 4 inclusive. The default is 0.
- `spacer` The string that separates the filesize and unit. The default is an empty string.

```twig
{{ 851856|filesize(1) }} {# 831.9KB #}
{{ 851856|filesize(0, ' ') }} {# 832 KB #}
```

## Error handling

All exceptions thrown by this bundle implement `OneToMany\FileBundle\Contract\Exception\ExceptionInterface`:

- `OneToMany\FileBundle\Exception\InvalidArgumentException` is thrown when an argument is invalid, when an image cannot be read or has invalid GPS coordinates, or when the storage credentials are missing
- `OneToMany\FileBundle\Exception\LogicException` is thrown when an EXIF list or map is converted to a float
- `OneToMany\FileBundle\Exception\RuntimeException` is thrown when an operation fails, such as writing a file, converting a PDF, finding a Poppler executable, or uploading a file

The original exception, if there is one, is available from the `getPrevious()` method.

## Usage without Symfony

The classes can be used without a Symfony application or service container, however you will need to manually build a container when constructing a new instance of the `OneToMany\FileBundle\Pdf\PdfClient` or `OneToMany\FileBundle\Storage\StorageClient` classes.

```php
<?php

use OneToMany\FileBundle\DataUri\DataDecoder;
use OneToMany\FileBundle\Exif\Reader\ExifTagReader;
use OneToMany\FileBundle\Pdf\Bridge\Poppler\FileClient as PopplerFileClient;
use OneToMany\FileBundle\Pdf\PdfClient;
use OneToMany\FileBundle\Pdf\Resource\Registry as PdfRegistry;
use OneToMany\FileBundle\Storage\Bridge\Amazon\FileClient as AmazonFileClient;
use OneToMany\FileBundle\Storage\Bridge\Amazon\S3Client;
use OneToMany\FileBundle\Storage\Resource\Registry as StorageRegistry;
use OneToMany\FileBundle\Storage\StorageClient;
use Symfony\Component\DependencyInjection\ServiceLocator;

$dataDecoder = new DataDecoder();

$exifTagReader = new ExifTagReader();

$pdfClient = new PdfClient(
    'poppler',
    new PdfRegistry(
        new ServiceLocator([
            'poppler' => static fn () => new PopplerFileClient(),
        ]),
    ),
);

$storageClient = new StorageClient(
    'amazon',
    new StorageRegistry(
        new ServiceLocator([
            'amazon' => static fn () => new AmazonFileClient(
                'bucket',
                null,
                3600,
                new S3Client(
                    'us-east-1',
                    'aws-key',
                    'aws-secret',
                ),
            ),
        ]),
    ),
);
```

## Examples

Run and inspect the [`data-uri.php`](examples/data-uri.php) and [`pdf-client.php`](examples/pdf-client.php) files for more examples. Use the `--all` option to include examples that require network access.

```sh
php examples/data-uri.php [--all]
php examples/pdf-client.php
```

## Credits

- [Vic Cherubini](https://github.com/viccherubini), [1:N Labs, LLC](https://1tomany.com)

## License

[The MIT License](LICENSE)
