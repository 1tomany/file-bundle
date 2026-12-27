<?php

namespace OneToMany\FileBundle\Tests\Pdf\Contract\Enum;

use OneToMany\FileBundle\Pdf\Contract\Enum\OutputType;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[Group('UnitTests')]
#[Group('PdfTests')]
final class OutputTypeTest extends TestCase
{
    #[DataProvider('providerOutputTypeAndExtension')]
    public function testGettingExtension(
        OutputType $type,
        string $extension,
    ): void {
        $this->assertEquals($extension, $type->getExtension());
    }

    /**
     * @return list<list<non-empty-lowercase-string|OutputType>>
     */
    public static function providerOutputTypeAndExtension(): array
    {
        $provider = [
            [OutputType::Jpeg, 'jpeg'],
            [OutputType::Png, 'png'],
            [OutputType::Text, 'txt'],
        ];

        return $provider;
    }

    #[DataProvider('providerOutputTypeAndMimeType')]
    public function testGettingMimeType(
        OutputType $outputType,
        string $mimeType,
    ): void {
        $this->assertEquals($mimeType, $outputType->getMimeType());
    }

    /**
     * @return list<list<non-empty-lowercase-string|OutputType>>
     */
    public static function providerOutputTypeAndMimeType(): array
    {
        $provider = [
            [OutputType::Jpeg, 'image/jpeg'],
            [OutputType::Png, 'image/png'],
            [OutputType::Text, 'text/plain'],
        ];

        return $provider;
    }
}
