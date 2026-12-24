<?php

namespace OneToMany\FileBundle\Tests\Storage\Bridge\Amazon;

use OneToMany\FileBundle\Exception\InvalidArgumentException;
use OneToMany\FileBundle\Storage\Bridge\Amazon\SignatureV4;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

use function hash;

/**
 * The expected signatures are from the examples in the Amazon S3 documentation.
 *
 * @see https://docs.aws.amazon.com/AmazonS3/latest/API/sig-v4-header-based-auth.html
 * @see https://docs.aws.amazon.com/AmazonS3/latest/API/sigv4-query-string-auth.html
 */
#[Group('UnitTests')]
#[Group('StorageTests')]
final class SignatureV4Test extends TestCase
{
    private const string KEY = 'AKIAIOSFODNN7EXAMPLE';
    private const string SECRET = 'wJalrXUtnFEMI/K7MDENG/bPxRfiCYEXAMPLEKEY';

    #[DataProvider('providerEmptyCredentials')]
    public function testSigningRequiresCredentials(
        string $key,
        string $secret,
    ): void {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIs('The key and secret used to sign requests cannot be empty.');

        new SignatureV4('us-east-1', $key, $secret);
    }

    /**
     * @return list<array{string, string}>
     */
    public static function providerEmptyCredentials(): array
    {
        return [
            ['', ''],
            ['key', ''],
            ['', 'secret'],
        ];
    }

    /**
     * @param non-empty-string $url
     * @param array<non-empty-lowercase-string, string> $headers
     */
    #[DataProvider('providerRequestAndAuthorization')]
    public function testSigningHeaders(
        string $method,
        string $url,
        array $headers,
        string $payload,
        string $authorization,
    ): void {
        $headers = $this->createSignature()->signHeaders($method, $url, $headers, hash('sha256', $payload), $this->createDate());

        $this->assertEquals('20130524T000000Z', $headers['x-amz-date']);
        $this->assertEquals(hash('sha256', $payload), $headers['x-amz-content-sha256']);
        $this->assertEquals($authorization, $headers['authorization']);
    }

    /**
     * @return list<
     *   array{
     *     non-empty-string,
     *     non-empty-string,
     *     array<non-empty-lowercase-string, string>,
     *     string,
     *     non-empty-string,
     *   },
     * >
     */
    public static function providerRequestAndAuthorization(): array
    {
        $provider = [
            [
                'GET',
                'https://examplebucket.s3.amazonaws.com/test.txt',
                ['range' => 'bytes=0-9'],
                '',
                'AWS4-HMAC-SHA256 Credential=AKIAIOSFODNN7EXAMPLE/20130524/us-east-1/s3/aws4_request,SignedHeaders=host;range;x-amz-content-sha256;x-amz-date,Signature=f0e8bdb87c964420e857bd35b5d6ed310bd44f0170aba48dd91039c6036bdb41',
            ],
            [
                'PUT',
                'https://examplebucket.s3.amazonaws.com/test%24file.text',
                ['date' => 'Fri, 24 May 2013 00:00:00 GMT', 'x-amz-storage-class' => 'REDUCED_REDUNDANCY'],
                'Welcome to Amazon S3.',
                'AWS4-HMAC-SHA256 Credential=AKIAIOSFODNN7EXAMPLE/20130524/us-east-1/s3/aws4_request,SignedHeaders=date;host;x-amz-content-sha256;x-amz-date;x-amz-storage-class,Signature=98ad721746da40c64f1a55b78f14c238d841ea1380cd77a1b5971af0ece108bd',
            ],
        ];

        return $provider;
    }

    public function testSigningHeadersWithToken(): void
    {
        $headers = $this->createSignature('token')->signHeaders('GET', 'https://examplebucket.s3.amazonaws.com/test.txt', [], '');

        $this->assertEquals('token', $headers['x-amz-security-token']);
        $this->assertStringContainsString('SignedHeaders=host;x-amz-content-sha256;x-amz-date;x-amz-security-token,', $headers['authorization']);
    }

