<?php

namespace OneToMany\FileBundle\Pdf\Bridge\Mock;

use OneToMany\FileBundle\Pdf\Bridge\AbstractFileClient;
use OneToMany\FileBundle\Pdf\Contract\Enum\OutputType;
use OneToMany\FileBundle\Pdf\Resource\File\File;
use OneToMany\FileBundle\Pdf\Resource\File\Page;

use function random_int;

final readonly class FileClient extends AbstractFileClient
{
    /**
     * @see OneToMany\FileBundle\Pdf\Contract\Client\FileClientInterface
     */
    #[\Override]
    public function convert(
        string $path,
        int $firstPage = 1,
        ?int $lastPage = null,
        OutputType $outputType = OutputType::Jpeg,
        int $resolution = self::DEFAULT_RESOLUTION,
    ): \Generator {
        $this->validatePath($path);
        $this->validatePages($firstPage, $lastPage);
        $this->validateResolution($resolution);

        return $this->convertPages($firstPage, $lastPage ?? $firstPage, $outputType);
    }

    /**
     * @see OneToMany\FileBundle\Pdf\Contract\Client\FileClientInterface
     */
    #[\Override]
    public function read(string $path): File
    {
        return new File($this->validatePath($path), random_int(1, 100));
    }

    /**
     * @return \Generator<int, Page>
     */
    private function convertPages(
        int $firstPage,
        int $lastPage,
        OutputType $outputType,
    ): \Generator {
        for ($page = $firstPage; $page <= $lastPage; ++$page) {
            yield new Page($outputType, '', $page);
        }
    }
}
