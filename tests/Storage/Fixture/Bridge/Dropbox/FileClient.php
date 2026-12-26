<?php

namespace OneToMany\FileBundle\Tests\Storage\Fixture\Bridge\Dropbox;

use OneToMany\FileBundle\DataUri\Contract\Record\TemporaryFileInterface;
use OneToMany\FileBundle\Storage\Bridge\AbstractFileClient;
use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;

#[AsTaggedItem('dropbox')]
final readonly class FileClient extends AbstractFileClient
{
    #[\Override]
    protected function doUpload(
        string $path,
        string $key,
        string $mimeType,
        bool $isPublic,
    ): string {
        throw new \LogicException('Not implemented!');
    }

    #[\Override]
    protected function doDownload(
        string $key,
        string $directory,
    ): TemporaryFileInterface {
        throw new \LogicException('Not implemented!');
    }

    #[\Override]
    protected function doDelete(string $key): void
    {
        throw new \LogicException('Not implemented!');
    }

    #[\Override]
    protected function doSignUrl(
        string $key,
        int $lifetime,
    ): string {
        throw new \LogicException('Not implemented!');
    }
}
