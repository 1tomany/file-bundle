<?php

namespace OneToMany\FileBundle\Tests\Pdf;

use OneToMany\FileBundle\Exception\InvalidArgumentException;
use OneToMany\FileBundle\Pdf\Bridge\Mock\FileClient as MockFileClient;
use OneToMany\FileBundle\Pdf\Bridge\Poppler\FileClient as PopplerFileClient;
use OneToMany\FileBundle\Pdf\PdfClient;
use OneToMany\FileBundle\Pdf\Resource\Registry;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ServiceLocator;

#[Group('UnitTests')]
#[Group('PdfTests')]
final class PdfClientTest extends TestCase
{
    public function testConstructingClientUsesVendor(): void
    {
        $pdfClient = $this->createPdfClient();

        $this->assertSame('poppler', $pdfClient->vendor);
        $this->assertInstanceOf(PopplerFileClient::class, $pdfClient->files);
    }

    public function testConstructingClientRequiresVendorToExist(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIs('A PDF client for the vendor "invalid" could not be found.');

        new PdfClient('invalid', new Registry(new ServiceLocator([])));
    }

    public function testUsingVendorOverwritesVendorAndFiles(): void
    {
        $pdfClient = $this->createPdfClient();

        $this->assertSame($pdfClient, $pdfClient->use('mock'));
        $this->assertSame('mock', $pdfClient->vendor);
        $this->assertInstanceOf(MockFileClient::class, $pdfClient->files);
        $this->assertInstanceOf(PopplerFileClient::class, $pdfClient->use('poppler')->files);
    }

    public function testUsingInvalidVendorKeepsCurrentVendor(): void
    {
        $pdfClient = $this->createPdfClient();

        try {
            $pdfClient->use('invalid');
            $this->fail('Using an invalid vendor did not throw an exception.');
        } catch (InvalidArgumentException) {
        }

        $this->assertSame('poppler', $pdfClient->vendor);
        $this->assertInstanceOf(PopplerFileClient::class, $pdfClient->files);
    }

    private function createPdfClient(): PdfClient
    {
        return new PdfClient('poppler', new Registry(new ServiceLocator([
            'mock' => static fn () => new MockFileClient(),
            'poppler' => static fn () => new PopplerFileClient(),
        ])));
    }
}
