<?php

namespace OneToMany\FileBundle\Tests\Fixture;

use OneToMany\FileBundle\DataUri\DataDecoder;
use OneToMany\FileBundle\Exif\Contract\Reader\ExifTagReaderInterface;
use OneToMany\FileBundle\Pdf\Contract\PdfClientInterface;

final readonly class FileServicesConsumer
{
    public function __construct(
        public DataDecoder $dataDecoder,
        public ExifTagReaderInterface $exifTagReader,
        public PdfClientInterface $pdfClient,
    ) {
    }
}
