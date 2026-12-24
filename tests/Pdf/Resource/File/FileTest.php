<?php

namespace OneToMany\FileBundle\Tests\Pdf\Resource\File;

use OneToMany\FileBundle\Exception\InvalidArgumentException;
use OneToMany\FileBundle\Pdf\Resource\File\File;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[Group('UnitTests')]
#[Group('PdfTests')]
final class FileTest extends TestCase
{
    public function testConstructingFile(): void
    {
        $file = new File('/path/to/file.pdf', 4);

        $this->assertSame('/path/to/file.pdf', $file->path);
        $this->assertSame('file.pdf', $file->name);
        $this->assertSame(4, $file->pageCount);
    }

    public function testPathCannotBeEmpty(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIs('The path cannot be empty.');

        new File('', 1);
    }

    public function testPageCountCannotBeNegative(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIs('The page count cannot be negative.');

        new File('file.pdf', -1);
    }
}
