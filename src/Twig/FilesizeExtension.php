<?php

namespace OneToMany\FileBundle\Twig;

use OneToMany\FileBundle\Exception\RuntimeException;
use Twig\Extension\AbstractExtension;
use Twig\TwigFilter;

use function bcdiv;
use function count;
use function extension_loaded;
use function max;
use function min;
use function round;
use function strval;

final class FilesizeExtension extends AbstractExtension
{
    public function __construct()
    {
        if (!extension_loaded('bcmath')) {
            throw new RuntimeException('This Twig filter requires that PHP be compiled with the "bcmath" extension.');
        }
    }

    /**
     * @see Twig\Extension\ExtensionInterface
     *
     * @return list<TwigFilter>
     */
    #[\Override]
    public function getFilters(): array
    {
        return [
            new TwigFilter('filesize', [$this, 'formatFilesize']),
        ];
    }

    public function formatFilesize(
        int $size,
        int $scale = 0,
        string $spacer = '',
    ): string {
        $bytes = 1024;
        $quotient = '1';

        $units = [
            'B',
            'KB',
            'MB',
            'GB',
            'TB',
            'PB',
        ];

        $size = max(0, $size);
        $scale = min(max(0, $scale), 4);
        $count = count($units) - 1;

        for ($i = 0; $i < $count; ++$i) {
            if ($size < $bytes) {
                break;
            }

            $size = round($size / $bytes, $scale);
        }

        return bcdiv(strval($size), $quotient, $scale).$spacer.$units[$i];
    }
}
