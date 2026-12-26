<?php

namespace OneToMany\FileBundle\Storage\Resource\File;

final readonly class UploadResponse
{
    /**
     * @param non-empty-string $key
     * @param non-empty-string $url
     */
    public function __construct(
        public string $key,
        public string $url,
    ) {
    }

     /**
     * @return non-empty-string
     */
    public function getKey(): string
    {
        return $this->key;
    }

    /**
     * @return non-empty-string
     */
    public function getUrl(): string
    {
        return $this->url;
    }
}
