<?php

namespace OneToMany\FileBundle\DataUri\Command;

use OneToMany\FileBundle\DataUri\DataDecoder;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(
    name: 'data-uri:encode-file',
    description: 'Outputs a file as a base64 encoded data URI',
)]
final readonly class EncodeFileCommand
{
    public function __construct(
        private DataDecoder $dataDecoder = new DataDecoder(),
    ) {
    }

    public function __invoke(
        OutputInterface $output,
        #[Argument('Path to the file to encode')] string $path,
    ): int {
        $output->write($this->dataDecoder->decode($path)->toDataUri(), false, OutputInterface::OUTPUT_RAW);

        return Command::SUCCESS;
    }
}
