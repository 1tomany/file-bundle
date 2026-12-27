<?php

namespace OneToMany\FileBundle\DataUri\Contract\Enum;

use Symfony\Component\Filesystem\Path;

use function explode;
use function in_array;
use function is_file;
use function is_readable;
use function mime_content_type;
use function str_contains;
use function strtolower;
use function strtoupper;
use function trim;

enum FileType
{
    case Aac;
    case Aiff;
    case Bin;
    case Bmp;
    case Css;
    case Csv;
    case Doc;
    case Docx;
    case Flac;
    case Gif;
    case Heic;
    case Heics;
    case Heif;
    case Heifs;
    case Htm;
    case Html;
    case Jpeg;
    case Jpg;
    case Js;
    case Json;
    case Jsonl;
    case M4a;
    case Markdown;
    case Mov;
    case Mp3;
    case Mp4;
    case Oga;
    case Pdf;
    case Png;
    case Php;
    case Sql;
    case Tiff;
    case Txt;
    case Wav;
    case Webp;
    case Xls;
    case Xlsx;
    case Xml;
    case Zip;
    case Other;

    public static function fromMimeType(
        string|self|null $mimeType,
    ): self {
        if ($mimeType instanceof self) {
            return $mimeType;
        }

        if (null === $mimeType) {
            return self::Other;
        }

        $mimeType = strtolower($mimeType);

        if (str_contains($mimeType, ';')) {
            $mimeType = explode(';', $mimeType, 2)[0];
        }

        $mimeType = trim($mimeType);

        if ('' === $mimeType) {
            return self::Other;
        }

        return match ($mimeType) {
            'audio/aac' => self::Aac,
            'audio/aiff' => self::Aiff,
            'application/octet-stream' => self::Bin,
            'image/bmp' => self::Bmp,
            'text/css' => self::Css,
            'text/csv' => self::Csv,
            'application/msword' => self::Doc,
            'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => self::Docx,
            'audio/flac' => self::Flac,
            'image/gif' => self::Gif,
            'image/heic' => self::Heic,
            'image/heic-sequence' => self::Heics,
            'image/heif' => self::Heif,
            'image/heif-sequence' => self::Heifs,
            'text/html' => self::Html,
            'image/jpg' => self::Jpg,
            'image/jpeg' => self::Jpeg,
            'text/javascript' => self::Js,
            'application/json' => self::Json,
            'application/jsonl' => self::Jsonl,
            'audio/x-m4a' => self::M4a,
            'audio/mp4' => self::M4a,
            'text/markdown' => self::Markdown,
            'video/quicktime' => self::Mov,
            'audio/mpeg' => self::Mp3,
            'video/mp4' => self::Mp4,
            'audio/ogg' => self::Oga,
            'application/pdf' => self::Pdf,
            'text/x-php' => self::Php,
            'image/png' => self::Png,
            'application/sql' => self::Sql,
            'application/x-sql' => self::Sql,
            'text/sql' => self::Sql,
            'text/x-sql' => self::Sql,
            'image/tiff' => self::Tiff,
            'application/x-empty' => self::Txt,
            'text/plain' => self::Txt,
            'audio/wav' => self::Wav,
            'image/webp' => self::Webp,
            'application/msexcel' => self::Xls,
            'application/vnd.ms-excel' => self::Xls,
            'application/x-excel' => self::Xls,
            'application/x-msexcel' => self::Xls,
            'application/x-ms-excel' => self::Xls,
            'application/xls' => self::Xls,
            'application/x-xls' => self::Xls,
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' => self::Xlsx,
            'application/xml' => self::Xml,
            'application/zip' => self::Zip,
            default => self::Other,
        };
    }

