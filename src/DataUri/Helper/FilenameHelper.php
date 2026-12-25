<?php

namespace OneToMany\FileBundle\DataUri\Helper;

use OneToMany\FileBundle\Exception\InvalidArgumentException;
use OneToMany\FileBundle\Exception\RuntimeException;
use Random\RandomException;

use function bin2hex;
use function intdiv;
use function random_bytes;
use function sprintf;
use function substr;

final readonly class FilenameHelper
{
    /**
     * Maximum length a randomly generated name can be.
     *
     * @var positive-int
     */
    public const int MAXIMUM_GENERATED_LENGTH = 128;

    private function __construct()
    {
    }

    /**
     * @return non-empty-string
     *
     * @throws InvalidArgumentException when the filename length is not positive
     * @throws InvalidArgumentException when the filename length is too long
     * @throws RuntimeException when generating a sufficiently random name fails
     */
    public static function generate(int $length): string
    {
        if ($length < 1) {
            throw new InvalidArgumentException('The filename length must be positive.');
        }

        if ($length > self::MAXIMUM_GENERATED_LENGTH) {
            throw new InvalidArgumentException(sprintf('The filename length must be less than or equal to %d.', self::MAXIMUM_GENERATED_LENGTH));
        }

        try {
            return substr(bin2hex(random_bytes(intdiv($length + 1, 2))), 0, $length);
        } catch (RandomException $e) {
            throw new RuntimeException('Generating a sufficiently random filename failed.', previous: $e);
        }
    }
}
