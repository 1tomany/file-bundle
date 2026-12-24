<?php

namespace OneToMany\FileBundle\Pdf\Bridge\Trait;

use OneToMany\FileBundle\Pdf\Exception\DomainException;
use Symfony\Component\Process\ExecutableFinder;

use function is_executable;
use function sprintf;

trait ExecutableTrait
{
    /**
     * @throws DomainException when the executable could not be found
     */
    private function findExecutable(string $name): string
    {
        if (is_executable($name)) {
            return $name;
        }

        if (null === $path = new ExecutableFinder()->find($name)) {
            throw new DomainException(sprintf('The executable "%s" could not be found.', $name));
        }

        return $path;
    }
}
