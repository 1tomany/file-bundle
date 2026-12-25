<?php

namespace OneToMany\FileBundle\Tests\Storage\Bridge\Amazon;

use OneToMany\FileBundle\Exception\InvalidArgumentException;
use OneToMany\FileBundle\Exception\RuntimeException;
use OneToMany\FileBundle\Storage\Bridge\Amazon\S3Client;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

use function filesize;
use function strlen;

#[Group('UnitTests')]
#[Group('StorageTests')]
final class S3ClientTest extends TestCase
{
    private const string PATH = __DIR__.'/../../../../data/files/ao-smith-label.jpeg';

    #[DataProvider('providerInvalidEndpoint')]
    public function testEndpointMustBeUrl(
        string $endpoint,
        string $exceptionMessage,
    ): void {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIsOrContains($exceptionMessage);

        new S3Client('us-east-1', 'key', 'secret', endpoint: $endpoint);
    }

    /**
     * @return list<array{non-empty-string, non-empty-string}>
     */
    public static function providerInvalidEndpoint(): array
    {
        return [
            ['s3.example.com', 'The endpoint "s3.example.com" must have a host.'],
            ['ftp://s3.example.com', 'The endpoint "ftp://s3.example.com" must use "http" or "https" as the scheme.'],
            ['https://', 'The endpoint "https://" must have a host.'],
            ['https://s3 example.com', 'The endpoint "https://s3 example.com" must be a valid URL.'],
            ['https://s3.example.com:65536', 'The endpoint "https://s3.example.com:65536" must use a valid port number.'],
        ];
    }

    /**
     * The expected URLs are from version 3.415.6 of the AWS SDK.
     */
    #[DataProvider('providerEndpointAndUrl')]
    public function testGeneratingObjectUrl(
        string $region,
        ?string $endpoint,
        bool $usePathStyleEndpoint,
        string $bucket,
        string $url,
    ): void {
        $client = new S3Client($region, 'key', 'secret', endpoint: $endpoint, usePathStyleEndpoint: $usePathStyleEndpoint);

        $this->assertEquals($url, $client->getObjectUrl($bucket, "a b/ü+(1)~'x'.jpeg"));
    }

    /**
     * @return list<
     *   array{
     *     non-empty-string,
     *     ?non-empty-string,
     *     bool,
     *     non-empty-string,
     *     non-empty-string,
     *   },
     * >
     */
    public static function providerEndpointAndUrl(): array
    {
        $key = 'a%20b/%C3%BC%2B%281%29~%27x%27.jpeg';

        $provider = [
            ['us-east-1', null, false, 'my-bucket', "https://my-bucket.s3.amazonaws.com/{$key}"],
            ['eu-west-1', null, false, 'my-bucket', "https://my-bucket.s3.eu-west-1.amazonaws.com/{$key}"],
            ['eu-west-1', null, true, 'my-bucket', "https://s3.eu-west-1.amazonaws.com/my-bucket/{$key}"],
            ['eu-west-1', null, false, 'my.dotted.bucket', "https://s3.eu-west-1.amazonaws.com/my.dotted.bucket/{$key}"],
            ['eu-west-1', null, false, 'my_bucket', "https://s3.eu-west-1.amazonaws.com/my_bucket/{$key}"],
            ['auto', 'https://abc.r2.cloudflarestorage.com', false, 'my-bucket', "https://my-bucket.abc.r2.cloudflarestorage.com/{$key}"],
            ['auto', 'https://abc.r2.cloudflarestorage.com/', true, 'my-bucket', "https://abc.r2.cloudflarestorage.com/my-bucket/{$key}"],
            ['us-east-1', 'http://127.0.0.1:9000', false, 'my-bucket', "http://127.0.0.1:9000/my-bucket/{$key}"],
            ['us-east-1', 'http://[::1]:9000', false, 'my-bucket', "http://[::1]:9000/my-bucket/{$key}"],
            ['us-east-1', 'http://localhost:9000', false, 'my-bucket', "http://my-bucket.localhost:9000/{$key}"],
            ['us-east-1', 'http://localhost:9000', true, 'my-bucket', "http://localhost:9000/my-bucket/{$key}"],
            ['us-east-1', 'https://example.supabase.co/storage/v1/s3', true, 'my-bucket', "https://example.supabase.co/storage/v1/s3/my-bucket/{$key}"],
            ['us-east-1', 'https://example.supabase.co/storage/v1/s3', false, 'my-bucket', "https://my-bucket.example.supabase.co/storage/v1/s3/{$key}"],
        ];

        return $provider;
    }

