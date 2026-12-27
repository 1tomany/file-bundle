<?php

namespace OneToMany\FileBundle\Tests\DataUri\Record;

use OneToMany\FileBundle\DataUri\Contract\Enum\FileType;
use OneToMany\FileBundle\DataUri\Contract\Record\TemporaryFileInterface;
use OneToMany\FileBundle\DataUri\DataDecoder;
use OneToMany\FileBundle\DataUri\Record\TemporaryFile;
use OneToMany\FileBundle\DataUri\Serializer\TemporaryFileNormalizer;
use OneToMany\FileBundle\Exception\InvalidArgumentException;
use OneToMany\FileBundle\Exception\RuntimeException;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Filesystem\Path;
use Symfony\Component\Uid\Uuid;

use function base64_encode;
use function basename;
use function json_encode;
use function realpath;
use function substr;
use function sys_get_temp_dir;
use function uniqid;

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

    public function testConstructorRequiresPathToHaveDirectory(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIs('The base directory cannot be empty.');

        new TemporaryFile('php-logo.png', 'php-logo.png', 10289, FileType::Png);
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

    public function testConstructorGeneratesKey(): void
    {
        $file = $this->decodeFile('php-logo.png');

        $hash = $file->getHash();

        $this->assertMatchesRegularExpression('#^'.substr($hash, 0, 2).'/'.substr($hash, 2, 2).'/[0-9a-f]{8}/[0-9a-f-]{36}\.png$#', $file->getKey());
        $this->assertStringNotContainsString(basename($file->getBase()), $file->getKey());
    }

    public function testConstructorGeneratesKeyWithoutExtensionWhenTypeHasNone(): void
    {
        $file = new DataDecoder()->decode('data:,Test', FileType::Other);

        $this->assertTrue(Uuid::isValid(basename($file->getKey())));
    }

    public function testPropertiesMatchMethods(): void
    {
        $file = $this->decodeFile('php-logo.png');

        $this->assertSame($file->getHash(), $file->hash);
        $this->assertSame($file->getPath(), $file->path);
        $this->assertSame($file->getBase(), $file->base);
        $this->assertSame($file->getName(), $file->name);
        $this->assertSame($file->getSize(), $file->size);
        $this->assertSame($file->getType(), $file->type);
        $this->assertSame($file->getExtension(), $file->extension);
        $this->assertSame($file->getMimeType(), $file->mimeType);
        $this->assertSame($file->getKey(), $file->key);
    }

    public function testExtensionPropertyIsNullWhenTypeHasNone(): void
    {
        $file = new DataDecoder()->decode('data:,Test', FileType::Other);

        $this->assertNull($file->extension);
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

    public function testDeletingFileDoesNotDeleteBaseItDoesNotOwn(): void
    {
        $directory = Path::join(sys_get_temp_dir(), uniqid('file-bundle-', true));

        $filesystem = new Filesystem();
        $filesystem->dumpFile($directory.'/file.txt', 'Hello, world!');
        $filesystem->dumpFile($directory.'/other.txt', 'Hello, world!');

        try {
            new TemporaryFile($directory.'/file.txt', 'file.txt', 13, FileType::Txt)->delete();

            $this->assertFileDoesNotExist($directory.'/file.txt');
            $this->assertFileExists($directory.'/other.txt');
        } finally {
            $filesystem->remove($directory);
        }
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

    public function testJsonEncoding(): void
    {
        $file = new DataDecoder()->decode('data:,Test', name: 'test.txt');

        $this->assertSame('{"name":"test.txt","size":4,"mimeType":"text\/plain"}', json_encode($file));
    }

    public function testJsonSerializeMatchesNormalizer(): void
    {
        $file = $this->decodeFile('php-logo.png');

        $this->assertSame(new TemporaryFileNormalizer()->normalize($file), $file->jsonSerialize());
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
