<?php

namespace OneToMany\FileBundle\Storage\Bridge\Amazon;

use OneToMany\FileBundle\Exception\InvalidArgumentException;
use Uri\Rfc3986\Uri;

use function array_filter;
use function array_keys;
use function explode;
use function gmdate;
use function hash;
use function hash_hmac;
use function http_build_query;
use function implode;
use function ksort;
use function sprintf;
use function substr;

use const PHP_QUERY_RFC3986;

/**
 * @see https://docs.aws.amazon.com/AmazonS3/latest/API/sig-v4-authenticating-requests.html
 */
final readonly class SignatureV4
{
    private const string ALGORITHM = 'AWS4-HMAC-SHA256';

    /**
     * @throws InvalidArgumentException when the key or secret is empty
     */
    public function __construct(
        private string $region,
        private string $key,
        #[\SensitiveParameter]
        private string $secret,
        #[\SensitiveParameter]
        private string $token = '',
    ) {
        if ('' === $key || '' === $secret) {
            throw new InvalidArgumentException('The key and secret used to sign requests cannot be empty.');
        }
    }

    /**
     * @param non-empty-string $url
     * @param array<non-empty-lowercase-string, string> $headers
     *
     * @return array<non-empty-lowercase-string, string>
     *
     * @throws InvalidArgumentException when the URL is not valid
     */
    public function signHeaders(
        string $method,
        string $url,
        array $headers,
        string $payloadHash,
        \DateTimeImmutable $date = new \DateTimeImmutable(),
    ): array {
        $uri = $this->parseUrl($url);
        $timestamp = $this->formatTimestamp($date);

        $headers['x-amz-content-sha256'] = $payloadHash;
        $headers['x-amz-date'] = $timestamp;

        if ('' !== $this->token) {
            $headers['x-amz-security-token'] = $this->token;
        }

        $signedHeaders = ['host' => $this->getHost($uri)] + $headers;
        ksort($signedHeaders);

        $headers['authorization'] = sprintf(
            '%s Credential=%s/%s,SignedHeaders=%s,Signature=%s',
            self::ALGORITHM,
            $this->key,
            $this->getScope($timestamp),
            implode(';', array_keys($signedHeaders)),
            $this->createSignature($method, $uri, '', $signedHeaders, $payloadHash, $timestamp),
        );

        return $headers;
    }

    /**
     * @param non-empty-string $url
     * @param positive-int $lifetime
     *
     * @return non-empty-string
     *
     * @throws InvalidArgumentException when the URL is not valid
     */
    public function signUrl(
        string $url,
        int $lifetime,
        \DateTimeImmutable $date = new \DateTimeImmutable(),
    ): string {
        $uri = $this->parseUrl($url);
        $timestamp = $this->formatTimestamp($date);

        $query = [
            'X-Amz-Algorithm' => self::ALGORITHM,
            'X-Amz-Credential' => sprintf('%s/%s', $this->key, $this->getScope($timestamp)),
            'X-Amz-Date' => $timestamp,
            'X-Amz-Expires' => $lifetime,
            'X-Amz-SignedHeaders' => 'host',
        ];

        if ('' !== $this->token) {
            $query['X-Amz-Security-Token'] = $this->token;
        }

        ksort($query);

        $query = http_build_query($query, '', '&', PHP_QUERY_RFC3986);
        $signature = $this->createSignature('GET', $uri, $query, ['host' => $this->getHost($uri)], 'UNSIGNED-PAYLOAD', $timestamp);

        return "{$url}?{$query}&X-Amz-Signature={$signature}";
    }

    /**
     * @param array<non-empty-lowercase-string, string> $headers
     */
    private function createSignature(
        string $method,
        Uri $uri,
        string $query,
        array $headers,
        string $payloadHash,
        string $timestamp,
    ): string {
        $canonicalHeaders = '';

        foreach ($headers as $name => $value) {
            // The specification requires consecutive spaces to be collapsed
            $value = implode(' ', array_filter(explode(' ', $value), static fn (string $part) => '' !== $part));

            $canonicalHeaders .= "{$name}:{$value}\n";
        }

        // The normalized path could reference a different object
        $path = $uri->getRawPath();

        $canonicalRequest = implode("\n", [
            $method,
            '' !== $path ? $path : '/',
            $query,
            $canonicalHeaders,
            implode(';', array_keys($headers)),
            $payloadHash,
        ]);

        $scope = $this->getScope($timestamp);
        $signingKey = "AWS4{$this->secret}";

        foreach (explode('/', $scope) as $value) {
            $signingKey = hash_hmac('sha256', $value, $signingKey, true);
        }

        return hash_hmac('sha256', implode("\n", [self::ALGORITHM, $timestamp, $scope, hash('sha256', $canonicalRequest)]), $signingKey);
    }

    /**
     * @throws InvalidArgumentException when the URL is not valid
     */
    private function parseUrl(string $url): Uri
    {
        return Uri::parse($url) ?? throw new InvalidArgumentException(sprintf('The URL "%s" is not valid.', $url));
    }

    private function formatTimestamp(\DateTimeImmutable $date): string
    {
        return gmdate('Ymd\THis\Z', $date->getTimestamp());
    }

    private function getScope(string $timestamp): string
    {
        return sprintf('%s/%s/s3/aws4_request', substr($timestamp, 0, 8), $this->region);
    }

    /**
     * HTTP clients do not send the port when it's the default one for the scheme.
     */
    private function getHost(Uri $uri): string
    {
        $host = (string) $uri->getHost();
        $port = $uri->getPort();

        if (null === $port || ('https' === $uri->getScheme() ? 443 : 80) === $port) {
            return $host;
        }

        return "{$host}:{$port}";
    }
}
