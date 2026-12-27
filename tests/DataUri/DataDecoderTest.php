<?php

namespace OneToMany\FileBundle\Tests\DataUri;

use OneToMany\FileBundle\DataUri\Contract\Enum\FileType;
use OneToMany\FileBundle\DataUri\DataDecoder;
use OneToMany\FileBundle\Exception\InvalidArgumentException;
use OneToMany\FileBundle\Exception\RuntimeException;
use org\bovigo\vfs\vfsStream;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Exception\IOException;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Filesystem\Path;
use Symfony\Component\Uid\Uuid;

use function array_rand;
use function basename;
use function random_bytes;
use function setlocale;
use function sprintf;
use function str_repeat;
use function sys_get_temp_dir;

use const LC_CTYPE;

#[Group('UnitTests')]
#[Group('DataUriTests')]
final class DataDecoderTest extends TestCase
{
    public function testConstructorRequiresNonEmptyRootDirectoryName(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIs('The root directory name cannot be empty.');

        new DataDecoder(rootDirectory: ' ');
    }

    public function testConstructorRequiresWritableRootDirectory(): void
    {
        $rootDirectory = Path::getRoot('/');

        $this->assertDirectoryExists($rootDirectory);
        $this->assertDirectoryIsNotWritable($rootDirectory);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIs('The root directory "'.$rootDirectory.'" is not writable.');

        new DataDecoder(rootDirectory: $rootDirectory);
    }

    public function testConstructorRequiresRootDirectoryBeAbsolutePath(): void
    {
        $rootDirectory = '../';

        $this->assertDirectoryExists($rootDirectory);
        $this->assertDirectoryIsWritable($rootDirectory);
        $this->assertTrue(Path::isRelative($rootDirectory));

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIs('The root directory "'.$rootDirectory.'" is not an absolute path.');

        new DataDecoder(rootDirectory: $rootDirectory);
    }

    public function testDecodingDataRequiresStringableData(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIsOrContains('The data must be a non-NULL string or implement the "\Stringable" interface.');

        (void) new DataDecoder()->decode(null);
    }

    public function testDecodingDataRequiresNonEmptyData(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIsOrContains('The data cannot be empty.');

        (void) new DataDecoder()->decode(' ');
    }

    public function testDecodingDataRequiresDataToNotBeDirectory(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIsOrContains('The data cannot be a directory.');

        (void) new DataDecoder()->decode(__DIR__);
    }

    public function testDecodingDataRequiresDataToNotContainNonPrintableBytes(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIsOrContains('The data cannot contain non-printable, control, or NULL-terminated characters.');

        (void) new DataDecoder()->decode(random_bytes(1024));
    }

    public function testDecodingDataDataRequiresReadableFileToExist(): void
    {
        // Arrange: Create unreadable virtual file
        $file = vfsStream::newFile('Invoice_1984.pdf');
        $file->chmod(0400)->chown(vfsStream::OWNER_ROOT);

        vfsStream::setup(structure: [$file]);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIsOrContains('The file "'.$file->url().'" is not readable.');

        $this->assertFileIsNotReadable($file->url());
        (void) new DataDecoder()->decode($file->url());
    }

    public function testDecodingDataRequiresValidDataUri(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessageIsOrContains('Opening a stream to decode the data failed.');

        (void) new DataDecoder()->decode('data:image/gif;base64,!R0lG**AQ/ABAIAAAAAAA++ACH5BAEAAAAALAA?AEAOw==');
    }

    public function testDecodingDataRequiresWritingDataToTemporaryFile(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessageMatches('/^Copying (.+) to (.+) failed.$/');

        $filesystem = $this->createMock(Filesystem::class);
        $filesystem->expects($this->once())->method('copy')->willThrowException(new IOException('Error'));

        (void) new DataDecoder($filesystem)->decode(__DIR__.'/../../data/files/github-links.pdf');
    }

    public function testDecodingDataRequiresWritingStreamToTemporaryFile(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessageMatches('/^Writing the contents of the stream to the file (.+) failed.$/');

        $filesystem = $this->createMock(Filesystem::class);
        $filesystem->expects($this->once())->method('dumpFile')->willThrowException(new IOException('Error'));

        (void) new DataDecoder($filesystem)->decode('data:,Test');
    }

    public function testDecodingDataRequiresNameToNotContainNullBytes(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIs('The name cannot contain NULL bytes.');

        (void) new DataDecoder()->decode('data:,Test', name: "a\0b.txt");
    }

