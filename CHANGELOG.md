# Changelog

## 0.5.0

- Added the read-only `$hash`, `$path`, `$base`, `$name`, `$size`, `$type`, `$extension`, `$mimeType`, and `$key` properties to `TemporaryFile` and `TemporaryFileInterface`. They have the same values as the methods that start with `get`.
- **Classes that implement `TemporaryFileInterface` must have these properties.** Add them to your own classes if they implement it. Classes that extend `TemporaryFile` can only redeclare `$extension` and `$mimeType`.
- `TemporaryFile` implements `\JsonSerializable`, so `json_encode()` returns an object with the `name`, `size`, and `mimeType` of the file instead of an empty object. This is the same data returned by `TemporaryFileNormalizer`.

## 0.4.0

- **Renamed the `getFormat()` method to `getMimeType()`** in `FileType`, `OutputType`, `TemporaryFile`, and `TemporaryFileInterface`. Rename the method in your own classes if they implement `TemporaryFileInterface`.
- **Renamed the `FileType::createFromType()` method to `FileType::fromMimeType()`**, and its `$type` argument to `$mimeType`
- **Renamed the `FileType::createFromPath()` method to `FileType::fromPath()`**
- **Renamed the `format` key to `mimeType` in the array returned by `TemporaryFileNormalizer::normalize()`.** Update any client that reads this key from a serialized `TemporaryFileInterface` object.
- Added the `Sql` case and `isSql()` method to `FileType`. It is a text and document type with the MIME type `application/sql`, and is also resolved from `application/x-sql`, `text/sql`, and `text/x-sql`. Add the case to any `match` expression that handles every `FileType`.
- **Files with an `.sql` extension now have the type `FileType::Sql`.** They were detected by their contents before, which is usually `text/plain`, so their MIME type is now `application/sql` and the extension of their path and key is `.sql` instead of `.txt`.
- Fixed the PHPStan assertions of the `isDocument()` and `isText()` methods of `FileType`, which were missing the `Js` case

## 0.3.0

- Added the `$key` property and `getKey()` method to `UploadResponse`, which return the key the file was saved under. Surrounding whitespace and leading slashes are removed from it, so it can be different from the `$remoteKey` argument of the `upload()` method.
- **The constructor of `UploadResponse` requires the `$key` argument before `$url`.** Update the `upload()` method of your own storage clients to return `new UploadResponse($key, $url)` if they implement `FileClientInterface` without extending `AbstractFileClient`.
- **The `upload()`, `download()`, `delete()`, and `signUrl()` methods of the storage `AbstractFileClient` are now final.** They validate the arguments and create the responses. If your own storage client extends it, replace them with the `doUpload()`, `doDownload()`, `doDelete()`, and `doSignUrl()` methods, which are given the validated arguments. `doUpload()` and `doSignUrl()` return the URL as a string, `doDownload()` writes the contents to the path it is given, and `doDelete()` returns nothing.
- **Downloaded files are stored in the same `1tomany-files` directory as the files created by `DataDecoder`.** Each file has its own base directory, which is deleted with the file, and is named with a random UUID instead of the `__onetomany__storage_` prefix. Files downloaded to the `$localDirectory` argument are still written directly to it, but are also named with a random UUID.
- Fixed an exception thrown when a file is downloaded to the current directory with `.`. Files downloaded to a relative directory now have an absolute path.
- The `download()` method of the mock storage client throws an `InvalidArgumentException` if the remote key is empty

## 0.2.0

