<?php

namespace OneToMany\FileBundle\DataUri;

use OneToMany\FileBundle\DataUri\Contract\Enum\FileType;
use OneToMany\FileBundle\DataUri\Contract\Record\TemporaryFileInterface;
use OneToMany\FileBundle\DataUri\Helper\FilenameHelper;
use OneToMany\FileBundle\DataUri\Record\TemporaryFile;
use OneToMany\FileBundle\Exception\InvalidArgumentException;
use OneToMany\FileBundle\Exception\RuntimeException;
use Symfony\Component\Filesystem\Exception\ExceptionInterface as FilesystemExceptionInterface;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Filesystem\Path;

use function array_diff;
use function assert;
use function ctype_print;
use function dirname;
use function fclose;
use function filesize;
use function filter_var;
use function fopen;
use function implode;
use function is_dir;
use function is_file;
use function is_int;
use function is_readable;
use function is_string;
use function is_writable;
use function parse_url;
use function sprintf;
use function stream_get_contents;
use function stream_get_wrappers;
use function strlen;
use function sys_get_temp_dir;
use function trim;

use const FILTER_VALIDATE_URL;
use const PHP_MAXPATHLEN;

final class DataDecoder
{
    /**
     * Directory where all temporary files are stored.
     *
     * @var non-empty-string
     */
    private readonly string $rootDirectory;

    /**
     * Sub-directory within the root directory where
     * all temporary files and directories are found.
     *
     * @var non-empty-string
     */
    private const string FILE_DIRECTORY = '1tomany-data-uri';

    /**
     * @throws InvalidArgumentException when the root directory is an empty string
     * @throws InvalidArgumentException when the root directory is not writable
     * @throws InvalidArgumentException when the root directory is not an absolute path
     */
    public function __construct(
        private readonly Filesystem $filesystem = new Filesystem(),
        ?string $rootDirectory = null,
    ) {
        if (null === $rootDirectory) {
            $rootDirectory = sys_get_temp_dir();
        }

        if ('' === $rootDirectory = trim($rootDirectory)) {
            throw new InvalidArgumentException('The root directory cannot be empty.');
        }

        if (!is_writable($rootDirectory)) {
            throw new InvalidArgumentException(sprintf('The root directory "%s" is not writable.', $rootDirectory));
        }

        if (!Path::isAbsolute($rootDirectory)) {
            throw new InvalidArgumentException(sprintf('The root directory "%s" is not an absolute path.', $rootDirectory));
        }

        $this->rootDirectory = $rootDirectory;
    }