    /**
     * @param non-empty-string $name
     * @param non-empty-string $fileName
     */
    #[DataProvider('providerNameAndFileName')]
    public function testDecodingDataCanSetName(
        string $name,
        string $fileName,
    ): void {
        $file = new DataDecoder()->decode('data:text/plain,Hello%2C%20world%21', name: $name);

        $this->assertFileExists($file->getPath());
        $this->assertEquals($fileName, $file->getName());
        $this->assertTrue(Uuid::isValid(basename($file->getPath(), '.txt')));
        $this->assertMatchesRegularExpression('/^[0-9a-f]{8}$/', basename($file->getBase()));
    }

    /**
     * @return non-empty-list<array{non-empty-string, non-empty-string}>
     */
    public static function providerNameAndFileName(): array
    {
        $provider = [
            ['Hello_World.txt', 'Hello_World.txt'],
            [' 3302 Project  Plans (v2).txt ', '3302 Project  Plans (v2).txt'],
            ['Résumé 🐘.txt', 'Résumé 🐘.txt'],
            ['a#b?c%20d.txt', 'a#b?c%20d.txt'],
            ['.txt', '.txt'],
            ['/tmp/data.txt', 'data.txt'],
            ['../../data.txt', 'data.txt'],
            ['C:\\tmp\\data.txt', 'data.txt'],
            ['..\\..\\data.txt', 'data.txt'],
            ['data.txt /', 'data.txt'],
            ['Report v1.2', 'Report v1.2'],
            ['LICENSE', 'LICENSE'],
            [str_repeat('é', 60).'.txt', str_repeat('é', 60).'.txt'],
            [str_repeat('漢', 90).'.txt', str_repeat('漢', 90).'.txt'],
            [str_repeat('a', 300).'.txt', str_repeat('a', 300).'.txt'],
        ];

        return $provider;
    }

    #[DataProvider('providerNameWithoutFileName')]
    public function testDecodingDataGeneratesNameIfFileNameIsNotFound(string $name): void
    {
        $file = new DataDecoder()->decode('data:text/plain,Hello%2C%20world%21', name: $name);

        $this->assertTrue(Uuid::isValid(basename($file->getName(), '.txt')));
        $this->assertEquals($file->getName(), basename($file->getPath()));
    }

    /**
     * @return non-empty-list<array{string}>
     */
    public static function providerNameWithoutFileName(): array
    {
        $provider = [
            [''],
            [' '],
            ['/'],
            ['\\'],
            ['.'],
            ['..'],
            ['../..'],
            ['/tmp/ /'],
        ];

        return $provider;
    }

    public function testDecodingTemporaryFileWithUnicodeName(): void
    {
        $locale = setlocale(LC_CTYPE, '0');
        $this->assertIsString($locale);

        setlocale(LC_CTYPE, 'C');

        try {
            $file = new DataDecoder()->decode('data:,Test', name: 'Résumé.txt');

            $this->assertTrue($file->isEqual(new DataDecoder()->decode($file)));
        } finally {
            setlocale(LC_CTYPE, $locale);
        }
    }

    /**
     * @param non-empty-string $name
     */
    #[DataProvider('providerNameAndType')]
    public function testDecodingDataKeepsOldExtensions(
        string $name,
        FileType $type,
    ): void {
        $file = new DataDecoder()->decode('data:,Test', name: $name);

        $this->assertSame($type, $file->getType());
        $this->assertNotNull($type->getExtension());
        $this->assertStringEndsWith('.'.$type->getExtension(), $file->getPath());
    }

    /**
     * @return non-empty-list<array{non-empty-string, FileType}>
     */
    public static function providerNameAndType(): array
    {
        $provider = [
            ['index.htm', FileType::Htm],
            ['photo.jpg', FileType::Jpg],
            ['PHOTO.JPG', FileType::Jpg],
        ];

        return $provider;
    }

    /**
     * @param non-empty-string $url
     * @param non-empty-string $name
     */
    #[DataProvider('providerUrlAndName')]
    public function testDecodingUrlDecodesName(
        string $url,
        string $name,
    ): void {
        $this->assertEquals($name, new DataDecoder($this->createUrlFilesystem())->decode($url)->getName());
    }

    /**
     * @return non-empty-list<array{non-empty-string, non-empty-string}>
     */
    public static function providerUrlAndName(): array
    {
        $provider = [
            ['https://example.com/file.txt?id=1', 'file.txt'],
            ['https://example.com/My%20File.txt', 'My File.txt'],
            ['https://example.com/a+b.txt', 'a+b.txt'],
            ['https://example.com/R%C3%A9sum%C3%A9.txt', 'Résumé.txt'],
            ['https://example.com/..%2F..%2Fdata.txt', 'data.txt'],
            ['https://example.com/..%5Cdata.txt', 'data.txt'],
        ];

        return $provider;
    }

    public function testDecodingUrlRequiresNameToNotContainNullBytes(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIs('The name cannot contain NULL bytes.');

        (void) new DataDecoder($this->createStub(Filesystem::class))->decode('https://example.com/a%00b.txt');
    }

