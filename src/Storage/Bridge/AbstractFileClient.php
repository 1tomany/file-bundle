<?php

namespace OneToMany\FileBundle\Storage\Bridge;

use OneToMany\FileBundle\DataUri\Contract\Enum\FileType;
use OneToMany\FileBundle\DataUri\Contract\Record\TemporaryFileInterface;
use OneToMany\FileBundle\DataUri\DataDecoder;
use OneToMany\FileBundle\DataUri\Helper\FilenameHelper;
use OneToMany\FileBundle\DataUri\Record\TemporaryFile;
use OneToMany\FileBundle\Exception\InvalidArgumentException;
use OneToMany\FileBundle\Exception\RuntimeException;
use OneToMany\FileBundle\Storage\Contract\Client\FileClientInterface;
use OneToMany\FileBundle\Storage\Resource\File\DeleteResponse;
use OneToMany\FileBundle\Storage\Resource\File\SignUrlResponse;
use OneToMany\FileBundle\Storage\Resource\File\UploadResponse;
use Symfony\Component\Filesystem\Exception\ExceptionInterface as FilesystemExceptionInterface;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Filesystem\Path;
use Symfony\Component\Uid\Uuid;

use function array_map;
use function basename;
use function explode;
use function filesize;
use function implode;
use function is_dir;
use function is_file;
use function is_readable;
use function is_writable;
use function ltrim;
use function mime_content_type;
use function rawurlencode;
use function realpath;
use function rtrim;
use function sprintf;
use function strtolower;
use function sys_get_temp_dir;
use function trim;