    #[\NoDiscard('the temporary file is deleted when the returned object is destructed')]
    public function decode(
        mixed $data,
        string|FileType|null $type = null,
        ?string $name = null,
    ): TemporaryFileInterface {
        if (!is_string($data) && !$data instanceof \Stringable) {
            throw new InvalidArgumentException('The data must be a non-NULL string or implement the "\Stringable" interface.');
        }

        if ('' === $data = trim($data)) {
            throw new InvalidArgumentException('The data cannot be empty.');
        }

        $dataIsUrl = $dataIsFile = false;

        if (strlen($data) <= PHP_MAXPATHLEN) {
            if (is_file($data)) {
                $dataIsFile = true;
            } else {
                $dataIsUrl = false !== filter_var($data, FILTER_VALIDATE_URL);
            }
        }

        if (!$dataIsFile && is_dir($data)) {
            throw new InvalidArgumentException('The data cannot be a directory.');
        }

        if (!ctype_print($data)) {
            throw new InvalidArgumentException('The data cannot contain non-printable, control, or NULL-terminated characters.');
        }

        if ($dataIsFile && !is_readable($data)) {
            throw new InvalidArgumentException(sprintf('The file "%s" is not readable.', $data));
        }

        // Determine the file name
        $fileName = trim((string) $name);

        // Use the path to generate the file name
        if ('' === $fileName && $dataIsFile) {
            $fileName = basename(path: $data);
        }

        // Use the basename of the path from
        // the URL to generate the file name
        if ('' === $fileName && $dataIsUrl) {
            $urlBits = parse_url(url: $data);

            if (true === isset($urlBits['path'])) {
                $fileName = basename($urlBits['path']);
            }
        }

        $fileName = FilenameHelper::normalize(...[
            'filename' => trim($fileName),
        ]);

        // Generate a base directory if a name was found to avoid collisions
        $fileBase = null !== $fileName ? FilenameHelper::generate(8) : null;

        // Generate a file name if one was not found
        $fileName ??= FilenameHelper::generate(12);

        try {
            $tempPath = Path::join($this->rootDirectory, self::FILE_DIRECTORY, (string) $fileBase, $fileName);
        } catch (FilesystemExceptionInterface $e) {
            throw new RuntimeException('Generating the file path failed.', previous: $e);
        }

        assert('' !== $tempPath, 'An empty file path was generated.');

        // Generate the base directory
        if (true === isset($fileBase)) {
            $fileBase = dirname($tempPath);
        }

        if ($dataIsFile || $dataIsUrl) {
            $this->assertStreamsAreRegistered(['http', 'https']);

            try {
                // Copy the source data to the temporary path
                $this->filesystem->copy($data, $tempPath, true);
            } catch (FilesystemExceptionInterface $e) {
                throw new RuntimeException(sprintf('Copying the %s "%s" to "%s" failed.', $dataIsUrl ? 'URL' : 'file', $data, $tempPath), previous: $e);
            }
        } else {
            $this->assertStreamsAreRegistered(['data', 'file']);

            // Read, decode, and stream the data
            if (!$stream = @fopen($data, 'rb')) {
                throw new RuntimeException('Opening a stream to decode the data failed.');
            }

            try {
                // Attempt to read the contents of the stream into memory
                if (false === $contents = stream_get_contents($stream)) {
                    throw new RuntimeException('Reading the contents of the stream failed.');
                }

                // Write the contents of the stream to a temporary file
                $this->filesystem->dumpFile($tempPath, $contents);
            } catch (FilesystemExceptionInterface $e) {
                $this->rollback($tempPath, $fileBase);

                throw new RuntimeException(sprintf('Writing the contents of the stream to the file "%s" failed.', $tempPath), previous: $e);
            } finally {
                @fclose($stream);
            }
        }

        $fileType = null !== $type ?
            FileType::createFromType($type) :
            FileType::createFromPath($tempPath);

        if (null !== $extension = $fileType->getExtension()) {
            if (!Path::hasExtension($tempPath, $extension, true)) {
                $filePath = sprintf('%s.%s', $tempPath, $extension);

                try {
                    $this->filesystem->rename($tempPath, $filePath, true);
                } catch (FilesystemExceptionInterface $e) {
                    $this->rollback($tempPath, $fileBase);

                    throw new RuntimeException(sprintf('Changing the extension of the file "%s" to "%s" failed.', $fileName, $extension), previous: $e);
                }
            }
        }

        if (!isset($filePath)) {
            $filePath = $tempPath;
        }

        try {
            // Attempt to calculate the filesize of the file
            if (false === $fileSize = @filesize($filePath)) {
                throw new RuntimeException(sprintf('Reading the size of the file "%s" failed.', $filePath));
            }
        } finally {
            if (!isset($fileSize) || !is_int($fileSize)) {
                $this->rollback($filePath, $fileBase);
            }
        }

        return new TemporaryFile($filePath, $fileBase, basename($filePath), $fileSize, $fileType);
    }

    #[\NoDiscard('the temporary file is deleted when the returned object is destructed')]
    public function decodeBase64(
        ?string $data,
        string|FileType $type,
        ?string $name = null,
    ): TemporaryFileInterface {
        $type = FileType::createFromType($type);

        return $this->decode(sprintf('data:%s;base64,%s', $type->getFormat(), (string) $data), $type, $name);
    }

    #[\NoDiscard('the temporary file is deleted when the returned object is destructed')]
    public function decodeText(
        ?string $text,
        string|FileType $type = FileType::Txt,
        ?string $name = null,
    ): TemporaryFileInterface {
        if (!$type instanceof FileType) {
            $type = FileType::createFromType($type);
        }

        if (!$type->isText()) {
            throw new InvalidArgumentException(sprintf('The type "%s" is not text.', $type->getName()));
        }

        return $this->decodeBase64(base64_encode((string) $text), $type, $name);
    }

    #[\NoDiscard('the temporary file is deleted when the returned object is destructed')]
    public function fromMarkdown(
        ?string $markdown,
        ?string $name = null,
    ): TemporaryFileInterface {
        return $this->decodeText(trim((string) $markdown), FileType::Markdown, $name);
    }

    /**
     * @param non-empty-list<non-empty-lowercase-string> $streams
     *
     * @throws RuntimeException when one or more streams are not registered
     */
    private function assertStreamsAreRegistered(array $streams): void
    {
        if ([] !== $missingStreams = array_diff($streams, stream_get_wrappers())) {
            throw new RuntimeException(sprintf('The following streams are not registered in this environment: "%s".', implode('", "', $missingStreams)));
        }
    }

    private function rollback(?string ...$paths): void
    {
        foreach ($paths as $path) {
            if (null === $path) {
                continue;
            }

            try {
                $path = Path::canonicalize($path);

                if ($this->filesystem->exists($path)) {
                    $this->filesystem->remove($path);
                }
            } catch (FilesystemExceptionInterface) {
            }
        }
    }
}
