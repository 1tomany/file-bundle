<?php

namespace OneToMany\FileBundle\Tests\Pdf;

use OneToMany\FileBundle\Pdf\Bridge\Mock\MockProvider;
use OneToMany\FileBundle\Pdf\Bridge\Poppler\PopplerProvider;
use OneToMany\FileBundle\Exception\InvalidArgumentException;
use OneToMany\FileBundle\Pdf\PdfClient;
use OneToMany\FileBundle\Pdf\Resource\Registry;
use OneToMany\FileBundle\Tests\Pdf\Fixture\Bridge\ImagickProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[Group('UnitTests')]
#[Group('PdfTests')]
final class PdfClientTest extends TestCase
{
    public function testUsingProviderMemoizesFilesResources(): void
    {
        $registry = new Registry([
            new MockProvider(),
            new PopplerProvider(),
            new ImagickProvider(),
        ]);

        $pdfClient = new PdfClient('poppler', $registry);

        $pdfClient->use('mock');
        $mockFiles = $pdfClient->files;

        $pdfClient->use('poppler');
        $popplerFiles = $pdfClient->files;

        $this->assertNotSame($mockFiles, $popplerFiles);
        $this->assertSame($mockFiles, $pdfClient->use(' MOCK ')->files);
        $this->assertSame($popplerFiles, $pdfClient->use(' POPPLER ')->files);
        $this->assertSame(1, $pdfClient->use('imagick')->files->read(__FILE__)->pageCount);
    }

    public function testProviderCannotBeEmpty(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIs('The provider cannot be empty.');

        new PdfClient('', new Registry([new PopplerProvider()]));
    }
}