    /**
     * @param ?string $name original name of the file, used instead of the path to find the extension
     */
    public static function fromPath(
        string $path,
        ?string $name = null,
    ): self {
        $extension = Path::getExtension($name ?? $path, true);

        $type = match ($extension) {
            'htm' => self::Htm,
            'jpg' => self::Jpg,
            'sql' => self::Sql,
            default => null,
        };

        if (null !== $type) {
            return $type;
        }

        if (is_file($path) && is_readable($path)) {
            if ($mimeType = @mime_content_type($path)) {
                return self::fromMimeType($mimeType);
            }
        }

        return self::fromMimeType(null);
    }

    /**
     * @return non-empty-string
     */
    public function getName(): string
    {
        if ($this->isMarkdown()) {
            return 'MD';
        }

        if ($this->isOther()) {
            return $this->name;
        }

        return strtoupper($this->name);
    }

    /**
     * @return ?non-empty-lowercase-string
     */
    public function getExtension(): ?string
    {
        if ($this->isMarkdown()) {
            return 'md';
        }

        if ($this->isOther()) {
            return null;
        }

        return strtolower($this->name);
    }

    /**
     * @return non-empty-lowercase-string
     */
    public function getMimeType(): string
    {
        $mimeType = match ($this) {
            self::Aac => 'audio/aac',
            self::Aiff => 'audio/aiff',
            self::Bmp => 'image/bmp',
            self::Css => 'text/css',
            self::Csv => 'text/csv',
            self::Doc => 'application/msword',
            self::Docx => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            self::Flac => 'audio/flac',
            self::Gif => 'image/gif',
            self::Heic => 'image/heic',
            self::Heics => 'image/heic-sequence',
            self::Heif => 'image/heif',
            self::Heifs => 'image/heif-sequence',
            self::Htm => 'text/html',
            self::Html => 'text/html',
            self::Jpg => 'image/jpeg',
            self::Jpeg => 'image/jpeg',
            self::Js => 'text/javascript',
            self::Json => 'application/json',
            self::Jsonl => 'application/jsonl',
            self::M4a => 'audio/x-m4a',
            self::Markdown => 'text/markdown',
            self::Mov => 'video/quicktime',
            self::Mp3 => 'audio/mpeg',
            self::Mp4 => 'video/mp4',
            self::Oga => 'audio/ogg',
            self::Pdf => 'application/pdf',
            self::Php => 'text/x-php',
            self::Png => 'image/png',
            self::Sql => 'application/sql',
            self::Txt => 'text/plain',
            self::Tiff => 'image/tiff',
            self::Wav => 'audio/wav',
            self::Webp => 'image/webp',
            self::Xls => 'application/vnd.ms-excel',
            self::Xlsx => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            self::Xml => 'application/xml',
            self::Zip => 'application/zip',
            default => 'application/octet-stream',
        };

        return $mimeType;
    }

    /**
     * @phpstan-assert-if-true self::Aac|self::Aiff|self::Flac|self::M4a|self::Mp3|self::Oga|self::Wav $this
     */
    public function isAudio(): bool
    {
        return in_array($this, [
            self::Aac,
            self::Aiff,
            self::Flac,
            self::M4a,
            self::Mp3,
            self::Oga,
            self::Wav,
        ]);
    }

    /**
     * @phpstan-assert-if-true self::Aac|self::Aiff|self::Bin|self::Bmp|self::Doc|self::Docx|self::Flac|self::Gif|self::Heic|self::Heics|self::Heif|self::Heifs|self::Jpeg|self::Jpg|self::M4a|self::Mov|self::Mp3|self::Mp4|self::Oga|self::Pdf|self::Png|self::Tiff|self::Wav|self::Webp|self::Xls|self::Xlsx|self::Zip $this
     */
    public function isBinary(): bool
    {
        return in_array($this, [
            self::Aac,
            self::Aiff,
            self::Bin,
            self::Bmp,
            self::Doc,
            self::Docx,
            self::Flac,
            self::Gif,
            self::Heic,
            self::Heics,
            self::Heif,
            self::Heifs,
            self::Jpeg,
            self::Jpg,
            self::M4a,
            self::Mov,
            self::Mp3,
            self::Mp4,
            self::Oga,
            self::Pdf,
            self::Png,
            self::Tiff,
            self::Wav,
            self::Webp,
            self::Xls,
            self::Xlsx,
            self::Zip,
        ]);
    }

