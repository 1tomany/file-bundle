<?php

namespace OneToMany\FileBundle\Storage\Resource;

use OneToMany\FileBundle\Exception\InvalidArgumentException;
use OneToMany\FileBundle\Storage\Contract\Client\FileClientInterface;
use Psr\Container\ContainerExceptionInterface;
use Psr\Container\ContainerInterface;

use function sprintf;

final readonly class Registry
{
    public function __construct(
        private ContainerInterface $files,
    ) {
    }

    /**
     * @param non-empty-lowercase-string $vendor
     *
     * @throws InvalidArgumentException when a storage client for the vendor could not be found
     */
    public function get(string $vendor): FileClientInterface
    {
        try {
            $client = $this->files->get($vendor);
        } catch (ContainerExceptionInterface $e) {
        }

        if (isset($e) || !isset($client) || !$client instanceof FileClientInterface) {
            throw new InvalidArgumentException(sprintf('A storage client for the vendor "%s" could not be found.', $vendor), previous: $e ?? null);
        }

        return $client;
    }
}