    public function testRequestsAreRetriedWithEntireBody(): void
    {
        $sizes = [];

        $responses = [
            [
                'http_code' => 503,
                'response_headers' => [
                    'retry-after' => '0',
                ],
            ],
            [
                'http_code' => 200,
            ],
        ];

        $httpClient = new MockHttpClient(
            static function (
                string $method,
                string $url,
                array $options,
            ) use (
                &$sizes,
                &$responses,
            ): MockResponse {
                self::assertIsResource($options['body']);
                $sizes[] = strlen((string) stream_get_contents($options['body']));

                return new MockResponse('', array_shift($responses) ?? []);
            },
        );

        new S3Client('us-east-1', 'key', 'secret', httpClient: $httpClient)->putObject('my-bucket', 'label.jpeg', self::PATH, 'image/jpeg', 'private');

        $this->assertSame([filesize(self::PATH), filesize(self::PATH)], $sizes);
    }

    public function testRequestsAreNotRetriedWhenRetriesIsZero(): void
    {
        $httpClient = new MockHttpClient([
            new MockResponse('', ['http_code' => 503]),
            new MockResponse('', ['http_code' => 204]),
        ]);

        try {
            new S3Client('us-east-1', 'key', 'secret', retries: 0, httpClient: $httpClient)->deleteObject('my-bucket', 'label.jpeg');
            $this->fail('The request should have failed.');
        } catch (RuntimeException $e) {
            $this->assertStringEndsWith('failed with the status code 503.', $e->getMessage());
        }

        $this->assertEquals(1, $httpClient->getRequestsCount());
    }

    public function testRequestsUseTimeouts(): void
    {
        $response = new MockResponse('', ['http_code' => 204]);

        new S3Client('us-east-1', 'key', 'secret', connectTimeout: 2.5, timeout: 10.0, httpClient: new MockHttpClient($response))->deleteObject('my-bucket', 'label.jpeg');

        $this->assertEquals(2.5, $response->getRequestOptions()['max_connect_duration']);
        $this->assertEquals(10.0, $response->getRequestOptions()['max_duration']);
    }

    public function testRequestsDoNotFollowRedirects(): void
    {
        $httpClient = new MockHttpClient([
            new MockResponse('', [
                'http_code' => 307,
                'response_headers' => [
                    'location' => 'https://example.com',
                ],
            ]),
            new MockResponse('', [
                'http_code' => 204,
            ]),
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessageIsOrContains('failed with the status code 307.');

        new S3Client('us-east-1', 'key', 'secret', httpClient: $httpClient)->deleteObject('my-bucket', 'label.jpeg');
    }

    public function testRequestErrorsIncludeCodeAndMessage(): void
    {
        $response = new MockResponse('<?xml version="1.0" encoding="UTF-8"?><Error><Code>NoSuchBucket</Code><Message>The specified bucket does not exist.</Message></Error>', [
            'http_code' => 404,
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessageIs('The request to "https://my-bucket.s3.amazonaws.com/label.jpeg" failed with the status code 404 and error "NoSuchBucket": The specified bucket does not exist.');

        new S3Client('us-east-1', 'key', 'secret', httpClient: new MockHttpClient($response))->deleteObject('my-bucket', 'label.jpeg');
    }
}
