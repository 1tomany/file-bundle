<?php

namespace OneToMany\FileBundle\Tests\Storage\Resource;

use OneToMany\FileBundle\Exception\InvalidArgumentException;
use OneToMany\FileBundle\Storage\Bridge\Mock\FileClient;
use OneToMany\FileBundle\Storage\Resource\Registry;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ServiceLocator;

#[Group('UnitTests')]
#[Group('StorageTests')]
final class RegistryTest extends TestCase
{
    public function testGettingClientRequiresVendorToExist(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIs('A storage client for the vendor "invalid" could not be found.');

        new Registry(new ServiceLocator([]))->get('invalid');
    }

    public function testGettingClientRequiresFileClientInterface(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIs('A storage client for the vendor "error" could not be found.');

        new Registry(new ServiceLocator(['error' => static fn () => new \stdClass()]))->get('error');
    }

    public function testGettingClient(): void
    {
        $client = new FileClient('mock-bucket', null, 3600);

        $this->assertSame($client, new Registry(new ServiceLocator(['mock' => static fn () => $client]))->get('mock'));
    }
}
