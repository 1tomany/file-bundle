<?php

namespace OneToMany\FileBundle\Pdf\Bridge\Mock;

use OneToMany\FileBundle\Pdf\Contract\Bridge\ProviderInterface;
use OneToMany\FileBundle\Pdf\Contract\Enum\OutputType;
use OneToMany\FileBundle\Pdf\Contract\Resource\FilesInterface;
use OneToMany\FileBundle\Pdf\Resource\File\File;
use OneToMany\FileBundle\Pdf\Resource\File\Page;

use function random_int;

final readonly class MockProvider implements ProviderInterface
{
    /**
     * @see OneToMany\FileBundle\Pdf\Contract\Bridge\ProviderInterface
     *
     * @return 'mock'
     */
    #[\Override]
    public static function getProvider(): string
    {
        return 'mock';
    }

    /**
     * @see OneToMany\FileBundle\Pdf\Contract\Bridge\ProviderInterface
     */
    #[\Override]
    public function convert(
        string $path,
        int $fromPage = 1,
        ?int $toPage = null,
        OutputType $outputType = OutputType::Jpeg,
        int $resolution = FilesInterface::DEFAULT_RESOLUTION,
    ): \Generator {
        $toPage ??= $fromPage;

        for ($page = $fromPage; $page <= $toPage; ++$page) {
            yield new Page($outputType, '', $page);
        }
    }

    /**
     * @see OneToMany\FileBundle\Pdf\Contract\Bridge\ProviderInterface
     */
    #[\Override]
    public function read(string $path): File
    {
        return new File($path, random_int(1, 100));
    }
}
