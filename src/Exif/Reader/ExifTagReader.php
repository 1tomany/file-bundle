<?php

namespace OneToMany\FileBundle\Exif\Reader;

use OneToMany\FileBundle\Exif\Contract\Exception\ExceptionInterface as ExifExceptionInterface;
use OneToMany\FileBundle\Exif\Contract\Reader\ExifReaderInterface;
use OneToMany\FileBundle\Exif\Contract\Reader\ExifTagReaderInterface;
use OneToMany\FileBundle\Exif\Exception\InvalidArgumentException;
use OneToMany\FileBundle\Exif\Record\ExifMap;
use OneToMany\FileBundle\Exif\Record\ExifValue;

use function is_file;
use function is_readable;
use function sprintf;

/**
 * @phpstan-import-type ExifValueList from ExifValue
 * @phpstan-import-type ExifValueMap from ExifValue
 */
class ExifTagReader implements ExifTagReaderInterface
{
    public function __construct(
        private readonly ExifReaderInterface $reader = new NativeExifReader(),
    ) {
    }

    /**
     * @see OneToMany\FileBundle\Exif\Contract\Reader\ExifTagReaderInterface
     *
     * @throws InvalidArgumentException when the file is not readable
     * @throws InvalidArgumentException when the file is not a valid image
     * @throws InvalidArgumentException when reading the EXIF data fails
     */
    public function read(string $path): ExifMap
    {
        if (!is_file($path) || !is_readable($path)) {
            throw new InvalidArgumentException(sprintf('The file "%s" is not readable.', $path));
        }

        if (false === $this->reader->imageType($path)) {
            throw new InvalidArgumentException(sprintf('The file "%s" is not a valid image.', $path));
        }

        /**
         * @var false|array<non-empty-string, int|string|ExifValueList|ExifValueMap> $exifTags
         */
        $exifTags = $this->reader->readData($path);

        if (false === $exifTags) {
            throw new InvalidArgumentException(sprintf('Reading the EXIF data from the file "%s" failed.', $path));
        }

        return new ExifMap($exifTags);
    }

    /**
     * @see OneToMany\FileBundle\Exif\Contract\Reader\ExifTagReaderInterface
     */
    public function readSafely(string $path): ExifMap
    {
        try {
            return $this->read($path);
        } catch (ExifExceptionInterface) {
        }

        return new ExifMap([]);
    }
}
