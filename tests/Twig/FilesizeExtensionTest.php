<?php

namespace OneToMany\FileBundle\Tests\Twig;

use OneToMany\FileBundle\Twig\FilesizeExtension;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[Group('UnitTests')]
#[Group('TwigTests')]
final class FilesizeExtensionTest extends TestCase
{
    #[DataProvider('providerSizeScaleAndFilesize')]
    public function testFormattingFilesize(
        int $size,
        int $scale,
        string $filesize,
    ): void {
        $this->assertEquals($filesize, new FilesizeExtension()->formatFilesize($size, $scale));
    }

    /**
     * @return list<list<int|string>>
     */
    public static function providerSizeScaleAndFilesize(): array
    {
        $provider = [
            [-1, 0, '0B'],
            [-1, 4, '0.0000B'],
            [-1, 5, '0.0000B'],
            [0, 0, '0B'],
            [0, 1, '0.0B'],
            [0, 2, '0.00B'],
            [1, 0, '1B'],
            [1, 1, '1.0B'],
            [112, 0, '112B'],
            [1_023, -1, '1023B'],
            [1_023, 0, '1023B'],
            [1_024, 0, '1KB'],
            [1_024, 1, '1.0KB'],
            [1_024, 2, '1.00KB'],
            [1_024, 3, '1.000KB'],
            [1_024, 4, '1.0000KB'],
            [1_128, 0, '1KB'],
            [1_128, 1, '1.1KB'],
            [98_139, 2, '95.84KB'],
            [1_048_575, 0, '1MB'],
            [1_048_575, 1, '1.0MB'],
            [1_048_576, 0, '1MB'],
            [8_193_819, 1, '7.8MB'],
            [189_730_811, 0, '181MB'],
            [1_073_741_823, 0, '1GB'],
            [1_073_741_824, 1, '1.0GB'],
            [3_194_524_628_512, 2, '2.91TB'],
            [PHP_INT_MIN, 0, '0B'],
            [PHP_INT_MAX, 0, '8192PB'],
        ];

        return $provider;
    }

    public function testFormattingFilesizeWithSpacer(): void
    {
        $this->assertEquals('3.4 MB', new FilesizeExtension()->formatFilesize(3_569_193, 1, ' '));
    }
}
