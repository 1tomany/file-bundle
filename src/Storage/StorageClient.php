<?php

namespace OneToMany\FileBundle\Storage;

use OneToMany\FileBundle\Storage\Contract\Client\FileClientInterface;
use OneToMany\FileBundle\Storage\Contract\StorageClientInterface;
use OneToMany\FileBundle\Storage\Resource\Registry;

final readonly class StorageClient implements StorageClientInterface
{
    public FileClientInterface $files;

    /**
     * @param non-empty-lowercase-string $vendor
     */
    public function __construct(
        public string $vendor,
        Registry $registry,
    ) {
        $this->files = $registry->get($vendor);
    }
}
