<?php

namespace OneToMany\FileBundle\Tests\Pdf\Resource;

use OneToMany\FileBundle\Pdf\Bridge\Mock\MockProvider;
use OneToMany\FileBundle\Exception\InvalidArgumentException;
use OneToMany\FileBundle\Pdf\Resource\Files;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[Group('UnitTests')]
#[Group('PdfTests')]
final class FilesTest extends TestCase
{
    /**
     * @param class-string<InvalidArgumentException|InvalidArgumentException> $exceptionType
     */
    #[DataProvider('providerInvalidConversionArguments')]
    public function testConvertingValidatesArguments(
        int $fromPage,
        ?int $toPage,
        int $resolution,
        string $exceptionType,
        string $message,
    ): void {
        $this->expectException($exceptionType);
        $this->expectExceptionMessageIs($message);

        new Files(new MockProvider())->convert(__FILE__, $fromPage, $toPage, resolution: $resolution); // @phpstan-ignore-line
    }

    /**
     * @return list<array{int, ?int, int, string}>
     */
    public static function providerInvalidConversionArguments(): array
    {
        return [
            [0, null, 72, InvalidArgumentException::class, 'The first page must be greater than 0.'],
            [1, 0, 72, InvalidArgumentException::class, 'The last page must be greater than 0.'],
            [2, 1, 72, InvalidArgumentException::class, 'The last page must be greater than or equal to the first page.'],
            [1, null, 47, InvalidArgumentException::class, 'The resolution must be 48 DPI or larger.'],
            [1, null, 301, InvalidArgumentException::class, 'The resolution must be 300 DPI or smaller.'],
        ];
    }

    public function testReadingRequiresReadablePath(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIs('The path cannot be empty.');

        new Files(new MockProvider())->read('');
    }
}
