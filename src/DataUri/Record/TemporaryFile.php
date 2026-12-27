<?php

namespace OneToMany\FileBundle\DataUri\Record;

use OneToMany\FileBundle\Contract\Exception\ExceptionInterface;
use OneToMany\FileBundle\DataUri\Contract\Enum\FileType;
use OneToMany\FileBundle\DataUri\Contract\Record\TemporaryFileInterface;
use OneToMany\FileBundle\DataUri\Helper\FilenameHelper;
use OneToMany\FileBundle\Exception\InvalidArgumentException;
use OneToMany\FileBundle\Exception\RuntimeException;
use Symfony\Component\Filesystem\Exception\ExceptionInterface as FilesystemExceptionInterface;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Filesystem\Path;
use Symfony\Component\Uid\Uuid;

use function file_exists;
use function file_get_contents;
use function hash_file;
use function implode;
use function is_dir;
use function is_link;
use function sprintf;
use function strlen;
use function substr;
use function trim;

class TemporaryFile implements \JsonSerializable, TemporaryFileInterface
{
    /**
     * @see OneToMany\FileBundle\DataUri\Contract\Record\TemporaryFileInterface
     */
    #[\Override]
    public private(set) readonly string $hash;

    /**
     * @see OneToMany\FileBundle\DataUri\Contract\Record\TemporaryFileInterface
     */
    #[\Override]
    public private(set) readonly string $path;

    /**
     * @see OneToMany\FileBundle\DataUri\Contract\Record\TemporaryFileInterface
     */
    #[\Override]
    public private(set) readonly string $base;

    /**
     * @see OneToMany\FileBundle\DataUri\Contract\Record\TemporaryFileInterface
     */
    #[\Override]
    public private(set) readonly string $name;

    /**
     * @see OneToMany\FileBundle\DataUri\Contract\Record\TemporaryFileInterface
     */
    #[\Override]
    public private(set) readonly int $size;

    /**
     * @see OneToMany\FileBundle\DataUri\Contract\Record\TemporaryFileInterface
     */
    #[\Override]
    public private(set) readonly FileType $type;

    /**
     * @see OneToMany\FileBundle\DataUri\Contract\Record\TemporaryFileInterface
     */
    #[\Override]
    public ?string $extension {
        get => $this->getExtension();
    }

    /**
     * @see OneToMany\FileBundle\DataUri\Contract\Record\TemporaryFileInterface
     */
    #[\Override]
    public string $mimeType {
        get => $this->getMimeType();
    }

    /**
     * @see OneToMany\FileBundle\DataUri\Contract\Record\TemporaryFileInterface
     */
    #[\Override]
    public private(set) readonly string $key;

    /**
     * @param bool $ownsBase if true, the base directory and everything in it is deleted with the file
     *
     * @throws InvalidArgumentException when the path is empty
     * @throws InvalidArgumentException when the path is a directory or a link
     * @throws InvalidArgumentException when the path does not include a directory
     * @throws InvalidArgumentException when the name is empty
     * @throws InvalidArgumentException when the size is negative
     * @throws RuntimeException when calculating the hash fails
     * @throws RuntimeException when the hash length is too short
     */
    public function __construct(
        string $path,
        string $name,
        int $size,
        FileType $type,
        private bool $isManaged = true,
        private readonly bool $ownsBase = false,
    ) {
        $path = Path::canonicalize($path);

        if ('' === $path = trim($path)) {
            throw new InvalidArgumentException('The path cannot be empty.');
        }

        if (is_dir($path) || is_link($path)) {
            throw new InvalidArgumentException(sprintf('The path "%s" cannot be a directory or link.', $path));
        }

        $base = Path::getDirectory($path);

        if ('' === $base = trim($base)) {
            throw new InvalidArgumentException('The base directory cannot be empty.');
        }

        if ('' === $name = trim($name)) {
            throw new InvalidArgumentException('The name cannot be empty.');
        }

        if ($size < 0) {
            throw new InvalidArgumentException('The size cannot be negative.');
        }

        // Calculate the SHA256 hash of the file
        if (false === $hash = @hash_file('sha256', $path)) {
            throw new RuntimeException(sprintf('Calculating a hash of the file "%s" failed.', $path));
        }

        if (strlen($hash) < TemporaryFileInterface::MINIMUM_HASH_LENGTH) {
            throw new RuntimeException(sprintf('The length of the hash "%s" must be %d characters or more.', $hash, TemporaryFileInterface::MINIMUM_HASH_LENGTH));
        }

        $this->hash = $hash;
        $this->path = $path;
        $this->base = $base;
        $this->name = $name;
        $this->size = $size;
        $this->type = $type;

        // Generate the remote storage key
        $keySuffix = Uuid::v4()->toString();

        [$keyPrefix1, $keyPrefix2] = [
            substr($this->hash, 0, 2),
            substr($this->hash, 2, 2),
        ];

        $key = implode('/', [$keyPrefix1, $keyPrefix2, FilenameHelper::generate(8), $keySuffix]);

        if (null !== $extension = $type->getExtension()) {
            $key = implode('.', [$key, $extension]);
        }

        $this->key = $key;
    }

    /**
     * @see OneToMany\FileBundle\DataUri\Record\TemporaryFile::cleanup()
     */
    public function __destruct()
    {
        $this->cleanup(false);
    }

    /**
     * @see OneToMany\FileBundle\DataUri\Contract\Record\TemporaryFileInterface
     */
    #[\Override]
    public function __toString(): string
    {
        return $this->getPath();
    }

