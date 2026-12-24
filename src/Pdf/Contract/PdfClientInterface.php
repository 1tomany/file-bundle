<?php

namespace OneToMany\FileBundle\Pdf\Contract;

use OneToMany\FileBundle\Exception\InvalidArgumentException;
use OneToMany\FileBundle\Pdf\Contract\Client\FileClientInterface;

interface PdfClientInterface
{
    /**
     * @var non-empty-lowercase-string
     */
    public string $vendor { get; }

    public FileClientInterface $files { get; }

    /**
     * @param non-empty-lowercase-string $vendor
     *
     * @throws InvalidArgumentException when a PDF client for the vendor could not be found
     */
    public function use(string $vendor): static;
}
