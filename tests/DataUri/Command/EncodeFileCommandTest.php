<?php

namespace OneToMany\FileBundle\Tests\DataUri\Command;

use OneToMany\FileBundle\DataUri\Command\EncodeFileCommand;
use OneToMany\FileBundle\DataUri\DataDecoder;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

#[Group('UnitTests')]
#[Group('DataUriTests')]
final class EncodeFileCommandTest extends TestCase
{
    public function testEncodingFile(): void
    {
        $commandTester = new CommandTester(new EncodeFileCommand());

        $this->assertSame(Command::SUCCESS, $commandTester->execute(['path' => __FILE__]));
        $this->assertSame(new DataDecoder()->decode(__FILE__)->toDataUri(), $commandTester->getDisplay());
    }
}
