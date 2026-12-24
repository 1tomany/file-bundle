<?php

namespace OneToMany\FileBundle\Tests\Pdf\Fixture\Bridge\Imagick;

use OneToMany\FileBundle\Pdf\Contract\Client\FileClientInterface;
use OneToMany\FileBundle\Pdf\Contract\Enum\OutputType;
use OneToMany\FileBundle\Pdf\Resource\File\File;
use OneToMany\FileBundle\Pdf\Resource\File\Page;
use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;

#[AsTaggedItem('imagick')]
final readonly class FileClient implements FileClientInterface
{
    #[\Override]
    public function convert(
        string $path,
        int $firstPage = 1,
        ?int $lastPage = null,
        OutputType $outputType = OutputType::Jpeg,
        int $resolution = self::DEFAULT_RESOLUTION,
    ): \Generator {
        $lastPage ??= $firstPage;

        for ($page = $firstPage; $page <= $lastPage; ++$page) {
            yield new Page($outputType, '', $page);
        }
    }

    #[\Override]
    public function read(string $path): File
    {
        return new File($path, 1);
    }
}
