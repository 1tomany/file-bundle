<?php

namespace OneToMany\FileBundle\Tests\Storage\Fixture\Bridge\Dropbox;

use OneToMany\FileBundle\DataUri\Contract\Record\TemporaryFileInterface;
use OneToMany\FileBundle\Storage\Bridge\AbstractFileClient;
use OneToMany\FileBundle\Storage\Resource\File\DeleteResponse;
use OneToMany\FileBundle\Storage\Resource\File\SignUrlResponse;
use OneToMany\FileBundle\Storage\Resource\File\UploadResponse;
use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;

#[AsTaggedItem('dropbox')]
final readonly class FileClient extends AbstractFileClient
{
    #[\Override]
    public function upload(
        string|TemporaryFileInterface $file,
        string $remoteKey,
        ?string $mimeType = null,
        bool $isPublic = true,
    ): UploadResponse {
        throw new \LogicException('Not implemented!');
    }

    #[\NoDiscard]
    #[\Override]
    public function download(
        string $remoteKey,
        ?string $localDirectory = null,
    ): TemporaryFileInterface {
        throw new \LogicException('Not implemented!');
    }

    #[\Override]
    public function delete(string $remoteKey): DeleteResponse
    {
        throw new \LogicException('Not implemented!');
    }

    #[\Override]
    public function signUrl(
        string $remoteKey,
        ?int $lifetime = null,
    ): SignUrlResponse {
        throw new \LogicException('Not implemented!');
    }
}
