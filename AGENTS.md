# file-bundle

## Project overview

file-bundle is a Symfony bundle with the tools our applications use to work with files. It converts data URIs and other data into temporary files, reads EXIF data from images, reads and converts PDF files, uploads and downloads files with remote storage services, and formats filesizes in Twig templates.

This is a library used by other applications. Changes to the configuration options, command names, service IDs and tags, interfaces, public methods, enum cases, and exceptions can break them.

## Commands

Use the commands below to analyze the codebase before and after making changes to it.

| Task                         | Command         |
| ---------------------------- | --------------- |
| Fix, lint, analyze, and test | `composer flat` |
| Fix code styles              | `composer fix`  |
| Run static analysis          | `composer stan` |
| Run automated tests          | `composer test` |

## Structure

| Path                 | Purpose                                                                  |
| -------------------- | ------------------------------------------------------------------------ |
| `src/FileBundle.php` | Configuration options and service definitions                            |
| `src/Contract`       | Interface implemented by the exceptions                                  |
| `src/DataUri`        | Decodes data into temporary files, with a console command and normalizer |
| `src/Exception`      | Exceptions thrown by the bundle                                          |
| `src/Exif`           | Reads EXIF tags, timestamps, and GPS coordinates from images             |
| `src/Pdf`            | Reads, rasterizes, and extracts text from PDF files                      |
| `src/Storage`        | Uploads, downloads, deletes, and signs the URLs of remote files          |
| `src/Twig`           | Twig extensions                                                          |
| `translations`       | Messages generated from the `FileType` names                             |
| `data/files`         | Sample files used by the tests and examples                              |
| `examples`           | Runnable examples                                                        |

### Architecture

- `src/DataUri`, `src/Exif`, `src/Pdf`, `src/Storage`, and `src/Twig` are modules with their own contracts and value objects.
- Every exception thrown by the bundle must implement `OneToMany\FileBundle\Contract\Exception\ExceptionInterface`. Use the classes in `src/Exception`, and only add an exception to a module when it needs its own methods, like `src/Pdf/Exception/RuntimeException.php`. Do not add an exception interface to a module.
- Catch exceptions from Symfony components and rethrow them as an exception that implements `ExceptionInterface`, with the original exception as the previous one.
- Services are not autowired or autoconfigured. Define them, their arguments, and their tags in `FileBundle::loadExtension()`. Add an alias from the interface to the service so applications can autowire it.
- The options for a module go under its own key in the `onetomany_file` configuration, like `pdf_client`.

### `DataUri`

Every method in `DataDecoder` ends in `decode()`, which writes the data to a temporary file and returns a `TemporaryFile`. The file is deleted when that object is destructed unless `detach()` is called.

- Add `#[\NoDiscard]` to any method in `DataDecoder` that returns a temporary file because the file is deleted if the object is not used.
- `decode()` ignores the MIME type declared in a data URI. The type is detected from the file when `$type` is `null`, but an empty string resolves to `FileType::Other`.
- Every file is written to its own randomly named directory, called the base, to avoid collisions.
- Never use the original name in the path because it can be too long or contain characters the filesystem or `ctype_print()` rejects. The file is named with a UUID and the type's extension, and the original name is only available from `$name` and `getName()`.
- Only add the type's extension to generated names. Any other name is kept as it is, even if it doesn't have an extension.
- `TemporaryFile` must only delete the base when `$ownsBase` is `true`. Otherwise, the base can be a directory it didn't create, like the system's temporary directory.
- Throw an `InvalidArgumentException` when an argument is invalid and a `RuntimeException` when an operation fails.

To add a file type:

1. Add the case to `FileType`. The name and extension are derived from it.
2. Add its MIME types to `fromMimeType()` and `getMimeType()`. If `mime_content_type()` can't detect the type, like SQL files, add its extension to `fromPath()`.
3. Add it to the `isAudio()`, `isBinary()`, `isDocument()`, `isImage()`, and `isText()` methods that apply, and to their `@phpstan-assert-if-true` annotations.
4. Add an `is<Type>()` method.
5. Add it to the data providers in `FileTypeTest` and write a test for the `is<Type>()` method.

### `Pdf`

`PdfClient` has a property for each type of resource, and `$files` is currently the only one. When it's created, it asks the `Registry` for the client that belongs to the vendor in the `onetomany_file.pdf_client.vendor` option. The `use()` method overwrites the vendor and its clients. The `Registry` uses a service locator, so only the clients for the vendors that are used are created.

