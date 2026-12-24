<?php

namespace OneToMany\FileBundle\Pdf\Exception;

use OneToMany\FileBundle\Pdf\Contract\Exception\ExceptionInterface;

class RangeException extends \RangeException implements ExceptionInterface
{
}