    /**
     * @see OneToMany\FileBundle\DataUri\Contract\Record\TemporaryFileInterface
     */
    #[\Override]
    public function getHash(): string
    {
        return $this->hash;
    }

    /**
     * @see OneToMany\FileBundle\DataUri\Contract\Record\TemporaryFileInterface
     */
    #[\Override]
    public function getPath(): string
    {
        return $this->path;
    }

    /**
     * @see OneToMany\FileBundle\DataUri\Contract\Record\TemporaryFileInterface
     */
    #[\Override]
    public function getBase(): string
    {
        return $this->base;
    }

    /**
     * @see OneToMany\FileBundle\DataUri\Contract\Record\TemporaryFileInterface
     */
    #[\Override]
    public function getName(): string
    {
        return $this->name;
    }

    /**
     * @see OneToMany\FileBundle\DataUri\Contract\Record\TemporaryFileInterface
     */
    #[\Override]
    public function getSize(): int
    {
        return $this->size;
    }

    /**
     * @see OneToMany\FileBundle\DataUri\Contract\Record\TemporaryFileInterface
     */
    #[\Override]
    public function getType(): FileType
    {
        return $this->type;
    }

    /**
     * @see OneToMany\FileBundle\DataUri\Contract\Record\TemporaryFileInterface
     */
    #[\Override]
    public function getExtension(): ?string
    {
        return $this->type->getExtension();
    }

    /**
     * @see OneToMany\FileBundle\DataUri\Contract\Record\TemporaryFileInterface
     */
    #[\Override]
    public function getMimeType(): string
    {
        return $this->type->getMimeType();
    }

    /**
     * @see OneToMany\FileBundle\DataUri\Contract\Record\TemporaryFileInterface
     */
    #[\Override]
    public function getKey(): string
    {
        return $this->key;
    }

    /**
     * @see OneToMany\FileBundle\DataUri\Contract\Record\TemporaryFileInterface
     */
    #[\Override]
    public function isEqual(TemporaryFileInterface $file): bool
    {
        return $this->getHash() === $file->getHash();
    }

    /**
     * @see OneToMany\FileBundle\DataUri\Contract\Record\TemporaryFileInterface
     */
    #[\Override]
    public function isSame(TemporaryFileInterface $file): bool
    {
        return $this->isEqual($file) && $this->getPath() === $file->getPath();
    }

    /**
     * @see OneToMany\FileBundle\DataUri\Contract\Record\TemporaryFileInterface
     */
    #[\Override]
    public function exists(): bool
    {
        return file_exists($this->getPath());
    }

    /**
     * @see OneToMany\FileBundle\DataUri\Contract\Record\TemporaryFileInterface
     */
    #[\Override]
    public function read(): string
    {
        if (false === $contents = @file_get_contents($this->getPath())) {
            throw new RuntimeException(sprintf('Reading the file "%s" failed.', $this->getPath()));
        }

        return $contents;
    }

    /**
     * @see OneToMany\FileBundle\DataUri\Contract\Record\TemporaryFileInterface
     */
    #[\Override]
    public function toBase64(): string
    {
        try {
            return base64_encode($this->read());
        } catch (ExceptionInterface $e) {
            throw new RuntimeException(sprintf('Encoding the file "%s" as a base64 formatted string failed.', $this->getPath()), previous: $e);
        }
    }

    /**
     * @see OneToMany\FileBundle\DataUri\Contract\Record\TemporaryFileInterface
     */
    #[\Override]
    public function toDataUri(): string
    {
        try {
            return sprintf('data:%s;base64,%s', $this->getMimeType(), $this->toBase64());
        } catch (ExceptionInterface $e) {
            throw new RuntimeException(sprintf('Encoding the file "%s" as a data URI failed.', $this->getPath()), previous: $e);
        }
    }

    /**
     * @see OneToMany\FileBundle\DataUri\Contract\Record\TemporaryFileInterface
     * @see OneToMany\FileBundle\DataUri\Record\TemporaryFile::cleanup()
     */
    #[\Override]
    public function delete(): void
    {
        $this->cleanup(true);
    }

    /**
     * @see OneToMany\FileBundle\DataUri\Contract\Record\TemporaryFileInterface
     */
    #[\Override]
    public function detach(): self
    {
        $this->isManaged = false;

        return $this;
    }

    /**
     * @see OneToMany\FileBundle\DataUri\Contract\Record\TemporaryFileInterface
     */
    #[\Override]
    public function isManaged(): bool
    {
        return $this->isManaged;
    }

    /**
     * @see \JsonSerializable
     *
     * @return array{
     *   name: non-empty-string,
     *   size: non-negative-int,
     *   mimeType: non-empty-lowercase-string,
     * }
     */
    #[\Override]
    public function jsonSerialize(): array
    {
        return [
            'name' => $this->getName(),
            'size' => $this->getSize(),
            'mimeType' => $this->getMimeType(),
        ];
    }

    /**
     * @throws RuntimeException when deleting the file fails
     */
    private function cleanup(bool $throw): void
    {
        if (!$this->isManaged()) {
            return;
        }

        try {
            new Filesystem()->remove($this->ownsBase ? $this->base : $this->path);
        } catch (FilesystemExceptionInterface $e) {
        }

        if ($throw && (isset($e) || file_exists($this->path))) {
            throw new RuntimeException(sprintf('Deleting the file "%s" failed.', $this->path), previous: $e ?? null);
        }

        $this->detach();
    }
}
