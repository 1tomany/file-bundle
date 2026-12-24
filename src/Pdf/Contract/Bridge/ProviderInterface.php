<?php

namespace OneToMany\FileBundle\Pdf\Contract\Bridge;

use OneToMany\FileBundle\Pdf\Contract\Enum\OutputType;
use OneToMany\FileBundle\Pdf\Contract\Resource\FilesInterface;
use OneToMany\FileBundle\Pdf\Resource\File\File;
use OneToMany\FileBundle\Pdf\Resource\File\Page;

interface ProviderInterface
{
    /**
     * @return non-empty-lowercase-string
     */
    public static function getProvider(): string;

    /**
     * @return \Generator<int, Page>
     */
    public function convert(
        string $path,
        int $fromPage = 1,
        ?int $toPage = null,
        OutputType $outputType = OutputType::Jpeg,
        int $resolution = FilesInterface::DEFAULT_RESOLUTION,
    ): \Generator;

    public function read(string $path): File;
}
