<?php

namespace OneToMany\FileBundle\Storage\Bridge\Amazon;

use OneToMany\FileBundle\Exception\InvalidArgumentException;
use OneToMany\FileBundle\Exception\RuntimeException;
use Symfony\Component\Filesystem\Exception\ExceptionInterface as FilesystemExceptionInterface;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpClient\HttpClient;
use Symfony\Component\HttpClient\RetryableHttpClient;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface as HttpClientExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\HttpClient\ResponseInterface;
use Uri\InvalidUriException;
use Uri\Rfc3986\Uri;

use function array_map;
use function explode;
use function filter_var;
use function fopen;
use function fstat;
use function hash;
use function hash_file;
use function implode;
use function in_array;
use function rawurlencode;
use function rtrim;
use function simplexml_load_string;
use function sprintf;
use function str_contains;
use function strtolower;
use function trim;

use const FILTER_FLAG_HOSTNAME;
use const FILTER_VALIDATE_DOMAIN;
use const FILTER_VALIDATE_IP;

final readonly class S3Client
{
    private SignatureV4 $signature;
    private HttpClientInterface $httpClient;

    /**
     * @var array<non-empty-string, int|float>
     */
    private array $options;

    /**
     * @var 'http'|'https'
     */
    private string $scheme;

    /**
     * @var non-empty-string
     */
    private string $host;
    private string $path;
    private bool $usePathStyleEndpoint;

    private const int UPLOAD_TIMEOUT = 86400;

    /**
     * @throws InvalidArgumentException when the key or secret is empty
     * @throws InvalidArgumentException when the endpoint is not a valid URL
     */
    public function __construct(
        string $region,
        ?string $key,
        #[\SensitiveParameter]
        ?string $secret,
        #[\SensitiveParameter]
        ?string $token = null,
        ?string $endpoint = null,
        bool $usePathStyleEndpoint = false,
        int $retries = 3,
        ?float $connectTimeout = null,
        ?float $timeout = null,
        ?HttpClientInterface $httpClient = null,
    ) {
        $this->signature = new SignatureV4($region, (string) $key, (string) $secret, (string) $token);

        if ('' === $endpoint = trim((string) $endpoint)) {
            $endpoint = 'us-east-1' === $region ? 'https://s3.amazonaws.com' : "https://s3.{$region}.amazonaws.com";
        }

        try {
            $uri = new Uri($endpoint);
        } catch (InvalidUriException $e) {
            throw new InvalidArgumentException(sprintf('The endpoint "%s" must be a valid URL.', $endpoint), previous: $e);
        }

        $host = $uri->getHost();

        if (null === $host || '' === $host) {
            throw new InvalidArgumentException(sprintf('The endpoint "%s" must have a host.', $endpoint));
        }

        $port = $uri->getPort();

        if (null !== $port && $port > 65535) {
            throw new InvalidArgumentException(sprintf('The endpoint "%s" must use a valid port number.', $endpoint));
        }

        $scheme = $uri->getScheme();

        if (null === $scheme || !in_array($scheme, ['http', 'https'], true)) {
            throw new InvalidArgumentException(sprintf('The endpoint "%s" must use "http" or "https" as the scheme.', $endpoint));
        }

        $this->scheme = $scheme;
        $this->host = null === $port ? $host : "{$host}:{$port}";
        $this->path = rtrim($uri->getRawPath(), '/');
        $this->usePathStyleEndpoint = $usePathStyleEndpoint || false !== filter_var(trim($host, '[]'), FILTER_VALIDATE_IP);

        if (!$httpClient instanceof HttpClientInterface) {
            $httpClient = HttpClient::create();
        }

        $this->httpClient = new RetryableHttpClient($httpClient, maxRetries: $retries);

        $options = [
            'max_redirects' => 0, // Redirects are not supported because the signature is only valid for the original host
        ];

        if (null !== $connectTimeout && $connectTimeout >= 0.0) {
            $options['max_connect_duration'] = $connectTimeout;
        }

        if (null !== $timeout && $timeout >= 0.0) {
            $options['max_duration'] = $timeout;
        }

        $this->options = $options;
    }

    /**
     * @param non-empty-string $key
     * @param non-empty-string $path
     *
     * @throws RuntimeException when reading the file fails
     * @throws RuntimeException when the request fails
     */
    public function putObject(
        string $bucket,
        string $key,
        string $path,
        string $contentType,
        string $acl,
    ): void {
        $hash = hash_file('sha256', $path);
        $file = fopen($path, 'r');

        if (false === $hash || false === $file || false === $stat = fstat($file)) {
            throw new RuntimeException(sprintf('Reading the file "%s" failed.', $path));
        }

        $headers = [
            'content-type' => $contentType,
            'x-amz-acl' => $acl,
        ];

        $this->request('PUT', $bucket, $key, $headers, $hash, [
            'body' => $file,
            'headers' => [
                'content-length' => (string) $stat['size'], // S3 rejects chunked requests, which are used when the length is unknown
            ],
            'timeout' => self::UPLOAD_TIMEOUT, // The time spent sending the file counts as being idle
        ]);
    }

    /**
     * @param non-empty-string $key
     * @param non-empty-string $path
     *
     * @throws RuntimeException when the request fails
     * @throws RuntimeException when the file cannot be written
     */
    public function getObject(
        string $bucket,
        string $key,
        string $path,
    ): void {
        $response = $this->request('GET', $bucket, $key, options: [
            'buffer' => false,
            'headers' => [
                'accept-encoding' => 'identity', // Prevents objects stored with a content encoding from being decoded
            ],
        ]);

        $filesystem = new Filesystem();

        try {
            foreach ($this->httpClient->stream($response) as $chunk) {
                $filesystem->appendToFile($path, $chunk->getContent());
            }
        } catch (HttpClientExceptionInterface $e) {
            throw new RuntimeException('The response could not be read.', previous: $e);
        } catch (FilesystemExceptionInterface $e) {
            throw new RuntimeException(sprintf('The file "%s" could not be written.', $path), previous: $e);
        }
    }

    /**
     * @param non-empty-string $key
     *
     * @throws RuntimeException when the request fails
     */
    public function deleteObject(
        string $bucket,
        string $key,
    ): void {
        $this->request('DELETE', $bucket, $key);
    }

    /**
     * @param non-empty-string $key
     *
     * @return non-empty-string
     */
    public function getObjectUrl(
        string $bucket,
        string $key,
    ): string {
        $key = implode('/', array_map(rawurlencode(...), explode('/', $key)));

        if ($this->usePathStyleEndpoint || !$this->isVirtualHost($bucket)) {
            return sprintf('%s://%s%s/%s/%s', $this->scheme, $this->host, $this->path, rawurlencode($bucket), $key);
        }

        return sprintf('%s://%s.%s%s/%s', $this->scheme, $bucket, $this->host, $this->path, $key);
    }

    /**
     * @param non-empty-string $key
     * @param positive-int $lifetime
     *
     * @return non-empty-string
     */
    public function getSignedObjectUrl(
        string $bucket,
        string $key,
        int $lifetime,
    ): string {
        return $this->signature->signUrl($this->getObjectUrl($bucket, $key), $lifetime);
    }

    /**
     * @param non-empty-string $method
     * @param non-empty-string $key
     * @param array<non-empty-lowercase-string, string> $headers
     * @param array{headers?: array<string, string>, ...} $options
     *
     * @throws RuntimeException when the request fails
     */
    private function request(
        string $method,
        string $bucket,
        string $key,
        array $headers = [],
        ?string $payloadHash = null,
        array $options = [],
    ): ResponseInterface {
        $url = $this->getObjectUrl($bucket, $key);

        // Proxies can change these headers so they are not signed
        $unsignedHeaders = $options['headers'] ?? [];

        $options['headers'] = [
            ...$this->signature->signHeaders($method, $url, $headers, $payloadHash ?? hash('sha256', '')),
            ...$unsignedHeaders,
        ];

        try {
            $response = $this->httpClient->request($method, $url, $options + $this->options);

            if (300 > $statusCode = $response->getStatusCode()) {
                return $response;
            }

            $error = @simplexml_load_string($response->getContent(false));
        } catch (HttpClientExceptionInterface $e) {
            throw new RuntimeException(sprintf('The request to "%s" failed.', $url), previous: $e);
        }

        $message = sprintf('The request to "%s" failed with the status code %d', $url, $statusCode);

        if (false !== $error && '' !== $code = (string) $error->Code) {
            $message = sprintf('%s and error "%s": %s', $message, $code, rtrim((string) $error->Message, '.'));
        }

        throw new RuntimeException("{$message}.");
    }

    /**
     * Buckets with periods are not covered by the wildcard TLS certificate of the storage service.
     */
    private function isVirtualHost(string $bucket): bool
    {
        return !str_contains($bucket, '.') && strtolower($bucket) === $bucket && false !== filter_var($bucket, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME);
    }
}
