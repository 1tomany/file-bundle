<?php

namespace OneToMany\FileBundle\Pdf\Exception;

use OneToMany\FileBundle\Contract\Exception\ExceptionInterface;

class RangeException extends \RangeException implements ExceptionInterface
{
}
