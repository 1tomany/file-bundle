<?php

use OneToMany\FileBundle\DataUri\DataDecoder;

require_once __DIR__.'/vendor/autoload.php';

$file = new DataDecoder()->decode('data:text/plain,Hello%2C%20world%21');
print_r($file);

$file = new DataDecoder()->decode('/Users/vic/Downloads/signed-estimate.pdf');
print_r($file);
