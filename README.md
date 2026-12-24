# File Bundle for Symfony

This bundle has the tools our Symfony applications use to work with files:

| Feature                       | Namespace                      | Description                                                                        |
| ----------------------------- | ------------------------------ | ---------------------------------------------------------------------------------- |
| [Data URIs](#data-uris)       | `OneToMany\FileBundle\DataUri` | Convert data URIs, files, URLs, base64 encoded data, and text into temporary files |
| [EXIF data](#exif-data)       | `OneToMany\FileBundle\Exif`    | Read EXIF tags, timestamps, and GPS coordinates from JPEG and TIFF files           |
| [PDF files](#pdf-files)       | `OneToMany\FileBundle\Pdf`     | Read metadata, rasterize pages, and extract text from PDF files                    |
| [Twig filters](#twig-filters) | `OneToMany\FileBundle\Twig`    | Format a number of bytes as a human readable filesize                              |

It replaces the `1tomany/data-uri`, `1tomany/exif-tools`, `1tomany/pdf-pack`, and `1tomany/twig-filesize` packages. See the [changelog](CHANGELOG.md) to migrate from them.

## Requirements

- PHP 8.5 or higher
- The `bcmath`, `ctype`, `exif`, `fileinfo`, and `mbstring` extensions
- Symfony 8.2 or higher components (installed by Composer)
- [Poppler](#installing-poppler) to read and convert PDF files

## Installation

```sh
composer require 1tomany/file-bundle
```

Symfony Flex enables the bundle automatically. If you do not use Flex, enable it in `config/bundles.php`:

```php
<?php

return [
    // ...
    OneToMany\FileBundle\FileBundle::class => ['all' => true],
];
```

Every service is registered with its arguments and tags, so no additional service configuration is necessary. Inject the services you need by type:

```php
<?php

namespace App\File\Action\Handler;

use OneToMany\FileBundle\DataUri\DataDecoder;
use OneToMany\FileBundle\Exif\Contract\Reader\ExifTagReaderInterface;
use OneToMany\FileBundle\Pdf\Contract\PdfClientInterface;

final readonly class UploadFileHandler
{
    public function __construct(
        private DataDecoder $dataDecoder,
        private ExifTagReaderInterface $exifTagReader,
        private PdfClientInterface $pdfClient,
    ) {
    }
}
```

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
```

#### `onetomany_file.pdf_client.vendor`

The vendor used to read and convert PDF files. Possible values are:

- `poppler` The Poppler command line tools (default)
- `mock` A mock client for testing

You can also [add your own vendor](#adding-a-vendor).

#### `onetomany_file.pdf_client.poppler_client`

The names or paths of the `pdfinfo`, `pdftoppm`, and `pdftotext` executables. Use an absolute path if an executable is not located in your `$PATH`.

## Data URIs

```php
<?php

use OneToMany\FileBundle\DataUri\DataDecoder;

$file = new DataDecoder()->decode('data:text/plain,Hello%2C%20world%21', name: 'hello.txt');

echo $file->getName();   // hello.txt
echo $file->getFormat(); // text/plain
echo $file->getSize();   // 13
echo $file->read();      // Hello, world!
echo $file->toDataUri(); // data:text/plain;base64,SGVsbG8sIHdvcmxkIQ==
```

The temporary file is deleted when `$file` is destructed. See [Temporary Files](#temporary-files) to keep it.

### Decoding Data

The `OneToMany\FileBundle\DataUri\DataDecoder` class has four methods:

| Method                            | Use when the data is               |
| --------------------------------- | ---------------------------------- |
| [`decode()`](#decode)             | A data URI, file, or URL           |
| [`decodeBase64()`](#decodebase64) | Base64 encoded, but not a data URI |
| [`decodeText()`](#decodetext)     | Plaintext                          |
| [`fromMarkdown()`](#frommarkdown) | Markdown                           |

Each method returns an object that implements `OneToMany\FileBundle\DataUri\Contract\Record\TemporaryFileInterface`.

Files are written to a `1tomany-data-uri` directory inside the system's temporary directory. Pass a different root directory, which must be a writable absolute path, to the constructor to change this:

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

##### Type Detection

When `$type` is `null`, the type is detected with the `mime_content_type()` function, except for files with an `.htm` or `.jpg` extension, which keep that extension. The MIME type declared in a data URI is not used.

Provide `$type` when a more specific type is needed. For example, `mime_content_type()` may return `text/plain` for Markdown or CSV files:

```php
<?php

use OneToMany\FileBundle\DataUri\Contract\Enum\FileType;

$file = $dataDecoder->decode('/path/to/notes', FileType::Markdown);
$file = $dataDecoder->decode('/path/to/notes', 'text/markdown');
```

Unrecognized types resolve to `FileType::Other`, which has the MIME type `application/octet-stream` and no extension.

##### File Names

Providing `$name` is useful for handling file uploads where the original filename is preferred over the random one PHP assigns. If it is empty, the name is taken from the file or URL path, and a random name is generated if that is not possible.

Names are normalized: characters other than ASCII letters, numbers, `@`, and `.` are replaced with hyphens, and the type's extension is appended if it is missing. For example, `hello_world.txt` becomes `hello-world.txt`.

#### `decodeBase64()`

Use this method when the data is known to be base64 encoded but **not** encoded as a data URI.

| Argument                 | Description                   |
| ------------------------ | ----------------------------- |
| `?string $data`          | The base64 encoded string     |
| `string\|FileType $type` | The type of the data          |
| `?string $name = null`   | See [File Names](#file-names) |

```php
$file = $dataDecoder->decodeBase64('SGVsbG8sIHdvcmxkIQ==', 'text/plain', 'hello.txt');
```

#### `decodeText()`

Use this method when the data is known to be plaintext. An `InvalidArgumentException` is thrown if the type is not a text type.

| Argument                                 | Description                   |
| ---------------------------------------- | ----------------------------- |
| `?string $text`                          | The plaintext string          |
| `string\|FileType $type = FileType::Txt` | The type of the text          |
| `?string $name = null`                   | See [File Names](#file-names) |

```php
$file = $dataDecoder->decodeText('{"id": 10}', FileType::Json, 'data.json');
```

#### `fromMarkdown()`

Use this method when the data is known to be Markdown. Leading and trailing whitespace is removed.

| Argument               | Description                   |
| ---------------------- | ----------------------------- |
| `?string $markdown`    | The Markdown string           |
| `?string $name = null` | See [File Names](#file-names) |

```php
$file = $dataDecoder->fromMarkdown('**Hello, world!**', 'hello.md');
```

### Temporary Files

| Method           | Description                                                                      |
| ---------------- | -------------------------------------------------------------------------------- |
| `getPath()`      | The absolute path of the file, also returned when cast to a string               |
| `getBase()`      | The directory created for a named file, or `null` if the name was generated      |
| `getName()`      | The name of the file                                                             |
| `getSize()`      | The size of the file in bytes                                                    |
| `getType()`      | The `FileType` of the file                                                       |
| `getExtension()` | The extension of the file's type, or `null` if it is unknown                     |
| `getFormat()`    | The MIME type of the file                                                        |
| `getHash()`      | The SHA-256 hash of the file                                                     |
| `getKey()`       | A key derived from the hash, base directory, and name, useful for object storage |
| `isEqual($file)` | `true` if both files have the same hash                                          |
| `isSame($file)`  | `true` if both files have the same hash and path                                 |
| `exists()`       | `true` if the file exists                                                        |
| `read()`         | The contents of the file                                                         |
| `toBase64()`     | The contents of the file encoded as base64                                       |
| `toDataUri()`    | The contents of the file encoded as a data URI                                   |
| `delete()`       | Deletes the file and its base directory                                          |
| `detach()`       | Makes the caller responsible for deleting the file                               |
| `isManaged()`    | `true` if the file is deleted when the object is destructed                      |

By default, the file and its base directory are deleted when the object is destructed. Call `detach()` to keep them:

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
  "format": "text/plain"
}
```

### Console

Use the `data-uri:encode-file` command to output a file as a base64 encoded data URI:

```sh
php bin/console data-uri:encode-file /path/to/file.png
```

## EXIF Data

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

### GPS Coordinates

The `ExifMap::gps()` method converts the `GPSLatitude`, `GPSLatitudeRef`, `GPSLongitude`, `GPSLongitudeRef`, `GPSAltitude`, `GPSAltitudeRef`, `GPSDateStamp`, and `GPSTimeStamp` tags to a `GpsValue` object. It has four properties:

- `int|float|null $latitude`
- `int|float|null $longitude`
- `int|float|null $altitude`
- `?\DateTimeImmutable $capturedAt`

A positive `$altitude` is the number of meters above sea level, and a negative `$altitude` is the number of meters below it. The `$capturedAt` timestamp is only available if both the `GPSDateStamp` and `GPSTimeStamp` tags are present, and can differ from the value returned by `ExifMap::getCapturedAt()`.

An exception is thrown if a latitude or longitude tag has the wrong type, or if the latitude, longitude, or altitude is out of range. Altitude and timestamp tags with the wrong type are ignored.

### Binary Conversion

Some EXIF tags store data encoded as binary bytes. For example, the `ComponentsConfiguration` tag stores a list of numbers as a NUL-terminated string. Control characters are converted to an integer or a list of integers so the data can be safely encoded as JSON and stored in a database as text.

## PDF Files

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

### Reading and Converting Files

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

### Changing the Vendor

The PDF client has two properties:

- `$vendor` The name of the vendor being used
- `$files` The client used to read and convert files

They are set from the `onetomany_file.pdf_client.vendor` option, and can be overwritten at runtime with the `use()` method:

```php
$pdf = $this->pdfClient->use('mock')->files->read('/path/to/file.pdf');
```

The client is a shared service, so the vendor stays changed for every other service that uses it.

### Adding a Vendor

Create a class that implements the `OneToMany\FileBundle\Pdf\Contract\Client\FileClientInterface` interface and use the `#[AsTaggedItem]` attribute to name the vendor. You can extend the `OneToMany\FileBundle\Pdf\Bridge\AbstractFileClient` class to validate the arguments the same way as the other clients.

```php
<?php

namespace App\Pdf;

use OneToMany\FileBundle\Pdf\Bridge\AbstractFileClient;
use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;

#[AsTaggedItem('imagick')]
final readonly class ImagickFileClient extends AbstractFileClient
{
    // Implement the convert() and read() methods to satisfy the interface
}
```

Next, set the `onetomany_file.pdf_client.vendor` option to the name of the vendor:

```yaml
onetomany_file:
    pdf_client:
        vendor: 'imagick'
```

If your service isn't autoconfigured, tag it with `onetomany.file.pdf_file_client` and set the `vendor` attribute to the name of the vendor.

## Twig Filters

### `filesize`

Converts a number of bytes to a human readable string. This filter requires the `symfony/twig-bundle` package and has the following arguments:

- `scale` The number of decimals to display, between `0` and `4` inclusive. The default is `0`.
- `spacer` The string that separates the filesize and unit. The default is an empty string.

```twig
{{ 851856|filesize(1) }} {# 831.9KB #}
{{ 851856|filesize(0, ' ') }} {# 832 KB #}
```

## Error Handling

All exceptions thrown by this bundle implement `OneToMany\FileBundle\Contract\Exception\ExceptionInterface`:

- `OneToMany\FileBundle\Exception\InvalidArgumentException` is thrown when an argument is invalid, or when an image cannot be read or has invalid GPS coordinates
- `OneToMany\FileBundle\Exception\LogicException` is thrown when an EXIF list or map is converted to a float
- `OneToMany\FileBundle\Exception\RuntimeException` is thrown when an operation fails, such as writing a file, converting a PDF, or finding a Poppler executable

The original exception, if there is one, is available from the `getPrevious()` method.

## Usage Without Symfony

The classes can be used without a Symfony application or service container:

```php
<?php

use OneToMany\FileBundle\DataUri\DataDecoder;
use OneToMany\FileBundle\Exif\Reader\ExifTagReader;
use OneToMany\FileBundle\Pdf\Bridge\Poppler\FileClient;
use OneToMany\FileBundle\Pdf\PdfClient;
use OneToMany\FileBundle\Pdf\Resource\Registry;
use Symfony\Component\DependencyInjection\ServiceLocator;

$dataDecoder = new DataDecoder();

$exifTagReader = new ExifTagReader();

$pdfClient = new PdfClient(
    'poppler',
    new Registry(
        new ServiceLocator([
            'poppler' => static fn() => new FileClient(),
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
