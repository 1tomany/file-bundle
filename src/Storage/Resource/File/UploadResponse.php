<?php

namespace OneToMany\FileBundle\Storage\Resource\File;

final readonly class UploadResponse
{
    /**
     * @param non-empty-string $url
     */
    public function __construct(
        public string $url,
    ) {
    }

    /**
     * @return non-empty-string
     */
    public function getUrl(): string
    {
        return $this->url;
    }
}
