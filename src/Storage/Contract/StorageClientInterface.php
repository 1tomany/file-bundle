<?php

namespace OneToMany\FileBundle\Storage\Contract;

use OneToMany\FileBundle\Storage\Contract\Client\FileClientInterface;

interface StorageClientInterface
{
    /**
     * @var non-empty-lowercase-string
     */
    public string $vendor { get; }

    public FileClientInterface $files { get; }
}
