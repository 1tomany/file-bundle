<?php

namespace OneToMany\FileBundle\Pdf\Resource;

use OneToMany\FileBundle\Pdf\Contract\Bridge\ProviderInterface;
use OneToMany\FileBundle\Pdf\Contract\Enum\OutputType;
use OneToMany\FileBundle\Pdf\Contract\Resource\FilesInterface;
use OneToMany\FileBundle\Exception\InvalidArgumentException;
use OneToMany\FileBundle\Pdf\Resource\File\File;

use function is_file;
use function is_readable;
use function sprintf;
use function trim;

final readonly class Files implements FilesInterface
{
    public function __construct(
        private ProviderInterface $provider,
    ) {
    }

    /**
     * @see OneToMany\FileBundle\Pdf\Contract\Resource\FilesInterface
     */
    #[\Override]
    public function convert(
        string $path,
        int $firstPage = 1,
        ?int $lastPage = null,
        OutputType $outputType = OutputType::Jpeg,
        int $resolution = 72,
    ): \Generator {
        $path = $this->assertPathIsValid($path);

        if ($firstPage < 1) {
            throw new InvalidArgumentException('The first page must be greater than 0.');
        }

        if (null !== $lastPage) {
            if ($lastPage < 1) {
                throw new InvalidArgumentException('The last page must be greater than 0.');
            }

            if ($lastPage < $firstPage) {
                throw new InvalidArgumentException('The last page must be greater than or equal to the first page.');
            }
        }

        if ($resolution < self::MIN_RESOLUTION) {
            throw new InvalidArgumentException(sprintf('The resolution must be %d DPI or larger.', self::MIN_RESOLUTION));
        }

        if ($resolution > self::MAX_RESOLUTION) {
            throw new InvalidArgumentException(sprintf('The resolution must be %d DPI or smaller.', self::MAX_RESOLUTION));
        }

        return $this->provider->convert($path, $firstPage, $lastPage, $outputType, $resolution);
    }

    /**
     * @see OneToMany\FileBundle\Pdf\Contract\Resource\FilesInterface
     */
    #[\Override]
    public function read(string $path): File
    {
        return $this->provider->read($this->assertPathIsValid($path));
    }

    /**
     * @return non-empty-string
     *
     * @throws InvalidArgumentException when the path is empty
     * @throws InvalidArgumentException when the path is not a readable file
     */
    private function assertPathIsValid(string $path): string
    {
        if ('' === $path = trim($path)) {
            throw new InvalidArgumentException('The path cannot be empty.');
        }

        if (!is_file($path) || !is_readable($path)) {
            throw new InvalidArgumentException(sprintf('The file "%s" is not readable.', $path));
        }

        return $path;
    }
}