    public function testSigningHeadersIgnoresConsecutiveSpaces(): void
    {
        $authorizations = [];

        foreach (['text/plain; charset=utf-8', ' text/plain;   charset=utf-8 '] as $contentType) {
            $authorizations[] = $this->createSignature()->signHeaders('PUT', 'https://examplebucket.s3.amazonaws.com/test.txt', ['content-type' => $contentType], '', $this->createDate())['authorization'];
        }

        $this->assertEquals($authorizations[0], $authorizations[1]);
    }

    public function testSigningUrl(): void
    {
        $url = $this->createSignature()->signUrl('https://examplebucket.s3.amazonaws.com/test.txt', 86400, $this->createDate());

        $this->assertEquals('https://examplebucket.s3.amazonaws.com/test.txt?X-Amz-Algorithm=AWS4-HMAC-SHA256&X-Amz-Credential=AKIAIOSFODNN7EXAMPLE%2F20130524%2Fus-east-1%2Fs3%2Faws4_request&X-Amz-Date=20130524T000000Z&X-Amz-Expires=86400&X-Amz-SignedHeaders=host&X-Amz-Signature=aeeed9bbccd4d02ee5c0109b86d86835f995330da4c265957d157751f604d404', $url);
    }

    public function testSigningUrlWithToken(): void
    {
        $url = $this->createSignature('to/ken')->signUrl('https://examplebucket.s3.amazonaws.com/test.txt', 86400);

        $this->assertStringContainsString('&X-Amz-Expires=86400&X-Amz-Security-Token=to%2Fken&X-Amz-SignedHeaders=host&', $url);
    }

    public function testSigningUrlIgnoresDefaultPort(): void
    {
        $url1 = $this->createSignature()->signUrl('https://examplebucket.s3.amazonaws.com/test.txt', 86400, $this->createDate());
        $url2 = $this->createSignature()->signUrl('https://examplebucket.s3.amazonaws.com:443/test.txt', 86400, $this->createDate());
        $url3 = $this->createSignature()->signUrl('https://examplebucket.s3.amazonaws.com:8443/test.txt', 86400, $this->createDate());

        $this->assertStringEndsWith('&X-Amz-Signature=aeeed9bbccd4d02ee5c0109b86d86835f995330da4c265957d157751f604d404', $url1);
        $this->assertStringEndsWith('&X-Amz-Signature=aeeed9bbccd4d02ee5c0109b86d86835f995330da4c265957d157751f604d404', $url2);
        $this->assertStringEndsNotWith('&X-Amz-Signature=aeeed9bbccd4d02ee5c0109b86d86835f995330da4c265957d157751f604d404', $url3);
    }

    public function testSigningUrlDoesNotNormalizePath(): void
    {
        $url1 = $this->createSignature()->signUrl('https://examplebucket.s3.amazonaws.com/test.txt', 86400, $this->createDate());
        $url2 = $this->createSignature()->signUrl('https://examplebucket.s3.amazonaws.com/ab/../test.txt', 86400, $this->createDate());

        $this->assertStringEndsWith('&X-Amz-Signature=aeeed9bbccd4d02ee5c0109b86d86835f995330da4c265957d157751f604d404', $url1);
        $this->assertStringEndsNotWith('&X-Amz-Signature=aeeed9bbccd4d02ee5c0109b86d86835f995330da4c265957d157751f604d404', $url2);
    }

    public function testSigningRequiresValidUrl(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIs('The URL "https://example bucket.com/test.txt" is not valid.');

        $this->createSignature()->signUrl('https://example bucket.com/test.txt', 86400);
    }

    private function createSignature(string $token = ''): SignatureV4
    {
        return new SignatureV4('us-east-1', self::KEY, self::SECRET, $token);
    }

    private function createDate(): \DateTimeImmutable
    {
        // Midnight in UTC, to verify the date is converted
        return new \DateTimeImmutable('2013-05-23T19:00:00-05:00');
    }
}
