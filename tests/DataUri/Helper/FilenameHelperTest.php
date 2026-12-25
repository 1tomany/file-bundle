<?php

namespace OneToMany\FileBundle\Tests\DataUri\Helper;

use OneToMany\FileBundle\DataUri\Helper\FilenameHelper;
use OneToMany\FileBundle\Exception\InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

use function random_int;

use const PHP_INT_MAX;

#[Group('UnitTests')]
#[Group('DataUriTests')]
final class FilenameHelperTest extends TestCase
{
    public function testGeneratingFilenameRequiresNonZeroLength(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIs('The filename length must be positive.');

        FilenameHelper::generate(0);
    }

    public function testGeneratingFilenameRequiresPositiveLength(): void
    {
        $fileNameLength = -random_int(0, 128);
        $this->assertLessThan(1, $fileNameLength);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIs('The filename length must be positive.');

        FilenameHelper::generate($fileNameLength);
    }

    public function testGeneratingFilenameRequiresLengthLessThanOrEqualToMaximumFilenameLength(): void
    {
        $maximumLength = FilenameHelper::MAXIMUM_GENERATED_LENGTH;

        $filenameLength = random_int($maximumLength + 1, PHP_INT_MAX);
        $this->assertGreaterThan($maximumLength, $filenameLength);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIs('The filename length must be less than or equal to '.$maximumLength.'.');

        FilenameHelper::generate($filenameLength);
    }

    #[DataProvider('providerLength')]
    public function testGeneratingFilename(int $length): void
    {
        $this->assertMatchesRegularExpression('/^[0-9a-f]{'.$length.'}$/', FilenameHelper::generate($length));
    }

    /**
     * @return non-empty-list<array{positive-int}>
     */
    public static function providerLength(): array
    {
        $provider = [
            [1],
            [2],
            [15],
            [16],
            [FilenameHelper::MAXIMUM_GENERATED_LENGTH],
        ];

        return $provider;
    }
}
