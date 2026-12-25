<?php

namespace OneToMany\FileBundle\Tests\DataUri\Record;

use OneToMany\FileBundle\DataUri\Contract\Enum\FileType;
use OneToMany\FileBundle\DataUri\Contract\Record\TemporaryFileInterface;
use OneToMany\FileBundle\DataUri\DataDecoder;
use OneToMany\FileBundle\DataUri\Record\TemporaryFile;
use OneToMany\FileBundle\Exception\InvalidArgumentException;
use OneToMany\FileBundle\Exception\RuntimeException;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;

use function base64_encode;
use function basename;
use function realpath;

#[Group('UnitTests')]
#[Group('DataUriTests')]
final class TemporaryFileTest extends TestCase
{
    public function testConstructorRequiresNonEmptyPath(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIs('The path cannot be empty.');

        new TemporaryFile('', 'php-logo.png', 10289, FileType::Png);
    }

    public function testConstructorRequiresPathToNotBeDirectory(): void
    {
        $path = realpath(__DIR__.'/../../../data/files/');

        $this->assertIsString($path);
        $this->assertDirectoryExists($path);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIs('The path "'.$path.'" cannot be a directory or link.');

        new TemporaryFile($path, 'php-logo.png', 10289, FileType::Png);
    }

    public function testConstructorRequiresNonEmptyName(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIs('The name cannot be empty.');

        new TemporaryFile(__DIR__.'/../../../data/files/php-logo.png', '', 10289, FileType::Png);
    }

    public function testConstructorRequiresNonNegativeSize(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIs('The size cannot be negative.');

        new TemporaryFile(__DIR__.'/../../../data/files/php-logo.png', 'php-logo.png', -1, FileType::Png);
    }

    public function testConstructorRequiresHashToBeGenerated(): void
    {
        $path = __DIR__.'/files/missing.pdf';
        $this->assertFileDoesNotExist($path);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessageIs('Calculating a hash of the file "'.$path.'" failed.');

        new TemporaryFile($path, 'missing.pdf', 10391, FileType::Pdf);
    }

    public function _testConstructorGeneratesKeyWithBaseWhenBaseIsNotEmpty(): void
    {
        $file = $this->decodeFile('php-logo.png');
        $this->assertFileExists($file->getPath());

        $this->assertDirectoryExists($file->getBase());

        $base = basename($file->getBase());
        $this->assertStringContainsString($base, $file->getKey());
    }

    public function testDestructorDeletesTemporaryFile(): void
    {
        $file = $this->decodeFile('php-logo.png');

        $this->assertFileExists($file->getPath());
        $this->assertDirectoryExists($file->getBase());

        $file->__destruct();

        $this->assertFileDoesNotExist($file->getPath());
        $this->assertDirectoryDoesNotExist($file->getBase());
    }

    public function testDestructorDoesNotDeleteTemporaryFileWhenFileDoesNotExist(): void
    {
        $file = $this->decodeFile('php-logo.png');

        $this->assertFileExists($file->getPath());
        $this->assertDirectoryExists($file->getBase());

        new Filesystem()->remove($file->getPath());
        $this->assertFileDoesNotExist($file->getPath());

        $file->__destruct();

        $this->assertFileDoesNotExist($file->getPath());
        $this->assertDirectoryDoesNotExist($file->getBase());
    }

    public function testToStringReturnsPath(): void
    {
        $file = $this->decodeFile('php-logo.png');

        $this->assertEquals($file->getPath(), $file->__toString());
    }

    public function testIsNotEqualWhenFilesHaveDifferentHashes(): void
    {
        $file1 = $this->decodeFile('github-links.pdf');
        $file2 = $this->decodeFile('github-links.docx');

        $this->assertFalse($file1->isEqual($file2));
        $this->assertFalse($file2->isEqual($file1));
        $this->assertNotEquals($file1->getHash(), $file2->getHash());
    }

    public function testIsEqualWhenFilesHaveIdenticalHashes(): void
    {
        $file1 = $this->decodeFile('php-logo.png');
        $file2 = $this->decodeFile('php-logo.png');

        $this->assertTrue($file1->isEqual($file2));
        $this->assertTrue($file2->isEqual($file1));
        $this->assertSame($file1->getHash(), $file2->getHash());
    }

    public function testIsSameWhenFilesHaveIdenticalHashesAndPaths(): void
    {
        $file1 = $this->decodeFile('php-logo.png');
        $file2 = clone $file1;

        $this->assertTrue($file1->isSame($file2));
        $this->assertTrue($file2->isSame($file1));
        $this->assertSame($file1->getPath(), $file2->getPath());
        $this->assertSame($file1->getHash(), $file2->getHash());
    }

    public function testReadingFileRequiresFileToExist(): void
    {
        $file = $this->decodeFile('php-logo.png');
        $this->assertFileExists($file->getPath());

        new Filesystem()->remove($file->getPath());
        $this->assertFileDoesNotExist($file->getPath());

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessageIs('Reading the file "'.$file->getPath().'" failed.');

        $file->read();
    }

    public function testToBase64RequiresFileToExist(): void
    {
        $file = $this->decodeFile('php-logo.png');
        $this->assertFileExists($file->getPath());

        new Filesystem()->remove($file->getPath());
        $this->assertFileDoesNotExist($file->getPath());

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessageIs('Encoding the file "'.$file->getPath().'" as a base64 formatted string failed.');

        $file->toBase64();
    }

    public function testToBase64(): void
    {
        $file = $this->decodeFile('php-logo.png');
        $this->assertFileExists($file->getPath());

        $encodedFile = base64_encode($file->read());
        $this->assertSame($file->toBase64(), $encodedFile);
    }

    public function testToDataUriRequiresFileToExist(): void
    {
        $file = $this->decodeFile('php-logo.png');
        $this->assertFileExists($file->getPath());

        new Filesystem()->remove($file->getPath());
        $this->assertFileDoesNotExist($file->getPath());

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessageIs('Encoding the file "'.$file->getPath().'" as a data URI failed.');

        $file->toDataUri();
    }

    public function testDeleteFileIsIdempotent(): void
    {
        $file = $this->decodeFile('php-logo.png');

        $this->assertTrue($file->isManaged());
        $this->assertFileExists($file->getPath());
        $this->assertDirectoryExists($file->getBase());

        $file->delete();
        $file->delete();

        $this->assertFalse($file->isManaged());
        $this->assertFileDoesNotExist($file->getPath());
        $this->assertDirectoryDoesNotExist($file->getBase());
    }

    public function testDetachTransfersCleanupResponsibility(): void
    {
        $file = $this->decodeFile('php-logo.png');

        $this->assertTrue($file->isManaged());
        $this->assertFileExists($file->getPath());

        $file->detach();

        $this->assertFalse($file->isManaged());
        $this->assertFileExists($file->getPath());

        $file->delete();

        $this->assertFalse($file->isManaged());
        $this->assertFileExists($file->getPath());

        new Filesystem()->remove($file->getBase());
    }

    /**
     * @param non-empty-string $name
     */
    private function decodeFile(string $name): TemporaryFile
    {
        /** @var TemporaryFile&TemporaryFileInterface $file */
        $file = new DataDecoder()->decode(__DIR__.'/../../../data/files/'.$name);

        return $file;
    }
}
