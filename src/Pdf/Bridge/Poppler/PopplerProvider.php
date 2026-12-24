<?php

namespace OneToMany\FileBundle\Pdf\Bridge\Poppler;

use OneToMany\FileBundle\Pdf\Bridge\Trait\ExecutableTrait;
use OneToMany\FileBundle\Pdf\Contract\Bridge\ProviderInterface;
use OneToMany\FileBundle\Pdf\Contract\Enum\OutputType;
use OneToMany\FileBundle\Pdf\Contract\Resource\FilesInterface;
use OneToMany\FileBundle\Pdf\Exception\RuntimeException;
use OneToMany\FileBundle\Pdf\Resource\File\File;
use OneToMany\FileBundle\Pdf\Resource\File\Page;
use Symfony\Component\Process\Exception\ExceptionInterface as ProcessExceptionInterface;
use Symfony\Component\Process\Exception\ProcessFailedException;
use Symfony\Component\Process\Process;

use function explode;
use function str_starts_with;
use function substr;
use function trim;

final readonly class PopplerProvider implements ProviderInterface
{
    use ExecutableTrait;

    public function __construct(
        private string $pdfInfoBinary = 'pdfinfo',
        private string $pdfToPpmBinary = 'pdftoppm',
        private string $pdfToTextBinary = 'pdftotext',
    ) {
    }

    /**
     * @see OneToMany\FileBundle\Pdf\Contract\Bridge\ProviderInterface
     *
     * @return 'poppler'
     */
    #[\Override]
    public static function getProvider(): string
    {
        return 'poppler';
    }

    /**
     * @see OneToMany\FileBundle\Pdf\Contract\Bridge\ProviderInterface
     *
     * @throws RuntimeException when converting one or more pages fails
     */
    #[\Override]
    public function convert(
        string $path,
        int $fromPage = 1,
        ?int $toPage = null,
        OutputType $outputType = OutputType::Jpeg,
        int $resolution = FilesInterface::DEFAULT_RESOLUTION,
    ): \Generator {
        $toPage ??= $this->read($path)->getPageCount();

        if ($outputType->isText()) {
            $binary = $this->findExecutable($this->pdfToTextBinary);

            for ($page = $fromPage; $page <= $toPage; ++$page) {
                try {
                    $process = new Process([$binary, '-nodiag', '-f', (string) $page, '-l', (string) $page, '-r', (string) $resolution, $path, '-']);
                    $output = $process->mustRun()->getOutput();
                } catch (ProcessExceptionInterface $e) {
                    throw RuntimeException::convertingPdfFailed($path, $page, $this->getErrorOutput($e), $e);
                }

                yield new Page($outputType, $output, $page);
            }

            return;
        }

        $binary = $this->findExecutable($this->pdfToPpmBinary);

        for ($page = $fromPage; $page <= $toPage; ++$page) {
            try {
                $process = new Process([$binary, $outputType->isJpeg() ? '-jpeg' : '-png', '-f', (string) $page, '-l', (string) $page, '-r', (string) $resolution, $path]);
                $output = $process->mustRun()->getOutput();
            } catch (ProcessExceptionInterface $e) {
                throw RuntimeException::convertingPdfFailed($path, $page, $this->getErrorOutput($e), $e);
            }

            yield new Page($outputType, $output, $page);
        }
    }

    /**
     * @see OneToMany\FileBundle\Pdf\Contract\Bridge\ProviderInterface
     *
     * @throws RuntimeException when reading the PDF fails
     */
    #[\Override]
    public function read(string $path): File
    {
        try {
            $process = new Process([$this->findExecutable($this->pdfInfoBinary), $path]);
            $output = $process->mustRun()->getOutput();
        } catch (ProcessExceptionInterface $e) {
            throw RuntimeException::readingPdfFailed($path, $this->getErrorOutput($e), $e);
        }

        foreach (explode("\n", $output) as $line) {
            if (str_starts_with($line, 'Pages:')) {
                $pageCount = trim(substr($line, 6));
            }
        }

        return new File($path, isset($pageCount) ? (int) $pageCount : 1);
    }

    private function getErrorOutput(ProcessExceptionInterface $e): ?string
    {
        // Reading the output of a process that did not start throws an exception
        return $e instanceof ProcessFailedException && $e->getProcess()->isStarted() ? $e->getProcess()->getErrorOutput() : null;
    }
}
