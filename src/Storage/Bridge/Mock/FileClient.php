<?php

namespace OneToMany\FileBundle\Storage\Bridge\Mock;

use OneToMany\FileBundle\DataUri\Contract\Record\TemporaryFileInterface;
use OneToMany\FileBundle\Exception\RuntimeException;
use OneToMany\FileBundle\Storage\Bridge\AbstractFileClient;

use function sprintf;

final readonly class FileClient extends AbstractFileClient
{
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
        return $this->getObjectUrl($key);
    }

    /**
     * @see OneToMany\FileBundle\Storage\Bridge\AbstractFileClient
     */
    #[\Override]
    protected function doDownload(
        string $key,
        string $directory,
    ): TemporaryFileInterface {
        throw new RuntimeException('Not implemented!');
    }

    /**
     * @see OneToMany\FileBundle\Storage\Bridge\AbstractFileClient
     */
    #[\Override]
    protected function doDelete(string $key): void
    {
    }

    /**
     * @see OneToMany\FileBundle\Storage\Bridge\AbstractFileClient
     */
    #[\Override]
    protected function doSignUrl(
        string $key,
        int $lifetime,
    ): string {
        return sprintf('%s?lifetime=%d', $this->getObjectUrl($key), $lifetime);
    }

    /**
     * @param non-empty-string $key
     *
     * @return non-empty-string
     */
    private function getObjectUrl(string $key): string
    {
        return sprintf('https://mock-storage.service/%s/%s', $this->bucket, $key);
    }
}
