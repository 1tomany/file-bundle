<?php

namespace OneToMany\FileBundle\Tests\Pdf\Resource;

use OneToMany\FileBundle\Exception\InvalidArgumentException;
use OneToMany\FileBundle\Pdf\Bridge\Mock\FileClient;
use OneToMany\FileBundle\Pdf\Resource\Registry;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ServiceLocator;

#[Group('UnitTests')]
#[Group('PdfTests')]
final class RegistryTest extends TestCase
{
    public function testGettingClientRequiresVendorToExist(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIs('A PDF client for the vendor "invalid" could not be found.');

        new Registry(new ServiceLocator([]))->get('invalid');
    }

    public function testGettingClientRequiresFileClientInterface(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIs('A PDF client for the vendor "error" could not be found.');

        new Registry(new ServiceLocator(['error' => static fn () => new \stdClass()]))->get('error');
    }

    public function testGettingClient(): void
    {
        $client = new FileClient();

        $this->assertSame($client, new Registry(new ServiceLocator(['mock' => static fn () => $client]))->get('mock'));
    }
}
