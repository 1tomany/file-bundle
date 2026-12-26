<?php

namespace OneToMany\FileBundle\Storage\Bridge\Mock;

use OneToMany\FileBundle\DataUri\Contract\Record\TemporaryFileInterface;
use OneToMany\FileBundle\Exception\RuntimeException;
use OneToMany\FileBundle\Storage\Bridge\AbstractFileClient;
use OneToMany\FileBundle\Storage\Resource\File\DeleteResponse;
use OneToMany\FileBundle\Storage\Resource\File\SignUrlResponse;
use OneToMany\FileBundle\Storage\Resource\File\UploadResponse;

use function sprintf;

final readonly class FileClient extends AbstractFileClient
{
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
        $this->validatePath($file);

        $key = $this->validateKey($remoteKey);

        return new UploadResponse($key, $this->generateUrl($this->getObjectUrl($key), $key));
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
        throw new RuntimeException('Not implemented!');
    }

    /**
     * @see OneToMany\FileBundle\Storage\Contract\Client\FileClientInterface
     */
    #[\Override]
    public function delete(string $remoteKey): DeleteResponse
    {
        return new DeleteResponse($this->validateKey($remoteKey));
    }

    /**
     * @see OneToMany\FileBundle\Storage\Contract\Client\FileClientInterface
     */
    #[\Override]
    public function signUrl(
        string $remoteKey,
        ?int $lifetime = null,
    ): SignUrlResponse {
        $url = $this->getObjectUrl($this->validateKey($remoteKey));

        return new SignUrlResponse(sprintf('%s?lifetime=%d', $url, $this->validateLifetime($lifetime)));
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
