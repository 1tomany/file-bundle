<?php

namespace OneToMany\FileBundle\Storage\Bridge\Amazon;

use OneToMany\FileBundle\DataUri\Contract\Enum\FileType;
use OneToMany\FileBundle\DataUri\Contract\Record\TemporaryFileInterface;
use OneToMany\FileBundle\DataUri\Record\TemporaryFile;
use OneToMany\FileBundle\Exception\RuntimeException;
use OneToMany\FileBundle\Storage\Bridge\AbstractFileClient;
use Symfony\Component\Filesystem\Exception\ExceptionInterface as FilesystemExceptionInterface;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Filesystem\Path;

use function basename;
use function filesize;
use function sprintf;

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
     * @see OneToMany\FileBundle\Storage\Bridge\AbstractFileClient
     */
    #[\Override]
    protected function doUpload(
        string $path,
        string $key,
        string $mimeType,
        bool $isPublic,
    ): string {
        try {
            $this->s3Client->putObject($this->bucket, $key, $path, $mimeType, $isPublic ? 'public-read' : 'private');
        } catch (\Exception $e) {
            throw new RuntimeException(sprintf('Uploading the file "%s" to "%s" failed.', $path, $key), previous: $e);
        }

        return $this->s3Client->getObjectUrl($this->bucket, $key);
    }

    /**
     * @see OneToMany\FileBundle\Storage\Bridge\AbstractFileClient
     */
    #[\Override]
    protected function doDownload(
        string $key,
        string $directory,
    ): TemporaryFileInterface {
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
     * @see OneToMany\FileBundle\Storage\Bridge\AbstractFileClient
     */
    #[\Override]
    protected function doDelete(string $key): void
    {
        try {
            $this->s3Client->deleteObject($this->bucket, $key);
        } catch (\Exception $e) {
            throw new RuntimeException(sprintf('Deleting the file "%s" failed.', $key), previous: $e);
        }
    }

    /**
     * @see OneToMany\FileBundle\Storage\Bridge\AbstractFileClient
     */
    #[\Override]
    protected function doSignUrl(
        string $key,
        int $lifetime,
    ): string {
        return $this->s3Client->getSignedObjectUrl($this->bucket, $key, $lifetime);
    }
}
