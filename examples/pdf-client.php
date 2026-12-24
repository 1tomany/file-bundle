<?php

require_once __DIR__.'/../vendor/autoload.php';

use OneToMany\FileBundle\Contract\Exception\ExceptionInterface;
use OneToMany\FileBundle\Pdf\Bridge\Mock\FileClient as MockFileClient;
use OneToMany\FileBundle\Pdf\Bridge\Poppler\FileClient as PopplerFileClient;
use OneToMany\FileBundle\Pdf\Contract\Enum\OutputType;
use OneToMany\FileBundle\Pdf\PdfClient;
use OneToMany\FileBundle\Pdf\Resource\Registry;
use Symfony\Component\DependencyInjection\ServiceLocator;

/** @var non-empty-string $path */
$path = realpath(__DIR__.'/../data/files/pages-4.pdf');

$registry = new Registry(new ServiceLocator([
    'mock' => static fn () => new MockFileClient(),
    'poppler' => static fn () => new PopplerFileClient(),
]));

$pdfClient = new PdfClient('poppler', $registry);

try {
    $file = $pdfClient->files->read($path);

    vprintf("The PDF file \"%s\" has %d pages.\n\n", [
        $file->getName(), $file->getPageCount(),
    ]);

    printf("Converting all pages to 150 DPI JPEG images:\n\n");

    // The generator converts each page only as it is requested.
    $pages = $pdfClient->files->convert($path, 1, resolution: 150);

    foreach ($pages as $page) {
        printf("Page #%d hash: %s\n", $page->getPage(), $page->getHash());
    }

    printf("\n");
    printf("Extracting text from pages 3 and 4:\n\n");

    foreach ($pdfClient->files->convert($path, 3, 4, OutputType::Text) as $page) {
        printf("Page #%d text size: %d bytes\n", $page->getPage(), $page->getSize());
    }

    // Switch the facade to another vendor.
    $file = $pdfClient->use('mock')->files->read($path);
} catch (ExceptionInterface $e) {
    printf("[ERROR] %s\n", $e->getMessage());
}