    /**
     * @phpstan-assert-if-true self::Css|self::Csv|self::Doc|self::Docx|self::Htm|self::Html|self::Js|self::Json|self::Jsonl|self::Markdown|self::Pdf|self::Php|self::Sql|self::Txt|self::Xls|self::Xlsx|self::Xml $this
     */
    public function isDocument(): bool
    {
        return in_array($this, [
            self::Css,
            self::Csv,
            self::Doc,
            self::Docx,
            self::Htm,
            self::Html,
            self::Js,
            self::Json,
            self::Jsonl,
            self::Markdown,
            self::Pdf,
            self::Php,
            self::Sql,
            self::Txt,
            self::Xls,
            self::Xlsx,
            self::Xml,
        ]);
    }

    /**
     * @phpstan-assert-if-true self::Bmp|self::Gif|self::Heic|self::Heics|self::Heif|self::Heifs|self::Jpeg|self::Jpg|self::Png|self::Tiff|self::Webp $this
     */
    public function isImage(): bool
    {
        return in_array($this, [
            self::Bmp,
            self::Gif,
            self::Heic,
            self::Heics,
            self::Heif,
            self::Heifs,
            self::Jpeg,
            self::Jpg,
            self::Png,
            self::Tiff,
            self::Webp,
        ]);
    }

    /**
     * @phpstan-assert-if-true self::Css|self::Csv|self::Htm|self::Html|self::Js|self::Json|self::Jsonl|self::Markdown|self::Php|self::Sql|self::Txt|self::Xml $this
     */
    public function isText(): bool
    {
        return in_array($this, [
            self::Css,
            self::Csv,
            self::Htm,
            self::Html,
            self::Js,
            self::Json,
            self::Jsonl,
            self::Markdown,
            self::Php,
            self::Sql,
            self::Txt,
            self::Xml,
        ]);
    }

    /**
     * @phpstan-assert-if-true self::Aac $this
     */
    public function isAac(): bool
    {
        return self::Aac === $this;
    }

    /**
     * @phpstan-assert-if-true self::Aiff $this
     */
    public function isAiff(): bool
    {
        return self::Aiff === $this;
    }

    /**
     * @phpstan-assert-if-true self::Bin $this
     */
    public function isBin(): bool
    {
        return self::Bin === $this;
    }

    /**
     * @phpstan-assert-if-true self::Bmp $this
     */
    public function isBmp(): bool
    {
        return self::Bmp === $this;
    }

    /**
     * @phpstan-assert-if-true self::Css $this
     */
    public function isCss(): bool
    {
        return self::Css === $this;
    }

    /**
     * @phpstan-assert-if-true self::Csv $this
     */
    public function isCsv(): bool
    {
        return self::Csv === $this;
    }

    /**
     * @phpstan-assert-if-true self::Doc $this
     */
    public function isDoc(): bool
    {
        return self::Doc === $this;
    }

    /**
     * @phpstan-assert-if-true self::Docx $this
     */
    public function isDocx(): bool
    {
        return self::Docx === $this;
    }

    /**
     * @phpstan-assert-if-true self::Flac $this
     */
    public function isFlac(): bool
    {
        return self::Flac === $this;
    }

    /**
     * @phpstan-assert-if-true self::Gif $this
     */
    public function isGif(): bool
    {
        return self::Gif === $this;
    }

    /**
     * @phpstan-assert-if-true self::Heic $this
     */
    public function isHeic(): bool
    {
        return self::Heic === $this;
    }

    /**
     * @phpstan-assert-if-true self::Heics $this
     */
    public function isHeics(): bool
    {
        return self::Heics === $this;
    }

    /**
     * @phpstan-assert-if-true self::Heif $this
     */
    public function isHeif(): bool
    {
        return self::Heif === $this;
    }