- **Names are no longer normalized.** `DataDecoder` keeps the original name of a file, so `Hello_World 1.txt` is no longer changed to `Hello-World-1.txt`. Directories and surrounding whitespace are still removed. `getName()` can now contain spaces, Unicode, and characters like `#` and `?`, so escape them where needed. Names that are only an extension, like `.pdf`, are also kept instead of being replaced with a random name.
- **`getPath()` no longer contains the name of the file.** Files created by `DataDecoder` are stored as a random UUID followed by the type's extension, if it has one. Use `getName()` instead of the basename of the path. This includes the `getName()` method of the object returned when a PDF is read, because it is the basename of the path. Provide the `$name` argument if you decode the path of a temporary file and want to keep its name.
- Names taken from a URL are decoded, so `My%20File.txt` becomes `My File.txt`
- Added the optional `$name` argument to `FileType::createFromPath()`, which is used instead of the path to find the `.htm` and `.jpg` extensions
- Removed the `FilenameHelper::normalize()` method
- `FilenameHelper::generate()` returns lowercase hexadecimal characters to avoid generating real words
- **`getName()` only adds the type's extension to generated names.** A PDF named `Project Plans` keeps that name, and only its path ends in `.pdf`.
- **`getKey()` no longer contains the name of the file or its base directory.** They are replaced with 8 random hexadecimal characters and a random UUID, followed by the type's extension, so the key is different for every `TemporaryFile` object.
- Generated names are now a UUID followed by the type's extension, if it has one
- Every file created by `DataDecoder` has its own base directory, and `getBase()` never returns `null`
- Removed the `TemporaryFile::fromPath()` method. Use the constructor instead, or `DataDecoder::decode()` to make a temporary copy of a file.
- Removed the `$base` argument from the constructor of `TemporaryFile`. The base directory is the one that contains the file, and is only deleted if the new `$ownsBase` argument of the constructor is `true`. The path must include a directory, so `file.txt` is no longer valid, but `/path/to/file.txt` is.
- Changed the directory where temporary files are stored from `1tomany-data-uri` to `1tomany-files`
- Added the `symfony/uid` package
- `DataDecoder` throws an `InvalidArgumentException` if the name contains a `NULL` byte
- The key is now encoded in the URL returned by `upload()` when the `custom_url` option is used

## 0.1.0

This release merges the `1tomany/storage-bundle` package into the bundle. Its namespace changed from `OneToMany\StorageBundle` to `OneToMany\FileBundle\Storage`. It is disabled unless it is configured, but every application now needs the `simplexml` extension and will install the `symfony/http-client` package.

To migrate an application from version 5.0 of `1tomany/storage-bundle`:

