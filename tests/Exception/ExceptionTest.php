<?php

namespace OneToMany\FileBundle\Tests\Exception;

use OneToMany\FileBundle\Contract\Exception\ExceptionInterface;
use OneToMany\FileBundle\Exception\DomainException;
use OneToMany\FileBundle\Exception\InvalidArgumentException;
use OneToMany\FileBundle\Exception\LogicException;
use OneToMany\FileBundle\Exception\RuntimeException;
use OneToMany\FileBundle\Pdf\Exception\DomainException as PdfDomainException;
use OneToMany\FileBundle\Pdf\Exception\RangeException as PdfRangeException;
use OneToMany\FileBundle\Pdf\Exception\RuntimeException as PdfRuntimeException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

use function is_a;

#[Group('UnitTests')]
#[Group('ExceptionTests')]
final class ExceptionTest extends TestCase
{
    /**
     * @param class-string<\Throwable> $exception
     * @param class-string<\Throwable> $parent
     */
    #[DataProvider('providerExceptionAndParent')]
    public function testExceptionImplementsExceptionInterface(
        string $exception,
        string $parent,
    ): void {
        $this->assertTrue(is_a($exception, ExceptionInterface::class, true));
        $this->assertTrue(is_a($exception, $parent, true));
    }

    /**
     * @return non-empty-list<array{class-string<\Throwable>, class-string<\Throwable>}>
     */
    public static function providerExceptionAndParent(): array
    {
        return [
            [DomainException::class, \DomainException::class],
            [InvalidArgumentException::class, \InvalidArgumentException::class],
            [LogicException::class, \LogicException::class],
            [RuntimeException::class, \RuntimeException::class],
            [PdfDomainException::class, DomainException::class],
            [PdfRangeException::class, \RangeException::class],
            [PdfRuntimeException::class, RuntimeException::class],
        ];
    }
}
