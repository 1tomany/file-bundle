<?php

namespace OneToMany\FileBundle\Tests\Storage\Bridge\Amazon;

use OneToMany\FileBundle\DataUri\Contract\Enum\FileType;
use OneToMany\FileBundle\DataUri\DataDecoder;
use OneToMany\FileBundle\Exception\InvalidArgumentException;
use OneToMany\FileBundle\Exception\RuntimeException;
use OneToMany\FileBundle\Storage\Bridge\Amazon\FileClient;
use OneToMany\FileBundle\Storage\Bridge\Amazon\S3Client;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Uri\Rfc3986\Uri;

use function basename;
use function dirname;
use function file_exists;
use function fileperms;
use function filesize;
use function glob;
use function hash_file;
use function parse_str;
use function pathinfo;
use function realpath;
use function sys_get_temp_dir;
use function unlink;

use const PATHINFO_EXTENSION;

#[Group('UnitTests')]
#[Group('StorageTests')]
final class FileClientTest extends TestCase
{
    private MockResponse $response;

    /** @var list<string> */
    private array $paths = [];

    private const string PATH = __DIR__.'/../../../../data/files/ao-smith-label.jpeg';

    protected function setUp(): void
    {
        $this->response = new MockResponse();
    }

    protected function tearDown(): void
    {
        foreach ($this->paths as $path) {
            if (file_exists($path)) {
                unlink($path);
            }
        }
    }

    public function testUploadingFileIsPublicByDefault(): void
    {
        $response = $this->createClient()->upload(self::PATH, 'ab/label.jpeg');

        $this->assertEquals('https://test-bucket.s3.amazonaws.com/ab/label.jpeg', $response->getUrl());
        $this->assertEquals('PUT', $this->response->getRequestMethod());
        $this->assertEquals('https://test-bucket.s3.amazonaws.com/ab/label.jpeg', $this->response->getRequestUrl());
        $this->assertEquals('public-read', $this->getRequestHeader('x-amz-acl'));
    }

    public function testUploadingFileReturnsKey(): void
    {
        $response = $this->createClient('https://custom-url.example/')->upload(self::PATH, '/ab/Plan #2?.jpeg');

        $this->assertEquals('ab/Plan #2?.jpeg', $response->getKey());
        $this->assertEquals('https://custom-url.example/ab/Plan%20%232%3F.jpeg', $response->getUrl());
    }

    public function testUploadingPublicFile(): void
    {
        $this->createClient()->uploadPublic(self::PATH, 'label.jpeg', 'image/jpeg');

        $this->assertEquals('public-read', $this->getRequestHeader('x-amz-acl'));
    }

    public function testUploadingPrivateFile(): void
    {
        $this->createClient()->uploadPrivate(self::PATH, 'label.jpeg', 'image/jpeg');

        $this->assertEquals('private', $this->getRequestHeader('x-amz-acl'));
    }

    public function testUploadingFileSignsContents(): void
    {
        $this->createClient()->upload(self::PATH, 'label.jpeg');

        $this->assertEquals((string) filesize(self::PATH), $this->getRequestHeader('content-length'));
        $this->assertEquals(hash_file('sha256', self::PATH), $this->getRequestHeader('x-amz-content-sha256'));
        $this->assertStringContainsString('SignedHeaders=content-type;host;x-amz-acl;x-amz-content-sha256;x-amz-date,', $this->getRequestHeader('authorization'));
    }

    #[DataProvider('providerMimeTypeAndContentType')]
    public function testUploadingFileSetsContentType(
        ?string $mimeType,
        string $contentType,
    ): void {
        $this->createClient()->upload(self::PATH, 'label.jpeg', $mimeType);

        $this->assertEquals($contentType, $this->getRequestHeader('content-type'));
    }

    /**
     * @return list<array{?string, non-empty-string}>
     */
    public static function providerMimeTypeAndContentType(): array
    {
        $provider = [
            [null, 'image/jpeg'],
            ['', 'image/jpeg'],
            ['image/webp', 'image/webp'],
            [' IMAGE/WEBP ', 'image/webp'],
        ];

        return $provider;
    }

    public function testUploadingFileGuessesContentTypeFromContents(): void
    {
        $path = $this->paths[] = (string) tempnam(sys_get_temp_dir(), 'storage_');
        copy(self::PATH, $path);

        $this->createClient()->upload($path, 'label.txt');

        $this->assertEquals('image/jpeg', $this->getRequestHeader('content-type'));
    }

