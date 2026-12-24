<?php

namespace OneToMany\FileBundle\Pdf;

use OneToMany\FileBundle\Pdf\Contract\PdfClientInterface;
use OneToMany\FileBundle\Pdf\Contract\Resource\FilesInterface;
use OneToMany\FileBundle\Pdf\Exception\DomainException;
use OneToMany\FileBundle\Pdf\Resource\Files;
use OneToMany\FileBundle\Pdf\Resource\Registry;

final class PdfClient implements PdfClientInterface
{
    /**
     * @var array{
     *   files: array<non-empty-lowercase-string, FilesInterface>,
     * }
     */
    private array $facades = [
        'files' => [],
    ];

    public private(set) FilesInterface $files;

    public function __construct(
        string $defaultProvider,
        private readonly Registry $providers,
    ) {
        $this->use($defaultProvider);
    }

    #[\Override]
    public function use(string $provider): static
    {
        $provider = DomainException::validateProvider($provider);

        if (!isset($this->facades['files'][$provider])) {
            $this->facades['files'][$provider] = new Files(...[
                'provider' => $this->providers->get($provider),
            ]);
        }

        $this->files = $this->facades['files'][$provider];

        return $this;
    }
}
