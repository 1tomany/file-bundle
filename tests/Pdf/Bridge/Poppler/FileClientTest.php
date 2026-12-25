<?php

namespace OneToMany\FileBundle\Tests\Pdf\Bridge\Poppler;

use OneToMany\FileBundle\Exception\InvalidArgumentException;
use OneToMany\FileBundle\Pdf\Bridge\Poppler\FileClient;
use OneToMany\FileBundle\Pdf\Contract\Enum\OutputType;
use OneToMany\FileBundle\Pdf\Exception\RuntimeException;
use OneToMany\FileBundle\Pdf\Resource\File\Page;
use org\bovigo\vfs\vfsStream;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Large;
use PHPUnit\Framework\TestCase;

use function array_unique;
use function finfo_open;
use function imagecreatefromstring;
use function imagesx;
use function imagesy;
use function iterator_to_array;

use const FILEINFO_MIME_TYPE;

#[Large]
#[Group('UnitTests')]
#[Group('PdfTests')]
final class FileClientTest extends TestCase
{
    #[DataProvider('providerInvalidExecutableAndOperation')]
    public function testOperationsRequireValidExecutables(
        string $executable,
        ?OutputType $outputType,
    ): void {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessageIs('The executable "'.$executable.'" could not be found.');

        $client = match ($outputType) {
            null => new FileClient(pdfInfoExecutable: $executable),
            OutputType::Text => new FileClient(pdfToTextExecutable: $executable),
            default => new FileClient(pdfToPpmExecutable: $executable),
        };

        if (null === $outputType) {
            $client->read(__FILE__);

            return;
        }

        $client->convert(__DIR__.'/../../../../data/files/pages-1.pdf', firstPage: 1, lastPage: 1, outputType: $outputType)->current();
    }

    /**
     * @return list<array{string, ?OutputType}>
     */
    public static function providerInvalidExecutableAndOperation(): array
    {
        return [
            ['invalid_pdfinfo_executable', null],
            ['invalid_pdftoppm_executable', OutputType::Jpeg],
            ['invalid_pdftotext_executable', OutputType::Text],
        ];
    }

    public function testReadingRequiresValidPdf(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessageIsOrContains('May not be a PDF file');

        new FileClient()->read(__FILE__);
    }

    public function testReadingRequiresProcessToStart(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessageMatches('/^Reading the file "vfs:\/\/root\/a+" failed.$/');

        // Exceeds the maximum size of the arguments on all platforms
        $file = vfsStream::newFile(str_repeat('a', 8 * 1024 * 1024));

        vfsStream::setup(structure: [$file]);

        new FileClient()->read($file->url());
    }

    #[DataProvider('providerPathAndPageCount')]
    public function testReadingFile(
        string $path,
        int $pageCount,
    ): void {
        $this->assertSame($pageCount, new FileClient()->read($path)->pageCount);
    }

    /**
     * @return list<array{non-empty-string, int}>
     */
    public static function providerPathAndPageCount(): array
    {
        return [
            [__DIR__.'/../../../../data/files/pages-1.pdf', 1],
            [__DIR__.'/../../../../data/files/pages-2.pdf', 2],
            [__DIR__.'/../../../../data/files/pages-3.pdf', 3],
            [__DIR__.'/../../../../data/files/pages-4.pdf', 4],
        ];
    }

    public function testConvertingRequiresValidPdf(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessageIsOrContains('May not be a PDF file');

        new FileClient()->convert(__FILE__, lastPage: 1)->current();
    }

    public function testConvertingRequiresValidPage(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessageIsOrContains('Wrong page range given');

        new FileClient()->convert(__DIR__.'/../../../../data/files/pages-1.pdf', 2, 2)->current();
    }

    public function testConvertingValidatesArgumentsBeforeIteration(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIs('The last page must be greater than or equal to the first page.');

        new FileClient()->convert(__DIR__.'/../../../../data/files/pages-1.pdf', 2, 1);
    }

    /**
     * @param positive-int $firstPage
     * @param ?positive-int $lastPage
     */
    #[DataProvider('providerPathRangeAndCount')]
    public function testConvertingPageRanges(
        string $path,
        int $firstPage,
        ?int $lastPage,
        int $count,
    ): void {
        $this->assertCount($count, iterator_to_array(new FileClient()->convert($path, $firstPage, $lastPage)));
    }

