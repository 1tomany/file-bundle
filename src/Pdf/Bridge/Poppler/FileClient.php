<?php

namespace OneToMany\FileBundle\Pdf\Bridge\Poppler;

use OneToMany\FileBundle\Pdf\Bridge\AbstractFileClient;
use OneToMany\FileBundle\Pdf\Bridge\Trait\ExecutableTrait;
use OneToMany\FileBundle\Pdf\Contract\Enum\OutputType;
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

final readonly class FileClient extends AbstractFileClient
{
    use ExecutableTrait;

    public function __construct(
        private string $pdfInfoExecutable = 'pdfinfo',
        private string $pdfToPpmExecutable = 'pdftoppm',
        private string $pdfToTextExecutable = 'pdftotext',
    ) {
    }

    /**
     * @see OneToMany\FileBundle\Pdf\Contract\Client\FileClientInterface
     *
     * @throws RuntimeException when converting one or more pages fails
     */
    #[\Override]
    public function convert(
        string $path,
        int $firstPage = 1,
        ?int $lastPage = null,
        OutputType $outputType = OutputType::Jpeg,
        int $resolution = self::DEFAULT_RESOLUTION,
    ): \Generator {
        $path = $this->validatePath($path);

        $this->validatePages($firstPage, $lastPage);
        $this->validateResolution($resolution);

        return $this->convertPages($path, $firstPage, $lastPage, $outputType, $resolution);
    }

    /**
     * @see OneToMany\FileBundle\Pdf\Contract\Client\FileClientInterface
     *
     * @throws RuntimeException when reading the PDF fails
     */
    #[\Override]
    public function read(string $path): File
    {
        $path = $this->validatePath($path);

        try {
            $output = new Process([$this->findExecutable($this->pdfInfoExecutable), $path])->mustRun()->getOutput();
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

    /**
     * @param non-empty-string $path
     *
     * @return \Generator<int, Page>
     *
     * @throws RuntimeException when converting one or more pages fails
     */
    private function convertPages(
        string $path,
        int $firstPage,
        ?int $lastPage,
        OutputType $outputType,
        int $resolution,
    ): \Generator {
        $lastPage ??= $this->read($path)->getPageCount();

        if ($outputType->isText()) {
            $executable = $this->findExecutable($this->pdfToTextExecutable);

            for ($page = $firstPage; $page <= $lastPage; ++$page) {
                try {
                    $output = new Process([$executable, '-nodiag', '-f', (string) $page, '-l', (string) $page, '-r', (string) $resolution, $path, '-'])->mustRun()->getOutput();
                } catch (ProcessExceptionInterface $e) {
                    throw RuntimeException::convertingPdfFailed($path, $page, $this->getErrorOutput($e), $e);
                }

                yield new Page($outputType, $output, $page);
            }

            return;
        }

        $executable = $this->findExecutable($this->pdfToPpmExecutable);

        for ($page = $firstPage; $page <= $lastPage; ++$page) {
            try {
                $output = new Process([$executable, $outputType->isJpeg() ? '-jpeg' : '-png', '-f', (string) $page, '-l', (string) $page, '-r', (string) $resolution, $path])->mustRun()->getOutput();
            } catch (ProcessExceptionInterface $e) {
                throw RuntimeException::convertingPdfFailed($path, $page, $this->getErrorOutput($e), $e);
            }

            yield new Page($outputType, $output, $page);
        }
    }

    private function getErrorOutput(ProcessExceptionInterface $e): ?string
    {
        // Reading the output of a process that did not start throws an exception
        return $e instanceof ProcessFailedException && $e->getProcess()->isStarted() ? $e->getProcess()->getErrorOutput() : null;
    }
}