    #[DataProvider('providerTypeMimeTypeAndContentType')]
    public function testUploadingTemporaryFileSetsContentType(
        FileType $type,
        ?string $mimeType,
        string $contentType,
    ): void {
        $file = new DataDecoder()->decode(self::PATH, $type);

        $this->createClient()->upload($file, 'label', $mimeType);

        $this->assertEquals($contentType, $this->getRequestHeader('content-type'));
    }

    /**
     * @return list<array{FileType, ?string, non-empty-string}>
     */
    public static function providerTypeMimeTypeAndContentType(): array
    {
        $provider = [
            [FileType::Csv, null, 'text/csv'],
            [FileType::Markdown, '', 'text/markdown'],
            [FileType::Csv, 'image/webp', 'image/webp'],
            [FileType::Other, null, 'image/jpeg'],
        ];

        return $provider;
    }

    public function testUploadingFileWithCustomUrl(): void
    {
        $response = $this->createClient('https://custom-url.example/')->upload(self::PATH, 'label.jpeg');

        $this->assertEquals('https://custom-url.example/label.jpeg', $response->getUrl());
    }

    public function testUploadingFileWrapsExceptions(): void
    {
        $this->response = new MockResponse('', ['error' => 'Failed!']);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessageIsOrContains('to "label.jpeg" failed.');

        $this->createClient()->upload(self::PATH, 'label.jpeg');
    }

    #[DataProvider('providerKeyAndExtension')]
    public function testDownloadingFile(
        string $key,
        string $extension,
    ): void {
        $this->response = new MockResponse('contents');

        $file = $this->createClient()->download($key);

        $this->assertEquals('contents', $file->read());
        $this->assertEquals(basename($key), $file->getName());
        $this->assertEquals(8, $file->getSize());
        $this->assertEquals(FileType::Txt, $file->getType());
        $this->assertEquals($extension, pathinfo($file->getPath(), PATHINFO_EXTENSION));
        $this->assertEquals('GET', $this->response->getRequestMethod());
        $this->assertStringEndsWith("/{$key}", $this->response->getRequestUrl());
    }

    /**
     * @return list<array{non-empty-string, string}>
     */
    public static function providerKeyAndExtension(): array
    {
        $provider = [
            ['label', ''],
            ['label.jpeg', 'jpeg'],
            ['ab/label.JPEG', 'jpeg'],
        ];

        return $provider;
    }

    public function testDownloadingFileToLocalDirectory(): void
    {
        $this->response = new MockResponse('contents');

        $directory = dirname(__DIR__, 4).'/var';

        $file = $this->createClient()->download('label.jpeg', $directory);
        $path = $file->getPath();

        $this->assertEquals($directory, dirname($path));
        unset($file);

        $this->assertFileDoesNotExist($path);
        $this->assertDirectoryExists($directory);
    }

    public function testDownloadingFileToRelativeDirectory(): void
    {
        $this->response = new MockResponse('contents');

        $file = $this->createClient()->download('label.jpeg', '.');

        $this->assertEquals(realpath('.'), $file->getBase());
        $this->assertFileExists($file->getPath());
    }

    #[DataProvider('providerLocalDirectory')]
    public function testDownloadedFileIsOnlyAccessibleByOwner(?string $directory): void
    {
        $this->response = new MockResponse('contents');

        $file = $this->createClient()->download('label.jpeg', $directory);

        $this->assertEquals(0600, fileperms($file->getPath()) & 0777);
    }

    /**
     * @return list<array{?non-empty-string}>
     */
    public static function providerLocalDirectory(): array
    {
        return [
            [null],
            [dirname(__DIR__, 4).'/var'],
        ];
    }

    public function testDownloadedFileIsDeletedWhenDestructed(): void
    {
        $this->response = new MockResponse('contents');

        $file = $this->createClient()->download('label.jpeg');

        $path = $file->getPath();
        $base = $file->getBase();

        $this->assertFileExists($path);
        unset($file);

        $this->assertFileDoesNotExist($path);
        $this->assertDirectoryDoesNotExist($base);
    }

    public function testDownloadedFileIsKeptWhenDetached(): void
    {
        $this->response = new MockResponse('contents');

        $path = $this->paths[] = $this->createClient()->download('label.jpeg')->detach()->getPath();

        $this->assertFileExists($path);
    }

    public function testDownloadingEmptyFile(): void
    {
        $file = $this->createClient()->download('label.txt');

        $this->assertEquals('', $file->read());
        $this->assertEquals(0, $file->getSize());
    }