    /**
     * @return list<
     *   array{
     *     non-empty-string,
     *     positive-int,
     *     ?positive-int,
     *     positive-int,
     *   },
     * >
     */
    public static function providerPathRangeAndCount(): array
    {
        return [
            [__DIR__.'/../../../../data/files/pages-1.pdf', 1, null, 1],
            [__DIR__.'/../../../../data/files/pages-2.pdf', 1, 2, 2],
            [__DIR__.'/../../../../data/files/pages-3.pdf', 2, null, 2],
            [__DIR__.'/../../../../data/files/pages-4.pdf', 2, 4, 3],
            [__DIR__.'/../../../../data/files/pages-4.pdf', 4, null, 1],
        ];
    }

    /**
     * @param positive-int $page
     */
    #[DataProvider('providerPathPageAndText')]
    public function testConvertingPdfToText(
        string $path,
        int $page,
        string $text,
    ): void {
        $pages = new FileClient()->convert(
            $path,
            $page,
            $page,
            OutputType::Text,
        );

        $pages = iterator_to_array($pages);

        $this->assertCount(1, $pages);
        $this->assertSame($page, $pages[0]->page);
        $this->assertStringContainsString($text, $pages[0]->data);
    }

    /**
     * @return list<
     *   array{
     *     non-empty-string,
     *     positive-int,
     *     non-empty-string,
     *   },
     * >
     */
    public static function providerPathPageAndText(): array
    {
        return [
            [__DIR__.'/../../../../data/files/pages-2.pdf', 1, 'Amazon Simple Storage Service'],
            [__DIR__.'/../../../../data/files/pages-2.pdf', 2, 'Storage Service: API Reference'],
            [__DIR__.'/../../../../data/files/pages-3.pdf', 3, 'Learn more about the AWS CLI'],
            [__DIR__.'/../../../../data/files/pages-4.pdf', 4, 'API Version 2006-03-01 iv'],
        ];
    }

    /**
     * @param positive-int $page
     * @param int<48, 300> $resolution
     * @param positive-int $width
     * @param positive-int $height
     */
    #[DataProvider('providerImageArgumentsAndDimensions')]
    public function testConvertingPdfToImage(
        string $path,
        int $page,
        OutputType $outputType,
        int $resolution,
        int $width,
        int $height,
    ): void {
        $pages = new FileClient()->convert(
            $path,
            $page,
            $page,
            $outputType,
            $resolution,
        );

        $page = $pages->current();
        $this->assertInstanceOf(Page::class, $page);

        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $this->assertInstanceOf(\finfo::class, $finfo);

        $format = $finfo->buffer($page->data);
        $this->assertSame($outputType->getFormat(), $format);

        $image = imagecreatefromstring($page->data);
        $this->assertInstanceOf(\GdImage::class, $image);
        $this->assertSame($width, imagesx($image));
        $this->assertSame($height, imagesy($image));
    }

    /**
     * @return list<
     *   array{
     *     non-empty-string,
     *     positive-int,
     *     OutputType,
     *     int<48, 300>,
     *     positive-int,
     *     positive-int,
     *   },
     * >
     */
    public static function providerImageArgumentsAndDimensions(): array
    {
        return [
            [__DIR__.'/../../../../data/files/pages-1.pdf', 1, OutputType::Jpeg, 48, 408, 528],
            [__DIR__.'/../../../../data/files/pages-1.pdf', 1, OutputType::Jpeg, 150, 1275, 1650],
            [__DIR__.'/../../../../data/files/pages-1.pdf', 1, OutputType::Png, 300, 2550, 3300],
            [__DIR__.'/../../../../data/files/pages-4.pdf', 4, OutputType::Jpeg, 72, 612, 792],
        ];
    }

    public function testConvertingPdfToImageConvertsEachPage(): void
    {
        $hashes = [];

        $pages = new FileClient()->convert(__DIR__.'/../../../../data/files/pages-4.pdf', resolution: 48);

        foreach ($pages as $page) {
            $hashes[] = $page->hash;
        }

        $this->assertCount(4, array_unique($hashes));
    }
}
