<?php

namespace OneToMany\FileBundle\Storage\Resource\File;

final readonly class DeleteResponse
{
    /**
     * @param non-empty-string $key
     */
    public function __construct(
        public string $key,
    ) {
    }

    /**
     * @return non-empty-string
     */
    public function getKey(): string
    {
        return $this->key;
    }
}
