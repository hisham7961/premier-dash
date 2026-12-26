<?php

declare(strict_types=1);

namespace App\Domain\Connect\Files;

use App\Domain\Connect\Contracts\ReadsAFile;
use App\Domain\Support\CharacterSet;
use ZipArchive;

/** The kinds of file that are read, and which of them a file is by what stands in it. Its name only has to agree. */
final class Format
{
    public const CSV = 'csv';

    public const XLSX = 'xlsx';

    public const OFX = 'ofx';

    public const MT940 = 'mt940';

    public const CAMT = 'camt';

    public const JSON = 'json';

    /** Written beside every state that came out of a file, so that it is known what read it. */
    public const VERSION = 1;

    public const ALL = [self::CSV, self::XLSX, self::OFX, self::MT940, self::CAMT, self::JSON];

    /** Those that are a statement of a bank by themselves. The others are tables, and a person says what their columns mean. */
    public const STATEMENTS = [self::OFX, self::MT940, self::CAMT];

    /** The names a file of each kind goes by. */
    private const NAMES = [
        self::CSV => ['csv', 'tsv', 'txt'], self::XLSX => ['xlsx'], self::OFX => ['ofx', 'qfx', 'xml'], self::MT940 => ['mt940', '940', 'sta', 'swi', 'txt'],
        self::CAMT => ['xml', 'camt'], self::JSON => ['json', 'jsonl'],
    ];

    /** How much of a text is looked at to know what it is. */
    private const LOOKED_AT = 65_536;

    /** @throws FileRefused */
    public static function of(string $path, string $extension, ?string $letters): string
    {
        $format = self::recognise($path, $letters);

        return in_array(strtolower($extension), self::NAMES[$format], true) ? $format : throw new FileRefused(FileRefused::NOT_WHAT_IT_SAYS);
    }

    public static function isAStatement(string $format): bool
    {
        return in_array($format, self::STATEMENTS, true);
    }

    /**
     * The names of the columns of a table, and where they stand in it.
     *
     * @param  array<string, mixed>  $told  as {@see self::reader()} takes it
     * @return array{line: ?int, sheet: ?int, headings: list<string>}
     */
    public static function head(string $format, string $path, array $told = []): array
    {
        return $format === self::JSON
            ? ['line' => null, 'sheet' => null, 'headings' => self::reader($format)->headings($path)]
            : (new Table($format, isset($told['headings_at']) ? (int) $told['headings_at'] : null, isset($told['sheet']) ? (int) $told['sheet'] : null))->headings($path);
    }

    /**
     * The other sheets of a workbook that hold a table, counted from one. None where somebody said which one it is.
     *
     * @param  array<string, mixed>  $told
     * @return list<int>
     */
    public static function otherSheets(string $format, string $path, array $told, ?int $chosen): array
    {
        return $format !== self::XLSX || $chosen === null ? [] : (new Table($format, null, isset($told['sheet']) ? (int) $told['sheet'] : null))->otherSheets($path, $chosen);
    }

    /** @param  array<string, mixed>  $told  what a person said of a table: `headings_at`, `sheet` */
    public static function reader(string $format, array $told = []): ReadsAFile
    {
        $at = isset($told['headings_at']) ? (int) $told['headings_at'] : null;

        return match ($format) {
            self::CSV => new Csv($at),
            self::XLSX => new Xlsx($at, isset($told['sheet']) ? (int) $told['sheet'] : null),
            self::OFX => new Ofx,
            self::MT940 => new Mt940,
            self::CAMT => new Camt,
            self::JSON => new Json,
        };
    }

    private static function recognise(string $path, ?string $letters): string
    {
        $file = fopen($path, 'rb');
        $head = (string) fread($file, self::LOOKED_AT);
        fclose($file);

        if ($head === '') {
            throw new FileRefused(FileRefused::EMPTY);
        }

        if (str_starts_with($head, "PK\x03\x04")) {
            return self::workbook($path);
        }

        if ($letters === null) {
            throw new FileRefused(FileRefused::NOT_KNOWN);
        }

        $said = ltrim(CharacterSet::decode(strlen($head) % 2 === 1 ? substr($head, 0, -1) : $head, $letters));

        return match (true) {
            $said === '' => throw new FileRefused(FileRefused::EMPTY),
            // A list of replacements stands before the first element, so it is met here or by the reader itself.
            preg_match('/^OFXHEADER\s*:|^(?:<\?xml[^>]*\?>\s*)?(?:<\?OFX\b|<OFX>)/i', $said) === 1 => self::OFX,
            preg_match('/<!(?:DOCTYPE|ENTITY)/i', $said) === 1 && str_starts_with($said, '<') => throw new FileRefused(FileRefused::ENTITIES),
            preg_match('/^<[^>]*>?.*urn:iso:std:iso:20022:tech:xsd:camt\.05[234]\./s', $said) === 1 => self::CAMT,
            str_starts_with($said, '<') => throw new FileRefused(FileRefused::NOT_KNOWN),
            preg_match('/^:60[FM]:/m', $said) === 1 && preg_match('/^(?:\{4:\s*)?:20:/m', $said) === 1 => self::MT940,
            preg_match('/^:34F:/m', $said) === 1 && preg_match('/^:20:/m', $said) === 1 => throw new FileRefused(FileRefused::INTERIM),
            str_starts_with($said, '{1:') || preg_match('/^:20:/', $said) === 1 => throw new FileRefused(preg_match('/^:28C?:/m', $said) === 1 ? FileRefused::CUT_OFF : FileRefused::NOT_KNOWN),
            preg_match('/^[\[{]\s*(?:["{\[\]}]|$)/', $said) === 1 => self::JSON,
            str_starts_with($said, '%PDF') => throw new FileRefused(FileRefused::NOT_KNOWN),
            default => self::CSV,
        };
    }

    private static function workbook(string $path): string
    {
        $zip = new ZipArchive;

        if ($zip->open($path, ZipArchive::RDONLY) !== true) {
            throw new FileRefused(FileRefused::CUT_OFF);
        }

        try {
            [$isWorkbook, $holdsAMacro] = [$zip->locateName('xl/workbook.xml') !== false, false];

            for ($at = 0; $at < $zip->numFiles; $at++) {
                $holdsAMacro = $holdsAMacro || preg_match('/vbaProject|macrosheets\/|activeX\//i', (string) $zip->getNameIndex($at)) === 1;
            }
        } finally {
            $zip->close();
        }

        return match (true) {
            $holdsAMacro => throw new FileRefused(FileRefused::MACRO),
            ! $isWorkbook => throw new FileRefused(FileRefused::NOT_KNOWN),
            default => self::XLSX,
        };
    }
}
