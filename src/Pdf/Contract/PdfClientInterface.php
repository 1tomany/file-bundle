<?php

namespace OneToMany\FileBundle\Pdf\Contract;

use OneToMany\FileBundle\Pdf\Contract\Resource\FilesInterface;

interface PdfClientInterface
{
    public FilesInterface $files { get; }

    public function use(string $provider): static;
}
