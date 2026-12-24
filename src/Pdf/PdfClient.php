<?php

namespace OneToMany\FileBundle\Pdf;

use OneToMany\FileBundle\Pdf\Contract\Client\FileClientInterface;
use OneToMany\FileBundle\Pdf\Contract\PdfClientInterface;
use OneToMany\FileBundle\Pdf\Resource\Registry;

final class PdfClient implements PdfClientInterface
{
    public private(set) FileClientInterface $files;

    /**
     * @param non-empty-lowercase-string $vendor
     */
    public function __construct(
        public private(set) string $vendor,
        private readonly Registry $registry,
    ) {
        $this->use($vendor);
    }

    /**
     * @see OneToMany\FileBundle\Pdf\Contract\PdfClientInterface
     */
    #[\Override]
    public function use(string $vendor): static
    {
        $this->files = $this->registry->get($vendor);
        $this->vendor = $vendor;

        return $this;
    }
}
