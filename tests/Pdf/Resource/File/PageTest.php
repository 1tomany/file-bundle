<?php

namespace OneToMany\FileBundle\Tests\Pdf\Resource\File;

use OneToMany\FileBundle\Exception\InvalidArgumentException;
use OneToMany\FileBundle\Pdf\Contract\Enum\OutputType;
use OneToMany\FileBundle\Pdf\Resource\File\Page;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

use function base64_encode;
use function hash;
use function strlen;

#[Group('UnitTests')]
#[Group('PdfTests')]
final class PageTest extends TestCase
{
    public function testConstructingPageCalculatesMetadata(): void
    {
        $text = 'PDF Page';

        $size = strlen($text);
        $hash = hash('sha256', $text);

        $page = new Page(OutputType::Text, $text, 3);

        $this->assertSame(3, $page->page);
        $this->assertSame($size, $page->size);
        $this->assertSame($hash, $page->hash);
        $this->assertSame('page-3.txt', $page->getName());
    }

    public function testPageCannotBeNegative(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIs('The page must be greater than 0.');

        new Page(OutputType::Text, '', -1);
    }

    #[DataProvider('providerOutputTypeAndMimeType')]
    public function testConvertingToDataUri(
        OutputType $outputType,
        string $mimeType,
    ): void {
        $this->assertSame("data:{$mimeType};base64,".base64_encode('data'), new Page($outputType, 'data')->toDataUri());
    }

    /**
     * @return list<array{OutputType, non-empty-lowercase-string}>
     */
    public static function providerOutputTypeAndMimeType(): array
    {
        return [
            [OutputType::Jpeg, 'image/jpeg'],
            [OutputType::Png, 'image/png'],
            [OutputType::Text, 'text/plain'],
        ];
    }
}