    public function testDecodingUrlThatIsNotValidUriGeneratesName(): void
    {
        $file = new DataDecoder($this->createUrlFilesystem())->decode('https://example.com/a|b.txt', FileType::Other);

        $this->assertTrue(Uuid::isValid($file->getName()));
    }

    public function testDecodingDataCanOverrideSetType(): void
    {
        $file = new DataDecoder()->decode('data:text/plain,Hello%2C%20world%21', 'text/markdown', 'Hello_World.md');

        $this->assertSame(FileType::Markdown, $file->getType());
    }

    public function testDecodingFileWithoutNameUsesFileName(): void
    {
        $name = sprintf('%s.txt', __FUNCTION__);
        $path = Path::join(sys_get_temp_dir(), $name);

        $fs = new Filesystem();
        $fs->dumpFile($path, __FUNCTION__);

        $file = new DataDecoder()->decode($path);
        $this->assertEquals($name, $file->getName());

        $fs->remove($path);
    }

    /**
     * @param non-empty-string $data
     * @param non-negative-int $size
     * @param non-empty-string $mimeType
     */
    #[DataProvider('providerDataAndMetadata')]
    public function testDecodingData(
        string $data,
        int $size,
        string $mimeType,
    ): void {
        $file = new DataDecoder()->decode($data);

        $this->assertFileExists($file->getPath());
        $this->assertEquals($size, $file->getSize());
        $this->assertEquals($mimeType, $file->getMimeType());
    }

    /**
     * @return non-empty-list<
     *   array{
     *     non-empty-string,
     *     non-negative-int,
     *     non-empty-lowercase-string,
     *   },
     * >
     */
    public static function providerDataAndMetadata(): array
    {
        $provider = [
            ['data:,Test', 4, 'text/plain'],
            ['data:text/plain,Test', 4, 'text/plain'],
            ['data:text/plain;charset=US-ASCII,Hello%20world', 11, 'text/plain'],
            ['data:;base64,SGVsbG8sIHdvcmxkIQ==', 13, 'text/plain'],
            ['data:text/plain;base64,SGVsbG8sIHdvcmxkIQ==', 13, 'text/plain'],
            ['data:application/json,%7B%22id%22%3A10%7D', 9, 'application/json'],
            ['data:application/json;base64,eyJpZCI6MTB9', 9, 'application/json'],

            // 1x1 Transparent GIF
            ['data:image/gif;base64,R0lGODdhAQABAIAAAAAAAAAAACH5BAEAAAAALAAAAAABAAEAAAICRAEAOw==', 43, 'image/gif'],

            // @see https://stackoverflow.com/questions/17279712/what-is-the-smallest-possible-valid-pdf#comment59467299_17280876
            ['data:application/pdf;base64,JVBERi0xLg10cmFpbGVyPDwvUm9vdDw8L1BhZ2VzPDwvS2lkc1s8PC9NZWRpYUJveFswIDAgMyAzXT4+XT4+Pj4+Pg==', 67, 'application/pdf'],
        ];

        return $provider;
    }

    /**
     * @param non-empty-string $data
     * @param non-negative-int $size
     * @param non-empty-string $mimeType
     */
    #[DataProvider('providerFileAndMetadata')]
    public function testDecodingFile(
        string $data,
        int $size,
        string $mimeType,
    ): void {
        $file = new DataDecoder()->decode($data);

        $this->assertFileExists($file->getPath());
        $this->assertEquals($size, $file->getSize());
        $this->assertEquals($mimeType, $file->getMimeType());
    }

