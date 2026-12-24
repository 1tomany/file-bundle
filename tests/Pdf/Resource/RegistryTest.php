<?php

namespace OneToMany\FileBundle\Tests\Pdf\Resource;

use OneToMany\FileBundle\Exception\InvalidArgumentException;
use OneToMany\FileBundle\Pdf\Bridge\Mock\MockProvider;
use OneToMany\FileBundle\Pdf\Bridge\Poppler\PopplerProvider;
use OneToMany\FileBundle\Pdf\Resource\Registry;
use OneToMany\FileBundle\Tests\Pdf\Fixture\Bridge\ImagickProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[Group('UnitTests')]
#[Group('PdfTests')]
final class RegistryTest extends TestCase
{
    public function testGettingProvider(): void
    {
        $provider = new PopplerProvider();

        $this->assertSame($provider, new Registry([$provider])->get('poppler'));
    }

    public function testGettingThirdPartyProvider(): void
    {
        $provider = new ImagickProvider();

        $this->assertSame($provider, new Registry([$provider])->get(' IMAGICK '));
    }

    public function testGettingProviderRequiresRegistration(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIs('The "poppler" provider is not registered.');

        new Registry([])->get('poppler');
    }

    public function testGettingProviderRequiresNonEmptyProvider(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIs('The provider cannot be empty.');

        new Registry([])->get(' ');
    }

    public function testRegisteringDuplicateProviderFails(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIs('The "mock" provider is already registered.');

        new Registry([new MockProvider(), new MockProvider()]);
    }
}
