# Changelog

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