    #[DataProvider('providerInvalidDirectory')]
    public function testDownloadingFileToInvalidDirectoryUsesSystemTempDirectory(?string $directory): void
    {
        $this->response = new MockResponse('contents');

        $file = $this->createClient()->download('label.jpeg', $directory);

        $this->assertEquals(realpath(sys_get_temp_dir().'/1tomany-files'), realpath(dirname($file->getBase())));
    }

    /**
     * @return list<array{?string}>
     */
    public static function providerInvalidDirectory(): array
    {
        return [
            [null],
            [''],
            [__FILE__],
            [__DIR__.'/missing'],
        ];
    }

    public function testDownloadingFileRemovesTemporaryFileOnFailure(): void
    {
        $this->response = new MockResponse((static function (): \Generator {
            yield 'contents';

            throw new \RuntimeException('Failed!');
        })());

        $directory = dirname(__DIR__, 4).'/var';
        $filesBefore = glob($directory.'/*.jpeg');

        try {
            (void) $this->createClient()->download('label.jpeg', $directory);
            $this->fail('The download should have failed.');
        } catch (RuntimeException $e) {
            $this->assertEquals('Downloading the file "label.jpeg" failed.', $e->getMessage());
        }

        $this->assertEquals($filesBefore, glob($directory.'/*.jpeg'));
    }

    public function testDownloadingFileDoesNotDecodeContents(): void
    {
        $this->response = new MockResponse('contents');
        (void) $this->createClient()->download('label.jpeg');

        $this->assertEquals('identity', $this->getRequestHeader('accept-encoding'));
    }

    public function testDownloadingFileWrapsExceptions(): void
    {
        $this->response = new MockResponse('', ['error' => 'Failed!']);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessageIs('Downloading the file "label.jpeg" failed.');

        (void) $this->createClient()->download('label.jpeg');
    }

    public function testDeletingFile(): void
    {
        $this->assertEquals('ab/label.jpeg', $this->createClient()->delete('/ab/label.jpeg')->getKey());
        $this->assertEquals('DELETE', $this->response->getRequestMethod());
        $this->assertStringEndsWith('/ab/label.jpeg', $this->response->getRequestUrl());
    }

    public function testDeletingFileWrapsExceptions(): void
    {
        $this->response = new MockResponse('', ['error' => 'Failed!']);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessageIs('Deleting the file "label.jpeg" failed.');

        $this->createClient()->delete('label.jpeg');
    }

    #[DataProvider('providerLifetimeAndExpires')]
    public function testSigningUrl(
        ?int $lifetime,
        string $expires,
    ): void {
        $url = $this->createClient('https://custom-url.example/')->signUrl('/ab/label.jpeg', $lifetime)->getUrl();
        parse_str((string) new Uri($url)->getRawQuery(), $query);

        $this->assertStringStartsWith('https://test-bucket.s3.amazonaws.com/ab/label.jpeg?', $url);
        $this->assertArrayHasKey('X-Amz-Expires', $query);
        $this->assertEquals($expires, $query['X-Amz-Expires']);
    }

    /**
     * @return list<array{?int, non-empty-string}>
     */
    public static function providerLifetimeAndExpires(): array
    {
        return [
            [null, '900'],
            [1, '1'],
            [604800, '604800'],
        ];
    }

    #[DataProvider('providerInvalidLifetime')]
    public function testSigningUrlRequiresValidLifetime(int $lifetime): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIs("The lifetime must be between 1 and 604800 seconds, {$lifetime} provided.");

        $this->createClient()->signUrl('label.jpeg', $lifetime);
    }

    /**
     * @return list<array{int}>
     */
    public static function providerInvalidLifetime(): array
    {
        return [
            [-1],
            [0],
            [604801],
        ];
    }

    private function createClient(?string $customUrl = null): FileClient
    {
        $s3Client = new S3Client('us-east-1', 'key', 'secret', retries: 0, httpClient: new MockHttpClient($this->response));

        return new FileClient('test-bucket', $customUrl, 900, $s3Client);
    }

    private function getRequestHeader(string $name): string
    {
        $headers = $this->response->getRequestOptions()['headers'];
        $this->assertIsArray($headers);

        foreach ($headers as $header) {
            $this->assertIsString($header);

            if (str_starts_with(strtolower($header), "{$name}: ")) {
                return substr($header, strlen($name) + 2);
            }
        }

        $this->fail("The header \"{$name}\" was not sent.");
    }
}