- Vendor specific code belongs in `src/Pdf/Bridge/<Vendor>` and must not be exposed by the interfaces in `src/Pdf/Contract`.
- Every client must validate the path, pages, and resolution with the methods in `AbstractFileClient` so that all vendors behave the same.
- `convert()` must validate the arguments when it is called, and return a generator that converts each page only when it is requested, because the pages are stored in memory. A method that uses `yield` does not run until it is iterated, so generate the pages in a separate method.
- Attributes like `#[AutoconfigureTag]` have no effect on the interfaces in this bundle because Symfony only reads them from classes loaded by the application. Use `registerForAutoconfiguration()` in `FileBundle::build()` instead.

To add a vendor:

1. Create `src/Pdf/Bridge/<Vendor>/FileClient.php` and extend `AbstractFileClient`.
2. Register it in `FileBundle::loadExtension()` with the `onetomany.file.pdf_file_client` tag and a lowercase `vendor` attribute.
3. Add a `<vendor>_client` section to `pdf_client` in `FileBundle::configure()` if it has options.
4. Update `README.md`.

### `Storage`

`StorageClient` has a property for each type of resource, and `$files` is currently the only one. It uses a `Registry` and vendors like `PdfClient` does, but the vendor can't be changed at runtime.

- The services are only registered when `onetomany_file.storage_client` is enabled, which happens when any of its options are configured. The `vendor` option is required so that an application can't use the mock client by accident.
- Vendor specific code, including types from vendor SDKs, belongs in `src/Storage/Bridge/<Vendor>` and must not be exposed by the interfaces in `src/Storage/Contract`.
- The `upload()`, `download()`, `delete()`, and `signUrl()` methods in `AbstractFileClient` validate the file, remote key, and lifetime, resolve the MIME type, and create the temporary files and responses so that all vendors behave the same. They are final, and call the abstract `doUpload()`, `doDownload()`, `doDelete()`, and `doSignUrl()` methods that each client implements.
- `doUpload()` returns the URL of the storage service. Do not apply the custom URL in a client.
- `download()` returns a `TemporaryFile`, so it needs the `#[\NoDiscard]` attribute.
- `download()` writes files to the same directory as `DataDecoder`, each in its own base, unless a local directory is provided. It creates the file with the permissions `0600` before calling `doDownload()` because the file can be private, and deletes it if the download fails.
- The Amazon client uses `S3Client` to send requests and `SignatureV4` to sign them instead of the AWS SDK. The URLs it generates must match the ones generated by the AWS SDK.

To add a vendor:

1. Create `src/Storage/Bridge/<Vendor>/FileClient.php` and extend `AbstractFileClient`.
2. Register it in `FileBundle::loadExtension()` with the `onetomany.file.storage_file_client` tag and a lowercase `vendor` attribute. If it depends on an optional package, only register it when the vendor is selected or is an environment variable.
3. Add a `<vendor>_client` section to `storage_client` in `FileBundle::configure()`.
4. Add any SDK it needs to `require-dev` and `suggest` in `composer.json`, not `require`.
5. Update `README.md`.

## Code

- Write a comment only for what the code can't say, such as a reason, a reference to a spec or a non-obvious constraint. Don't narrate the code. Docblock comments for static analysis or serialization are fine, however.
- Place each parameter on its own line, with a trailing comma, when a named method in a class has two or more of them. Keep the signatures of interface and abstract methods on a single line.
- Order the members of classes and interfaces by constants, properties, and then methods.
- Fix a bug by writing a test that reproduces it first.
- Keep the diff to what the task needs: no unrelated renames, reformatting or refactoring.
- Update `README.md` when the public API changes.

## Static analysis

We use PHPStan as our static analysis tool and aim for 100% compliance on the `max` setting.

## Automated tests

We use PHPUnit for our automated testing. We never aim for 100% test coverage, however, having unit tests for easily testable components is nice.

Tests mirror the structure of `src`. Each test class has two groups: `UnitTests`, followed by the name of the module being tested, like `PdfTests`. Tests must never make a network request. Use the `MockHttpClient` class from Symfony to test the Amazon client. Cast calls to `DataDecoder` methods to `(void)` when the returned object is not used, such as when expecting an exception.

The tests in `tests/Pdf/Bridge/Poppler/FileClientTest.php` require the Poppler command line tools. Compare the format and dimensions of the converted images instead of their hashes, because the hashes change with the version of Poppler.

## Changelog

Add any change that affects applications using this bundle to `CHANGELOG.md` under the version it will be released in.

## Commits

Do not commit any change to Git, that will be handled by the developer.
