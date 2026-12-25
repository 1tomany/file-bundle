<?php

namespace OneToMany\FileBundle\Storage\Bridge;

use OneToMany\FileBundle\DataUri\Contract\Record\TemporaryFileInterface;
use OneToMany\FileBundle\Exception\InvalidArgumentException;
use OneToMany\FileBundle\Storage\Contract\Client\FileClientInterface;
use OneToMany\FileBundle\Storage\Resource\File\UploadResponse;

use function array_map;
use function explode;
use function implode;
use function is_file;
use function is_readable;
use function ltrim;
use function mime_content_type;
use function rawurlencode;
use function rtrim;
use function sprintf;
use function strtolower;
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
        if ('' !== $mimeType = strtolower(trim((string) $mimeType))) {
            return $mimeType;
        }

        if ($file instanceof TemporaryFileInterface && !$file->getType()->isOther()) {
            return $file->getFormat();
        }

        return strtolower(@mime_content_type($this->validatePath($file)) ?: 'application/octet-stream');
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
}
