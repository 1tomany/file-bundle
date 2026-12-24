<?php

namespace OneToMany\FileBundle\Pdf\Contract\Client;

use OneToMany\FileBundle\Exception\InvalidArgumentException;
use OneToMany\FileBundle\Pdf\Contract\Enum\OutputType;
use OneToMany\FileBundle\Pdf\Exception\RuntimeException;
use OneToMany\FileBundle\Pdf\Resource\File\File;
use OneToMany\FileBundle\Pdf\Resource\File\Page;

interface FileClientInterface
{
    public const int MIN_RESOLUTION = 48;
    public const int MAX_RESOLUTION = 300;
    public const int DEFAULT_RESOLUTION = 72;

    /**
     * The arguments are validated when this method is called, but
     * each page is converted only when the generator requests it.
     *
     * @param positive-int $firstPage
     * @param ?positive-int $lastPage
     * @param int<self::MIN_RESOLUTION, self::MAX_RESOLUTION> $resolution
     *
     * @return \Generator<int, Page>
     *
     * @throws InvalidArgumentException when the path is empty
     * @throws InvalidArgumentException when the path is not a readable file
     * @throws InvalidArgumentException when the first page is less than 1
     * @throws InvalidArgumentException when the last page is less than 1
     * @throws InvalidArgumentException when the last page is less than the first page
     * @throws InvalidArgumentException when the resolution is outside the minimum and maximum bounds
     * @throws RuntimeException when converting one or more pages fails
     */
    public function convert(
        string $path,
        int $firstPage = 1,
        ?int $lastPage = null,
        OutputType $outputType = OutputType::Jpeg,
        int $resolution = self::DEFAULT_RESOLUTION,
    ): \Generator;

    /**
     * @throws InvalidArgumentException when the path is empty
     * @throws InvalidArgumentException when the path is not a readable file
     * @throws RuntimeException when reading the file fails
     */
    public function read(string $path): File;
}
