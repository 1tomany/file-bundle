<?php

namespace OneToMany\FileBundle\Tests\Pdf\Bridge\Mock;

use OneToMany\FileBundle\Exception\InvalidArgumentException;
use OneToMany\FileBundle\Pdf\Bridge\Mock\FileClient;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

use function iterator_to_array;

#[Group('UnitTests')]
#[Group('PdfTests')]
final class FileClientTest extends TestCase
{
    #[DataProvider('providerInvalidConversionArguments')]
    public function testConvertingValidatesArguments(
        int $firstPage,
        ?int $lastPage,
        int $resolution,
        string $message,
    ): void {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIs($message);

        new FileClient()->convert(__FILE__, $firstPage, $lastPage, resolution: $resolution); // @phpstan-ignore-line
    }

    /**
     * @return list<array{int, ?int, int, string}>
     */
    public static function providerInvalidConversionArguments(): array
    {
        return [
            [0, null, 72, 'The first page must be greater than 0.'],
            [1, 0, 72, 'The last page must be greater than 0.'],
            [2, 1, 72, 'The last page must be greater than or equal to the first page.'],
            [1, null, 47, 'The resolution must be 48 DPI or larger.'],
            [1, null, 301, 'The resolution must be 300 DPI or smaller.'],
        ];
    }

    #[DataProvider('providerInvalidPath')]
    public function testConvertingRequiresReadableFile(string $path): void
    {
        $this->expectException(InvalidArgumentException::class);

        new FileClient()->convert($path);
    }

    #[DataProvider('providerInvalidPath')]
    public function testReadingRequiresReadableFile(string $path): void
    {
        $this->expectException(InvalidArgumentException::class);

        new FileClient()->read($path);
    }

    /**
     * @return list<array{string}>
     */
    public static function providerInvalidPath(): array
    {
        return [
            [''],
            [' '],
            [__DIR__],
            [__DIR__.'/missing.pdf'],
        ];
    }

    public function testConvertingPages(): void
    {
        $this->assertCount(3, iterator_to_array(new FileClient()->convert(__FILE__, 2, 4)));
    }

    public function testReadingFile(): void
    {
        $this->assertSame(__FILE__, new FileClient()->read(__FILE__)->path);
    }
}
