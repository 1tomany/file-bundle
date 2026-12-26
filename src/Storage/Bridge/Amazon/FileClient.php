<?php

namespace OneToMany\FileBundle\Storage\Bridge\Amazon;

use OneToMany\FileBundle\Exception\RuntimeException;
use OneToMany\FileBundle\Storage\Bridge\AbstractFileClient;

use function sprintf;

final readonly class FileClient extends AbstractFileClient
{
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
        string $path,
    ): void {
        try {
            $this->s3Client->getObject($this->bucket, $key, $path);
        } catch (\Exception $e) {
            throw new RuntimeException(sprintf('Downloading the file "%s" failed.', $key), previous: $e);
        }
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