- Remove the old package with Composer and `OneToMany\StorageBundle\StorageBundle` from `config/bundles.php`
- Replace the old namespace in your application with the new one
- Replace `OneToMany\StorageBundle\Contract\Exception\ExceptionInterface` with `OneToMany\FileBundle\Contract\Exception\ExceptionInterface`, and the `OneToMany\StorageBundle\Exception` namespace with `OneToMany\FileBundle\Exception`
- Move the `onetomany_storage` options in `config/packages/onetomany_storage.yaml` to `onetomany_file.storage_client` in `config/packages/onetomany_file.yaml`:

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
    ```

- Set the `vendor` option. It is required and no longer defaults to `mock`.
- Rename the `$localPath` argument of the `upload()`, `uploadPublic()`, and `uploadPrivate()` methods to `$file`. It also accepts a `TemporaryFileInterface` object, and uses its MIME type when `$mimeType` is empty.
- Update calls to `download()`. It returns a `TemporaryFileInterface` object instead of a `DownloadResponse`, which was removed. **The file is deleted when the object is destructed**, so call `detach()` to keep it.
- Update the `upload()` and `download()` methods of your own storage clients to match `OneToMany\FileBundle\Storage\Contract\Client\FileClientInterface`
- Update the order of the arguments if you construct `OneToMany\FileBundle\Storage\Bridge\Amazon\FileClient` yourself. The `$s3Client` argument is now last, and the `$customUrl` and `$signedUrlLifetime` arguments are required.
- Pass the `$customUrl` and `$signedUrlLifetime` arguments if you construct `OneToMany\FileBundle\Storage\Bridge\Mock\FileClient` yourself, or if your own storage client uses the constructor of `OneToMany\FileBundle\Storage\Bridge\AbstractFileClient`. They are now required.
- Rename the `onetomany.storage.file_client` tag to `onetomany.file.storage_file_client` if you tag a storage client yourself

See the [changelog](https://github.com/1tomany/storage-bundle/blob/master/CHANGELOG.md) of `1tomany/storage-bundle` first if you use version 4.0 or older.

## 0.0.2

- Updated verbiage `README.md`

## 0.0.1

This is the first release. It requires PHP 8.5 and Symfony 8.2.

It merges the following packages into a single bundle. Each one has its own namespace, and everything below that namespace, other than the exceptions and PDF clients, has the same structure as before:

| Package                 | Old namespace         | New namespace                  |
| ----------------------- | --------------------- | ------------------------------ |
| `1tomany/data-uri`      | `OneToMany\DataUri`   | `OneToMany\FileBundle\DataUri` |
| `1tomany/exif-tools`    | `OneToMany\ExifTools` | `OneToMany\FileBundle\Exif`    |
| `1tomany/pdf-pack`      | `OneToMany\PdfPack`   | `OneToMany\FileBundle\Pdf`     |
| `1tomany/twig-filesize` | `OneToMany\Twig`      | `OneToMany\FileBundle\Twig`    |

To migrate an application from these packages:

- Remove the old packages with Composer and require `1tomany/file-bundle`
- Replace the old namespaces in your application with the new ones
- Replace the `ExceptionInterface` of each package with `OneToMany\FileBundle\Contract\Exception\ExceptionInterface`. All exceptions thrown by the bundle implement it.
- Replace the `OneToMany\DataUri\Exception` and `OneToMany\ExifTools\Exception` namespaces with `OneToMany\FileBundle\Exception`
- Replace `OneToMany\DataUri\Exception\DomainException`, `OneToMany\PdfPack\Exception\DomainException`, and `OneToMany\PdfPack\Exception\RangeException` with `OneToMany\FileBundle\Exception\InvalidArgumentException`. It does not extend `\DomainException` or `\RangeException`, so update any code that catches those.
- Catch `OneToMany\FileBundle\Pdf\Exception\RuntimeException` instead of a `DomainException` when a Poppler executable cannot be found
- Replace `OneToMany\DataUri\DataUriBundle` and `OneToMany\PdfPack\PdfPackBundle` with `OneToMany\FileBundle\FileBundle` in `config/bundles.php`
- Move the `onetomany_pdfpack` options in `config/packages/onetomany_pdfpack.yaml` to `onetomany_file.pdf_client` in `config/packages/onetomany_file.yaml`:

    ```yaml
    onetomany_file:
        pdf_client:
            vendor: 'poppler'

            poppler_client:
                pdfinfo_executable: 'pdfinfo'
                pdftoppm_executable: 'pdftoppm'
                pdftotext_executable: 'pdftotext'
    ```

- Rename the `pdfinfo_binary`, `pdftoppm_binary`, and `pdftotext_binary` options to `pdfinfo_executable`, `pdftoppm_executable`, and `pdftotext_executable`, as shown above
- Replace `RuntimeException::binaryProcessFailed()` with `RuntimeException::executableProcessFailed()`, and rename the `$pdfInfoBinary`, `$pdfToPpmBinary`, and `$pdfToTextBinary` arguments of the Poppler client to `$pdfInfoExecutable`, `$pdfToPpmExecutable`, and `$pdfToTextExecutable`
- Remove the `OneToMany\Twig\FilesizeExtension` service definition. The bundle registers the extension.
- Remove any service definitions for the EXIF classes. `OneToMany\FileBundle\Exif\Contract\Reader\ExifTagReaderInterface` can now be autowired.
- PDF providers are now called vendors:
    - Rename the `provider` and `poppler_provider` options to `vendor` and `poppler_client`, as shown above
    - Replace `ProviderInterface` with `OneToMany\FileBundle\Pdf\Contract\Client\FileClientInterface`. Remove the `getProvider()` method and name the vendor with the `#[AsTaggedItem]` attribute, and rename the `$fromPage` and `$toPage` arguments of `convert()` to `$firstPage` and `$lastPage`.
    - Validate the arguments in your own clients, or extend `OneToMany\FileBundle\Pdf\Bridge\AbstractFileClient` and use its methods. They are no longer validated before your client is called.
    - Replace `MockProvider` and `PopplerProvider` with the `FileClient` classes in `OneToMany\FileBundle\Pdf\Bridge\Mock` and `OneToMany\FileBundle\Pdf\Bridge\Poppler`
    - Replace `FilesInterface` with `FileClientInterface`, which has the same resolution constants. The `Files` class was removed.
    - Construct the `Registry` with a PSR-11 container, like a Symfony `ServiceLocator`, that is indexed by vendor
    - Vendor names are no longer trimmed or converted to lowercase
    - Rename the `onetomany.pdfpack.provider` tag to `onetomany.file.pdf_file_client`, and set its `vendor` attribute, if you tag a PDF client yourself

It also fixes the following bugs:

- `ExifValue::toFloat()` returned `null` instead of `0.0` for the string `0`
- `DataDecoder::decode()` threw a Symfony exception when the path of the temporary file was too long
- The Poppler client threw a Symfony exception when a process could not be started