abstract readonly class AbstractFileClient implements FileClientInterface
{
    protected const int MAX_LIFETIME = 604800;

    public function __construct(
        protected string $bucket,
        protected ?string $customUrl,
        protected int $signedUrlLifetime,
    ) {
    }

    /**
     * @see OneToMany\FileBundle\Storage\Contract\Client\FileClientInterface
     */
    #[\Override]
    final public function upload(
        string|TemporaryFileInterface $file,
        string $remoteKey,
        ?string $mimeType = null,
        bool $isPublic = true,
    ): UploadResponse {
        $key = $this->validateKey($remoteKey);

        $url = $this->doUpload($this->validatePath($file), $key, $this->resolveMimeType($file, $mimeType), $isPublic);

        return new UploadResponse($key, $this->generateUrl($url, $key));
    }

    /**
     * @see OneToMany\FileBundle\Storage\Contract\Client\FileClientInterface
     */
    #[\Override]
    public function uploadPublic(
        string|TemporaryFileInterface $file,
        string $remoteKey,
        ?string $mimeType = null,
    ): UploadResponse {
        return $this->upload($file, $remoteKey, $mimeType, true);
    }

    /**
     * @see OneToMany\FileBundle\Storage\Contract\Client\FileClientInterface
     */
    #[\Override]
    public function uploadPrivate(
        string|TemporaryFileInterface $file,
        string $remoteKey,
        ?string $mimeType = null,
    ): UploadResponse {
        return $this->upload($file, $remoteKey, $mimeType, false);
    }

    /**
     * @see OneToMany\FileBundle\Storage\Contract\Client\FileClientInterface
     */
    #[\NoDiscard('the temporary file is deleted when the returned object is destructed')]
    #[\Override]
    final public function download(
        string $remoteKey,
        ?string $localDirectory = null,
    ): TemporaryFileInterface {
        $key = $this->validateKey($remoteKey);

        $directory = trim((string) $localDirectory);

        if (true === $ownsBase = (!is_dir($directory) || !is_writable($directory))) {
            $directory = Path::join(sys_get_temp_dir(), DataDecoder::FILE_DIRECTORY, FilenameHelper::generate(8));
        } elseif (Path::isRelative($directory)) {
            $directory = realpath($directory) ?: $directory;
        }

        /** @var non-empty-string $path */
        $path = Path::join($directory, Uuid::v4());

        if ('' !== $extension = Path::getExtension($key, true)) {
            $path = implode('.', [$path, $extension]);
        }

        $filesystem = new Filesystem();

        try {
            $filesystem->mkdir($directory);
            $filesystem->touch($path);
            $filesystem->chmod($path, 0600); // Private files must not be readable by other users
        } catch (FilesystemExceptionInterface $e) {
            $this->rollback($ownsBase ? $directory : $path);

            throw new RuntimeException(sprintf('Downloading the file "%s" failed because a temporary file could not be created.', $key), previous: $e);
        }

        try {
            $this->doDownload($key, $path);

            if (false === $size = @filesize($path)) {
                throw new RuntimeException(sprintf('Calculating the size of the file "%s" failed.', $path));
            }

            return new TemporaryFile($path, basename($key), $size, FileType::createFromPath($path), ownsBase: $ownsBase);
        } catch (\Throwable $e) {
            $this->rollback($ownsBase ? $directory : $path);

            throw $e;
        }
    }

    /**
     * @see OneToMany\FileBundle\Storage\Contract\Client\FileClientInterface
     */
    #[\Override]
    final public function delete(string $remoteKey): DeleteResponse
    {
        $key = $this->validateKey($remoteKey);

        $this->doDelete($key);

        return new DeleteResponse($key);
    }

    /**
     * @see OneToMany\FileBundle\Storage\Contract\Client\FileClientInterface
     */
    #[\Override]
    final public function signUrl(
        string $remoteKey,
        ?int $lifetime = null,
    ): SignUrlResponse {
        return new SignUrlResponse($this->doSignUrl($this->validateKey($remoteKey), $this->validateLifetime($lifetime)));
    }

    /**
     * @param non-empty-string $path
     * @param non-empty-string $key
     * @param non-empty-lowercase-string $mimeType
     *
     * @return non-empty-string the URL of the storage service, not the custom URL
     *
     * @throws RuntimeException when uploading the file fails
     */
    abstract protected function doUpload(string $path, string $key, string $mimeType, bool $isPublic): string;

    /**
     * @param non-empty-string $key
     * @param non-empty-string $path the path of an empty file to write the contents to
     *
     * @throws RuntimeException when downloading the file fails
     */
    abstract protected function doDownload(string $key, string $path): void;

    /**
     * @param non-empty-string $key
     *
     * @throws RuntimeException when deleting the file fails
     */
    abstract protected function doDelete(string $key): void;

    /**
     * @param non-empty-string $key
     * @param int<1, self::MAX_LIFETIME> $lifetime
     *
     * @return non-empty-string
     */
    abstract protected function doSignUrl(string $key, int $lifetime): string;

    /**
     * @return non-empty-string
     *
     * @throws InvalidArgumentException when the path is empty
     * @throws InvalidArgumentException when the path is not a readable file
     */
    protected function validatePath(string|TemporaryFileInterface $file): string
    {
        if ('' === $path = trim((string) $file)) {
            throw new InvalidArgumentException('The path cannot be empty.');
        }

        if (!is_file($path) || !is_readable($path)) {
            throw new InvalidArgumentException(sprintf('The file "%s" is not readable.', $path));
        }

        return $path;
    }

    /**
     * @return non-empty-string
     *
     * @throws InvalidArgumentException when the key is empty
     */
    protected function validateKey(string $key): string
    {
        if ('' === $key = ltrim(trim($key), '/')) {
            throw new InvalidArgumentException('The key cannot be empty.');
        }

        return $key;
    }

    /**
     * @return non-empty-lowercase-string
     */
    protected function resolveMimeType(
        string|TemporaryFileInterface $file,
        ?string $mimeType,
    ): string {
        if ('' !== $mimeType = trim((string) $mimeType)) {
            return strtolower($mimeType);
        }

        if ($file instanceof TemporaryFileInterface) {
            if (!$file->getType()->isOther()) {
                return $file->getFormat();
            }
        }

        $file = $this->validatePath($file);

        if (!$mimeType = @mime_content_type($file)) {
            $mimeType = 'application/octet-stream';
        }

        return strtolower($mimeType);
    }

    /**
     * @return int<1, self::MAX_LIFETIME>
     *
     * @throws InvalidArgumentException when the lifetime is less than one second or greater than seven days
     */
    protected function validateLifetime(?int $lifetime): int
    {
        $lifetime ??= $this->signedUrlLifetime;

        if ($lifetime < 1 || $lifetime > self::MAX_LIFETIME) {
            throw new InvalidArgumentException(sprintf('The lifetime must be between 1 and %d seconds, %d provided.', self::MAX_LIFETIME, $lifetime));
        }

        return $lifetime;
    }

    /**
     * @param non-empty-string $url
     * @param non-empty-string $key
     *
     * @return non-empty-string
     */
    protected function generateUrl(
        string $url,
        string $key,
    ): string {
        $customUrl = rtrim(trim((string) $this->customUrl), '/');

        if ('' === $customUrl) {
            return $url;
        }

        return sprintf('%s/%s', $customUrl, implode('/', array_map(rawurlencode(...), explode('/', $key))));
    }

    private function rollback(string $path): void
    {
        try {
            new Filesystem()->remove($path);
        } catch (FilesystemExceptionInterface) {
        }
    }
}
