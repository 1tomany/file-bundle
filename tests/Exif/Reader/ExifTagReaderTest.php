<?php

namespace OneToMany\FileBundle\Tests\Exif\Reader;

use OneToMany\FileBundle\Exif\Exception\InvalidArgumentException;
use OneToMany\FileBundle\Exif\Reader\ExifTagReader;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[Group('UnitTests')]
#[Group('ExifTests')]
final class ExifTagReaderTest extends TestCase
{
    public function testReadingFileRequiresReadableFile(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIs('The file "invalid_photo.jpeg" is not readable.');

        new ExifTagReader()->read('invalid_photo.jpeg');
    }

    public function testReadingFileRequiresValidImage(): void
    {
        $path = __FILE__;
        $this->assertFileExists($path);
        $this->assertFileIsReadable($path);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIs('The file "'.$path.'" is not a valid image.');

        new ExifTagReader()->read($path);
    }

    public function testReadingFileRequiresImageWithExifData(): void
    {
        $path = __DIR__.'/../../../data/files/no-exif.png';

        $this->assertFileExists($path);
        $this->assertFileIsReadable($path);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIs('Reading the EXIF data from the file "'.$path.'" failed.');

        new ExifTagReader()->read($path);
    }

    public function testReadingSafelySuppressesExceptions(): void
    {
        $path = __DIR__.'/../../../data/files/no-exif.png';

        $this->assertFileExists($path);
        $this->assertFileIsReadable($path);

        $exifTags = new ExifTagReader()->readSafely($path);

        $this->assertCount(0, $exifTags);
        $this->assertEmpty($exifTags->all());
    }
}