    /**
     * @phpstan-assert-if-true self::Heifs $this
     */
    public function isHeifs(): bool
    {
        return self::Heifs === $this;
    }

    /**
     * @phpstan-assert-if-true self::Htm $this
     */
    public function isHtm(): bool
    {
        return self::Htm === $this;
    }

    /**
     * @phpstan-assert-if-true self::Html $this
     */
    public function isHtml(): bool
    {
        return self::Html === $this;
    }

    /**
     * @phpstan-assert-if-true self::Jpeg $this
     */
    public function isJpeg(): bool
    {
        return self::Jpeg === $this;
    }

    /**
     * @phpstan-assert-if-true self::Jpg $this
     */
    public function isJpg(): bool
    {
        return self::Jpg === $this;
    }

    /**
     * @phpstan-assert-if-true self::Js $this
     */
    public function isJs(): bool
    {
        return self::Js === $this;
    }

    /**
     * @phpstan-assert-if-true self::Json $this
     */
    public function isJson(): bool
    {
        return self::Json === $this;
    }

    /**
     * @phpstan-assert-if-true self::Jsonl $this
     */
    public function isJsonl(): bool
    {
        return self::Jsonl === $this;
    }

    /**
     * @phpstan-assert-if-true self::M4a $this
     */
    public function isM4a(): bool
    {
        return self::M4a === $this;
    }

    /**
     * @phpstan-assert-if-true self::Markdown $this
     */
    public function isMarkdown(): bool
    {
        return self::Markdown === $this;
    }

    /**
     * @phpstan-assert-if-true self::Mov $this
     */
    public function isMov(): bool
    {
        return self::Mov === $this;
    }

    /**
     * @phpstan-assert-if-true self::Mp3 $this
     */
    public function isMp3(): bool
    {
        return self::Mp3 === $this;
    }

    /**
     * @phpstan-assert-if-true self::Mp4 $this
     */
    public function isMp4(): bool
    {
        return self::Mp4 === $this;
    }

    /**
     * @phpstan-assert-if-true self::Oga $this
     */
    public function isOga(): bool
    {
        return self::Oga === $this;
    }

    /**
     * @phpstan-assert-if-true self::Pdf $this
     */
    public function isPdf(): bool
    {
        return self::Pdf === $this;
    }

    /**
     * @phpstan-assert-if-true self::Php $this
     */
    public function isPhp(): bool
    {
        return self::Php === $this;
    }

    /**
     * @phpstan-assert-if-true self::Png $this
     */
    public function isPng(): bool
    {
        return self::Png === $this;
    }

    /**
     * @phpstan-assert-if-true self::Sql $this
     */
    public function isSql(): bool
    {
        return self::Sql === $this;
    }

    /**
     * @phpstan-assert-if-true self::Tiff $this
     */
    public function isTiff(): bool
    {
        return self::Tiff === $this;
    }

    /**
     * @phpstan-assert-if-true self::Txt $this
     */
    public function isTxt(): bool
    {
        return self::Txt === $this;
    }

    /**
     * @phpstan-assert-if-true self::Wav $this
     */
    public function isWav(): bool
    {
        return self::Wav === $this;
    }

    /**
     * @phpstan-assert-if-true self::Webp $this
     */
    public function isWebp(): bool
    {
        return self::Webp === $this;
    }

    /**
     * @phpstan-assert-if-true self::Xls $this
     */
    public function isXls(): bool
    {
        return self::Xls === $this;
    }

    /**
     * @phpstan-assert-if-true self::Xlsx $this
     */
    public function isXlsx(): bool
    {
        return self::Xlsx === $this;
    }

    /**
     * @phpstan-assert-if-true self::Xml $this
     */
    public function isXml(): bool
    {
        return self::Xml === $this;
    }

    /**
     * @phpstan-assert-if-true self::Zip $this
     */
    public function isZip(): bool
    {
        return self::Zip === $this;
    }

    /**
     * @phpstan-assert-if-true self::Other $this
     */
    public function isOther(): bool
    {
        return self::Other === $this;
    }
}
