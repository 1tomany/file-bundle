<?php

namespace OneToMany\FileBundle\Tests\Storage\Bridge\Mock;

use OneToMany\FileBundle\DataUri\DataDecoder;
use OneToMany\FileBundle\Exception\InvalidArgumentException;
use OneToMany\FileBundle\Exception\RuntimeException;
use OneToMany\FileBundle\Storage\Bridge\Mock\FileClient;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[Group('UnitTests')]
#[Group('StorageTests')]
final class FileClientTest extends TestCase
{
    private const string PATH = __DIR__.'/../../../../data/files/ao-smith-label.jpeg';

    #[DataProvider('providerCustomUrlKeyAndUrl')]
    public function testUploadingFileGeneratesUrl(
        ?string $customUrl,
        string $key,
        string $url,
    ): void {
        $this->assertEquals($url, new FileClient('mock-bucket', $customUrl)->upload(self::PATH, $key)->getUrl());
    }

    /**
     * @return list<array{?string, non-empty-string, non-empty-string}>
     */
    public static function providerCustomUrlKeyAndUrl(): array
    {
        $provider = [
            [null, 'file.jpeg', 'https://mock-storage.service/mock-bucket/file.jpeg'],
            ['', 'file.jpeg', 'https://mock-storage.service/mock-bucket/file.jpeg'],
            [null, 'ab/12/file.jpeg', 'https://mock-storage.service/mock-bucket/ab/12/file.jpeg'],
            [null, '/ab/file.jpeg', 'https://mock-storage.service/mock-bucket/ab/file.jpeg'],
            ['https://custom-url.example', 'file.jpeg', 'https://custom-url.example/file.jpeg'],
            ['https://custom-url.example/', 'file.jpeg', 'https://custom-url.example/file.jpeg'],
            ['https://custom-url.example//', 'file.jpeg', 'https://custom-url.example/file.jpeg'],
            ['https://custom-url.example/', 'ab/12/file.jpeg', 'https://custom-url.example/ab/12/file.jpeg'],
            ['https://custom-url.example/', '/ab/file.jpeg', 'https://custom-url.example/ab/file.jpeg'],
        ];

        return $provider;
    }

    public function testUploadingTemporaryFile(): void
    {
        $file = new DataDecoder()->decode(self::PATH);

        $this->assertEquals('https://mock-storage.service/mock-bucket/label.jpeg', new FileClient('mock-bucket')->upload($file, 'label.jpeg')->getUrl());
    }

    public function testUploadingTemporaryFileRequiresFileToExist(): void
    {
        $file = new DataDecoder()->decode(self::PATH);
        $file->delete();

        $this->expectException(InvalidArgumentException::class);

        new FileClient('mock-bucket')->upload($file, 'label.jpeg');
    }

    #[DataProvider('providerInvalidPath')]
    public function testUploadingFileRequiresReadableFile(string $path): void
    {
        $this->expectException(InvalidArgumentException::class);

        new FileClient('mock-bucket')->upload($path, 'label.jpeg');
    }

    /**
     * @return list<array{string}>
     */
    public static function providerInvalidPath(): array
    {
        $provider = [
            [''],
            [' '],
            [__DIR__],
            [__DIR__.'/missing.jpeg'],
        ];

        return $provider;
    }

    #[DataProvider('providerEmptyKey')]
    public function testUploadingFileRequiresNonEmptyKey(string $key): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIs('The key cannot be empty.');

        new FileClient('mock-bucket')->upload(self::PATH, $key);
    }

    #[DataProvider('providerEmptyKey')]
    public function testDeletingFileRequiresNonEmptyKey(string $key): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIs('The key cannot be empty.');

        new FileClient('mock-bucket')->delete($key);
    }

    /**
     * @return list<array{string}>
     */
    public static function providerEmptyKey(): array
    {
        return [
            [''],
            [' '],
            ['/'],
        ];
    }

    public function testDownloadingFileIsNotImplemented(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessageIs('Not implemented!');

        (void) new FileClient('mock-bucket')->download('label.jpeg');
    }

    public function testDeletingFile(): void
    {
        $this->assertEquals('label.jpeg', new FileClient('mock-bucket')->delete('/label.jpeg')->getKey());
    }

    #[DataProvider('providerLifetimeAndUrl')]
    public function testSigningUrlIgnoresCustomUrl(
        ?int $lifetime,
        string $url,
    ): void {
        $this->assertEquals($url, new FileClient('mock-bucket', 'https://custom-url.example', 900)->signUrl('/ab/file.jpeg', $lifetime)->getUrl());
    }

    /**
     * @return list<array{?int, non-empty-string}>
     */
    public static function providerLifetimeAndUrl(): array
    {
        return [
            [null, 'https://mock-storage.service/mock-bucket/ab/file.jpeg?lifetime=900'],
            [60, 'https://mock-storage.service/mock-bucket/ab/file.jpeg?lifetime=60'],
        ];
    }

    #[DataProvider('providerEmptyKey')]
    public function testSigningUrlRequiresNonEmptyKey(string $key): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIs('The key cannot be empty.');

        new FileClient('mock-bucket')->signUrl($key);
    }

    #[DataProvider('providerInvalidLifetime')]
    public function testSigningUrlRequiresValidLifetime(int $lifetime): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIsOrContains('The lifetime must be between');

        new FileClient('mock-bucket')->signUrl('label.jpeg', $lifetime);
    }

    /**
     * @return list<array{int}>
     */
    public static function providerInvalidLifetime(): array
    {
        return [
            [0],
            [604801],
        ];
    }
}
