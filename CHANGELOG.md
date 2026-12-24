# Changelog

## 0.0.1

This is the first release. It requires PHP 8.5 and Symfony 8.2.

It merges the following packages into a single bundle. Each one has its own namespace, and everything below that namespace has the same structure as before:

| Package                 | Old namespace         | New namespace                  |
| ----------------------- | --------------------- | ------------------------------ |
| `1tomany/data-uri`      | `OneToMany\DataUri`   | `OneToMany\FileBundle\DataUri` |
| `1tomany/exif-tools`    | `OneToMany\ExifTools` | `OneToMany\FileBundle\Exif`    |
| `1tomany/pdf-pack`      | `OneToMany\PdfPack`   | `OneToMany\FileBundle\Pdf`     |
| `1tomany/twig-filesize` | `OneToMany\Twig`      | `OneToMany\FileBundle\Twig`    |

To migrate an application from these packages:

- Remove the old packages with Composer and require `1tomany/file-bundle`
- Replace the old namespaces in your application with the new ones
- Replace `OneToMany\DataUri\DataUriBundle` and `OneToMany\PdfPack\PdfPackBundle` with `OneToMany\FileBundle\FileBundle` in `config/bundles.php`
- Move the `onetomany_pdfpack` options in `config/packages/onetomany_pdfpack.yaml` to `onetomany_file.pdf_client` in `config/packages/onetomany_file.yaml`:

    ```yaml
    onetomany_file:
        pdf_client:
            provider: 'poppler'

            poppler_provider:
                pdfinfo_binary: 'pdfinfo'
                pdftoppm_binary: 'pdftoppm'
                pdftotext_binary: 'pdftotext'
    ```

- Remove the `OneToMany\Twig\FilesizeExtension` service definition. The bundle registers the extension.
- Remove any service definitions for the EXIF classes. `OneToMany\FileBundle\Exif\Contract\Reader\ExifTagReaderInterface` can now be autowired.
- Rename the `onetomany.pdfpack.provider` tag to `onetomany.file.pdf_provider` if you tag a PDF provider yourself

It also fixes `ExifValue::toFloat()` returning `null` instead of `0.0` for the string `0`.
