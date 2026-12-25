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
use Symfony\Component\Uid\Uuid;
use Uri\InvalidUriException;
use Uri\Rfc3986\Uri;

use function array_diff;
use function basename;
use function ctype_print;
use function fclose;
use function filesize;
use function filter_var;
use function fopen;
use function implode;
use function in_array;
use function is_dir;
use function is_file;
use function is_int;
use function is_readable;
use function is_resource;
use function is_string;
use function is_writable;
use function rawurldecode;
use function sprintf;
use function str_contains;
use function str_replace;
use function stream_get_contents;
use function stream_get_wrappers;
use function strlen;
use function sys_get_temp_dir;
use function trim;

use const FILTER_NULL_ON_FAILURE;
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
    private const string FILE_DIRECTORY = '1tomany-files';

    /**
     * @throws InvalidArgumentException when the root directory name is empty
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
            throw new InvalidArgumentException('The root directory name cannot be empty.');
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
            $dataIsFile = is_file($data);

            if (!$dataIsFile) {
                $dataIsUrl = null !== filter_var($data, FILTER_VALIDATE_URL, [
                    'flags' => FILTER_NULL_ON_FAILURE,
                ]);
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
        $name = trim((string) $name);

        if ('' === $name && $dataIsFile) {
            $name = basename($data);
        }

        // File name comes from the URL path
        if ('' === $name && $dataIsUrl) {
            try {
                $name = rawurldecode(new Uri($data)->getPath());
            } catch (InvalidUriException) {
            }
        }

        if ('' !== $name && str_contains($name, "\0")) {
            throw new InvalidArgumentException('The name cannot contain NULL bytes.');
        }

        // Determine the base filename to avoid malicious names
        $name = trim(basename(str_replace('\\', '/', $name)));

        // The name is not used in the path because filesystems
        // limit the length and characters a file name can have
        $fileId = Uuid::v4()->toString();

        if (in_array($name, ['', '.', '..'], true)) {
            $name = $fileId;
        }

        try {
            $tempPath = Path::join($this->rootDirectory, self::FILE_DIRECTORY, FilenameHelper::generate(8), $fileId);
        } catch (FilesystemExceptionInterface $e) {
        }

        if (isset($e) || !isset($tempPath) || '' === $tempPath) {
            throw new RuntimeException('Generating a temporary file path failed.', previous: $e ?? null);
        }

        $baseDirectory = Path::getDirectory($tempPath);

        if ($dataIsFile || $dataIsUrl) {
            $this->assertStreamsAreRegistered(['http', 'https']);

            try {
                // Copy the source data to the temporary file
                $this->filesystem->copy($data, $tempPath, true);
            } catch (FilesystemExceptionInterface $e) {
                $this->rollback($baseDirectory);

                throw new RuntimeException(sprintf('Copying the %s "%s" to "%s" failed.', $dataIsUrl ? 'URL' : 'file', $data, $tempPath), previous: $e);
            }
        } else {
            $this->assertStreamsAreRegistered(['data', 'file']);

            // Read, decode, and stream the data
            if (false === $stream = @fopen($data, 'rb')) {
                throw new RuntimeException('Opening a stream to decode the data failed.');
            }

            try {
                // Attempt to read the contents of the stream into memory
                if (false === $contents = stream_get_contents($stream)) {
                    throw new RuntimeException('Reading the contents of the stream failed.');
                }

                // Write the stream contents to the temporary file
                $this->filesystem->dumpFile($tempPath, $contents);
            } catch (FilesystemExceptionInterface $e) {
                $this->rollback($baseDirectory);

                throw new RuntimeException(sprintf('Writing the contents of the stream to the file "%s" failed.', $tempPath), previous: $e);
            } finally {
                if (is_resource($stream)) {
                    @fclose($stream);
                }
            }
        }

        $type = null !== $type ?
            FileType::createFromType($type) :
            FileType::createFromPath($tempPath, $name);

        if (null !== $extension = $type->getExtension()) {
            if ($fileId === $name) {
                $name = "{$fileId}.{$extension}";
            }

            $path = Path::changeExtension($tempPath, $extension);

            try {
                $this->filesystem->rename($tempPath, $path, true);
            } catch (FilesystemExceptionInterface $e) {
                $this->rollback($baseDirectory);

                throw new RuntimeException(sprintf('Changing the extension of the file "%s" to "%s" failed.', $name, $extension), previous: $e);
            }
        }

        $path = isset($path) ? $path : $tempPath;

        try {
            // Attempt to calculate the size of the file
            if (false === $size = @filesize($path)) {
                throw new RuntimeException(sprintf('Calculating the size of the file "%s" failed.', $path));
            }
        } finally {
            if (!isset($size) || !is_int($size)) {
                $this->rollback($baseDirectory);
            }
        }

        return new TemporaryFile($path, $name, $size, $type, ownsBase: true);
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

    private function rollback(string ...$paths): void
    {
        try {
            $this->filesystem->remove($paths);
        } catch (FilesystemExceptionInterface) {
        }
    }
}
