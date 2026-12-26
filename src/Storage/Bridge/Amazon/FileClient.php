<?php

namespace OneToMany\FileBundle\Storage\Bridge\Amazon;

use OneToMany\FileBundle\DataUri\Contract\Enum\FileType;
use OneToMany\FileBundle\DataUri\Contract\Record\TemporaryFileInterface;
use OneToMany\FileBundle\DataUri\Record\TemporaryFile;
use OneToMany\FileBundle\Exception\RuntimeException;
use OneToMany\FileBundle\Storage\Bridge\AbstractFileClient;
use OneToMany\FileBundle\Storage\Resource\File\DeleteResponse;
use OneToMany\FileBundle\Storage\Resource\File\SignUrlResponse;
use OneToMany\FileBundle\Storage\Resource\File\UploadResponse;
use Symfony\Component\Filesystem\Exception\ExceptionInterface as FilesystemExceptionInterface;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Filesystem\Path;

use function basename;
use function filesize;
use function is_dir;
use function is_writable;
use function sprintf;
use function sys_get_temp_dir;
use function trim;

final readonly class FileClient extends AbstractFileClient
{
    private const string PREFIX = '__onetomany__storage_';

    public function __construct(
        string $bucket,
        ?string $customUrl,
        int $signedUrlLifetime,
        private S3Client $s3Client,
    ) {
        parent::__construct($bucket, $customUrl, $signedUrlLifetime);
    }

    /**
     * @see OneToMany\FileBundle\Storage\Contract\Client\FileClientInterface
     */
    #[\Override]
    public function upload(
        string|TemporaryFileInterface $file,
        string $remoteKey,
        ?string $mimeType = null,
        bool $isPublic = true,
    ): UploadResponse {
        $key = $this->validateKey($remoteKey);
        $path = $this->validatePath($file);

        try {
            $this->s3Client->putObject($this->bucket, $key, $path, $this->resolveMimeType($file, $mimeType), $isPublic ? 'public-read' : 'private');
        } catch (\Exception $e) {
            throw new RuntimeException(sprintf('Uploading the file "%s" to "%s" failed.', $path, $key), previous: $e);
        }

        return new UploadResponse($key, $this->generateUrl($this->s3Client->getObjectUrl($this->bucket, $key), $key));
    }

    /**
     * @see OneToMany\FileBundle\Storage\Contract\Client\FileClientInterface
     */
    #[\NoDiscard('the temporary file is deleted when the returned object is destructed')]
    #[\Override]
    public function download(
        string $remoteKey,
        ?string $localDirectory = null,
    ): TemporaryFileInterface {
        $key = $this->validateKey($remoteKey);

        $directory = trim((string) $localDirectory);

        if (
            !is_dir($directory)
            || !is_writable($directory)
        ) {
            $directory = sys_get_temp_dir();
        }

        $filesystem = new Filesystem();

        if ('' !== $extension = Path::getExtension($key, true)) {
            $extension = ".{$extension}";
        }

        try {
            /** @var non-empty-string $path */
            $path = $filesystem->tempnam($directory, self::PREFIX, $extension);
        } catch (FilesystemExceptionInterface $e) {
            throw new RuntimeException(sprintf('Downloading the file "%s" failed because a temporary file could not be created.', $key), previous: $e);
        }

        try {
            $this->s3Client->getObject($this->bucket, $key, $path);

            if (false === $size = @filesize($path)) {
                throw new RuntimeException(sprintf('Calculating the size of the file "%s" failed.', $path));
            }
        } catch (\Exception $e) {
            $filesystem->remove($path);

            throw new RuntimeException(sprintf('Downloading the file "%s" failed.', $key), previous: $e);
        }

        return new TemporaryFile($path, basename($key), $size, FileType::createFromPath($path));
    }

    /**
     * @see OneToMany\FileBundle\Storage\Contract\Client\FileClientInterface
     */
    #[\Override]
    public function delete(string $remoteKey): DeleteResponse
    {
        $key = $this->validateKey($remoteKey);

        try {
            $this->s3Client->deleteObject($this->bucket, $key);
        } catch (\Exception $e) {
            throw new RuntimeException(sprintf('Deleting the file "%s" failed.', $key), previous: $e);
        }

        return new DeleteResponse($key);
    }

    /**
     * @see OneToMany\FileBundle\Storage\Contract\Client\FileClientInterface
     */
    #[\Override]
    public function signUrl(
        string $remoteKey,
        ?int $lifetime = null,
    ): SignUrlResponse {
        $key = $this->validateKey($remoteKey);
        $lifetime = $this->validateLifetime($lifetime);

        return new SignUrlResponse($this->s3Client->getSignedObjectUrl($this->bucket, $key, $lifetime));
    }
}
