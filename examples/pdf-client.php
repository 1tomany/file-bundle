#!/usr/bin/env php
<?php

require_once __DIR__.'/../vendor/autoload.php';

use OneToMany\FileBundle\Contract\Exception\ExceptionInterface;
use OneToMany\FileBundle\Pdf\Bridge\Mock\FileClient as MockFileClient;
use OneToMany\FileBundle\Pdf\Bridge\Poppler\FileClient as PopplerFileClient;
use OneToMany\FileBundle\Pdf\Contract\Enum\OutputType;
use OneToMany\FileBundle\Pdf\PdfClient;
use OneToMany\FileBundle\Pdf\Resource\Registry;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\SingleCommandApplication;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\ServiceLocator;

$command = function (SymfonyStyle $io): int {
    $io->title('PDF Client Examples');

    $registry = new Registry(new ServiceLocator([
        'mock' => static fn () => new MockFileClient(),
        'poppler' => static fn () => new PopplerFileClient(),
    ]));

    $pdfClient = new PdfClient('poppler', $registry);

    $path = __DIR__.'/../data/files/pages-4.pdf';

    $tableRows = [];

    try {
        // Read the number of pages in the file
        $file = $pdfClient->files->read($path);

        $io->text(sprintf('The PDF file "%s" has %d pages.', $file->getName(), $file->getPageCount()));
        $io->newLine();

        // Convert all pages to 150 DPI JPEG images
        $pages = $pdfClient->files->convert($path, 1, resolution: 150);

        // The generator converts each page only as it is requested
        foreach ($pages as $page) {
            $tableRows[] = [$page->getPage(), $page->getName(), $page->getSize(), $page->getOutputType()->getName(), $page->getHash()];
        }

        // Extract the text from pages 3 and 4
        foreach ($pdfClient->files->convert($path, 3, 4, OutputType::Text) as $page) {
            $tableRows[] = [$page->getPage(), $page->getName(), $page->getSize(), $page->getOutputType()->getName(), $page->getHash()];
        }

        // Switch the client to another vendor
        $file = $pdfClient->use('mock')->files->read($path);
    } catch (ExceptionInterface $e) {
        $io->error($e->getMessage());

        return Command::FAILURE;
    }

    $io->table(['Page', 'Name', 'Size', 'Type', 'Hash'], [
        ...$tableRows,
    ]);

    return Command::SUCCESS;
};

new SingleCommandApplication()->setName('PDF Client Examples')->setCode($command)->run();
