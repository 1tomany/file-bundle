<?php

namespace OneToMany\FileBundle\Pdf\Bridge;

use OneToMany\FileBundle\Exception\InvalidArgumentException;
use OneToMany\FileBundle\Pdf\Contract\Client\FileClientInterface;

use function is_file;
use function is_readable;
use function sprintf;
use function trim;

abstract readonly class AbstractFileClient implements FileClientInterface
{
    /**
     * @return non-empty-string
     *
     * @throws InvalidArgumentException when the path is empty
     * @throws InvalidArgumentException when the path is not a readable file
     */
    protected function validatePath(string $path): string
    {
        if ('' === $path = trim($path)) {
            throw new InvalidArgumentException('The path cannot be empty.');
        }

        if (!is_file($path) || !is_readable($path)) {
            throw new InvalidArgumentException(sprintf('The file "%s" is not readable.', $path));
        }

        return $path;
    }

    /**
     * @throws InvalidArgumentException when the first page is less than 1
     * @throws InvalidArgumentException when the last page is less than 1
     * @throws InvalidArgumentException when the last page is less than the first page
     */
    protected function validatePages(
        int $firstPage,
        ?int $lastPage,
    ): void {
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
    }

    /**
     * @throws InvalidArgumentException when the resolution is outside the minimum and maximum bounds
     */
    protected function validateResolution(int $resolution): void
    {
        if ($resolution < self::MIN_RESOLUTION) {
            throw new InvalidArgumentException(sprintf('The resolution must be %d DPI or larger.', self::MIN_RESOLUTION));
        }

        if ($resolution > self::MAX_RESOLUTION) {
            throw new InvalidArgumentException(sprintf('The resolution must be %d DPI or smaller.', self::MAX_RESOLUTION));
        }
    }
}