    /**
     * @return non-empty-list<
     *   array{
     *     non-empty-string,
     *     non-negative-int,
     *     non-empty-lowercase-string,
     *   },
     * >
     */
    public static function providerFileAndMetadata(): array
    {
        $provider = [
            [__DIR__.'/../../data/files/github-links.pdf', 36916, 'application/pdf'],
            [__DIR__.'/../../data/files/php-logo.png', 10289, 'image/png'],
            [__DIR__.'/../../data/files/sample-email.txt', 86, 'text/plain'],
            [__DIR__.'/../../data/files/github-links.docx', 6657, 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'],
        ];

        return $provider;
    }

    public function testDecodingBase64DataWithUnknownMimeTypeCreatesOtherType(): void
    {
        $file = new DataDecoder()->decodeBase64('SGVsbG8sIHdvcmxkIQ==', 'invalid_mime_type');

        $this->assertFileExists($file->getPath());
        $this->assertEquals(13, $file->getSize());
        $this->assertSame(FileType::Other, $file->getType());
    }

    public function testDecodingBase64DataRemovesMimeTypeParameters(): void
    {
        $file = new DataDecoder()->decodeBase64('SGVsbG8sIHdvcmxkIQ==', 'Text/Plain; charset=UTF-8, foo');

        $this->assertFileExists($file->getPath());
        $this->assertEquals(13, $file->getSize());
        $this->assertSame(FileType::Txt, $file->getType());
    }

    /**
     * @param non-empty-string $data
     * @param non-negative-int $size
     * @param non-empty-string $mimeType
     */
    #[DataProvider('providerBase64DataAndMetadata')]
    public function testDecodingBase64Data(
        string $data,
        int $size,
        string $mimeType,
    ): void {
        $file = new DataDecoder()->decodeBase64($data, $mimeType);

        $this->assertFileExists($file->getPath());
        $this->assertEquals($size, $file->getSize());
        $this->assertEquals($mimeType, $file->getMimeType());
    }

    /**
     * @return non-empty-list<
     *   array{
     *     non-empty-string,
     *     non-negative-int,
     *     non-empty-lowercase-string,
     *   },
     * >
     */
    public static function providerBase64DataAndMetadata(): array
    {
        $provider = [
            ['eyJpZCI6MTB9', 9, 'application/json'],
            ['SGVsbG8sIHdvcmxkIQ==', 13, 'text/plain'],
            ['R0lGODdhAQABAIAAAAAAAAAAACH5BAEAAAAALAAAAAABAAEAAAICRAEAOw==', 43, 'image/gif'],
            ['iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAAC0lEQVQImWNgAAIAAAUAAWJVMogAAAAASUVORK5CYII=', 68, 'image/png'],
        ];

        return $provider;
    }

    public function testDecodingTextDataRequiresTextType(): void
    {
        $types = FileType::cases();

        while (true) {
            $type = $types[array_rand($types, 1)];

            if (!$type->isText()) {
                break;
            }
        }

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIsOrContains('The type "'.$type->getName().'" is not text.');

        (void) new DataDecoder()->decodeText('Hello, world!', $type);
    }

    public function testDecodingTextDataGeneratesNameIfNameIsEmpty(): void
    {
        $this->assertNotEmpty(new DataDecoder()->decodeText('Hello, world!', name: '')->getName());
    }

    public function testDecodingTextDataDoesNotChangeExtensionOfName(): void
    {
        $file = new DataDecoder()->decodeText('Hello, world!', name: 'example.test');

        $this->assertEquals('example.test', $file->getName());
        $this->assertTrue(Uuid::isValid(basename($file->getPath(), '.txt')));
    }

    public function testDecodingTextData(): void
    {
        $file = new DataDecoder()->decodeText('Hello, world!', name: 'HelloWorld.txt');

        $this->assertFileExists($file->getPath());
        $this->assertEquals('Hello, world!', $file->read());
        $this->assertEquals('HelloWorld.txt', $file->getName());
    }

    public function testDecodingTextDataWithTypeOtherThanTxt(): void
    {
        $types = FileType::cases();

        while (true) {
            $type = $types[array_rand($types, 1)];

            if ($type->isTxt()) {
                continue;
            }

            if ($type->isText()) {
                break;
            }
        }

        $file = new DataDecoder()->decodeText('Hello, world!', $type, 'HelloWorld');

        $this->assertFileExists($file->getPath());
        $this->assertNotNull($type->getExtension());
        $this->assertEquals('HelloWorld', $file->getName());
        $this->assertStringEndsWith($type->getExtension(), $file->getPath());
    }

    /**
     * @param non-empty-string $name
     */
    #[DataProvider('providerMarkdownName')]
    public function testFromMarkdownDoesNotChangeExtensionOfName(string $name): void
    {
        $file = new DataDecoder()->fromMarkdown('# Example', name: $name);

        $this->assertEquals($name, $file->getName());
        $this->assertTrue(Uuid::isValid(basename($file->getPath(), '.md')));
    }

    /**
     * @return non-empty-list<array{non-empty-string}>
     */
    public static function providerMarkdownName(): array
    {
        $provider = [
            ['example'],
            ['example.txt'],
            ['example.MD'],
        ];

        return $provider;
    }

    private function createUrlFilesystem(): Filesystem
    {
        $filesystem = $this->createMock(Filesystem::class);
        $filesystem
            ->expects($this->once())
            ->method('copy')
            ->willReturnCallback(
                static function (
                    string $originFile,
                    string $targetFile,
                ): void {
                    new Filesystem()->dumpFile($targetFile, 'Hello, world!');
                },
            );

        $filesystem
            ->method('rename')
            ->willReturnCallback(
                static function (
                    string $origin,
                    string $target,
                ): void {
                    new Filesystem()->rename($origin, $target);
                },
            );

        return $filesystem;
    }
}
