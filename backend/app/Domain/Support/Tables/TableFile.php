<?php

declare(strict_types=1);

namespace App\Domain\Support\Tables;

use App\Domain\Support\WorkbookClaims;
use DateTimeInterface;
use Generator;
use OpenSpout\Common\Entity\Cell\FormulaCell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Reader\XLSX\Options as XlsxOptions;
use OpenSpout\Reader\XLSX\Reader as XlsxReader;
use Throwable;
use ZipArchive;

/**
 * A table somebody saved as csv or xlsx, read a row at a time as the text its cells say.
 *
 * One reader for whatever takes a table in, so that a date, a formula, a blank row and a file that
 * is no table at all mean the same thing on every page. What the text means is asked by whoever
 * reads the rows. Nothing is guessed here.
 */
final class TableFile
{
    public const FORMATS = ['csv', 'xlsx'];

    /** Enough for the largest table taken in, and too little to fill a disk with. */
    private const MOST_UNPACKED = 100 * 1024 * 1024;

    /** What stands between two columns of a csv. A spreadsheet writes the one its country uses. */
    private const SEPARATORS = [',', ';', "\t", '|'];

    /** How far down it is looked for one, where words stand above the table. */
    private const LINES_ABOVE = 30;

    /**
     * Every row that says something, with the sheet it is on and the line a person finds it by.
     *
     * @param  bool  $withTimes  whether a cell that holds a moment is told with its time of day, where it has one
     * @return Generator<int, array{sheet: int, line: int, cells: list<string>}>
     *
     * @throws NotATable
     */
    public static function rows(string $path, string $format, bool $withTimes = false): Generator
    {
        if (! in_array($format, self::FORMATS, true) || ($format === 'xlsx' && (! self::unpacksToSomethingSane($path) || WorkbookClaims::areAbsurd($path)))) {
            throw new NotATable;
        }

        if ($format === 'csv') {
            foreach (self::lines($path) as $line => $cells) {
                if (self::saysSomething($cells)) {
                    yield ['sheet' => 1, 'line' => $line, 'cells' => $cells];
                }
            }

            return;
        }

        $reader = self::xlsx();
        $unworked = UnworkedFormulas::in($path);

        try {
            $reader->open($path);

            foreach ($reader->getSheetIterator() as $at => $sheet) {
                foreach ($sheet->getRowIterator() as $line => $row) {
                    $cells = self::cells($row, $withTimes, $unworked[(int) $at][(int) $line] ?? []);

                    if (self::saysSomething($cells)) {
                        yield ['sheet' => (int) $at, 'line' => (int) $line, 'cells' => $cells];
                    }
                }
            }
        } catch (NotATable $known) {
            throw $known;
        } catch (Throwable $unreadable) {
            throw new NotATable(previous: $unreadable);
        } finally {
            $reader->close();
        }
    }

    /**
     * The lines of plain text. Whatever stands in a cell is what somebody wrote, a formula too. A blank line is still a
     * line to whoever counts them on a screen.
     *
     * @return Generator<int, list<string>> by line, counted from one
     */
    private static function lines(string $path): Generator
    {
        $file = @fopen($path, 'rb') ?: throw new NotATable;

        try {
            // The mark some programs put before the first word is none of it.
            fread($file, 3) === "\u{FEFF}" || rewind($file);
            $between = self::separator($path);

            for ($line = 1; ($cells = fgetcsv($file, null, $between, '"', '')) !== false; $line++) {
                yield $line => $cells === [null] ? [''] : array_map(trim(...), $cells);
            }
        } finally {
            fclose($file);
        }
    }

    /**
     * @param  list<string>  $cells
     *
     * @throws NotATable
     */
    private static function saysSomething(array $cells): bool
    {
        $said = implode('', $cells);

        return $said !== '' && (mb_check_encoding($said, 'UTF-8') ?: throw new NotATable(NotATable::LETTERS));
    }

    /**
     * Where each column stands, by the names it goes by. The first of two of one name is the column.
     *
     * @param  list<string>  $cells
     * @param  array<string, list<string>>  $names  column => its names
     * @return array<string, int> column => where it is
     */
    public static function headings(array $cells, array $names): array
    {
        $where = [];

        foreach ($cells as $at => $cell) {
            $said = self::plain($cell);

            foreach ($names as $column => $called) {
                if ($said !== '' && in_array($said, array_map(self::plain(...), $called), true)) {
                    $where[$column] ??= $at;
                }
            }
        }

        return $where;
    }

    /**
     * A word as it is compared: without the mark a spreadsheet can put before it, without the vowel
     * signs and the forms of alif that people write or leave out, and in small letters.
     */
    public static function plain(string $said): string
    {
        $said = str_replace(["\u{FEFF}", "\u{0640}", '_'], ['', '', ' '], $said);
        $said = (string) preg_replace(['/[\x{064B}-\x{0652}\x{0670}]/u', '/[أإآٱ]/u', '/\s+/u'], ['', 'ا', ' '], $said);

        return mb_strtolower(trim($said));
    }

    private static function xlsx(): XlsxReader
    {
        $options = new XlsxOptions;
        // A blank row is still a row to whoever counts them on a screen.
        $options->SHOULD_PRESERVE_EMPTY_ROWS = true;

        return new XlsxReader($options);
    }

    /** What separates the columns, by the first line that has one of them, which names them. */
    public static function separator(string $path): string
    {
        $file = @fopen($path, 'rb');

        if ($file === false) {
            return self::SEPARATORS[0];
        }

        $counts = [0];

        for ($line = 0; $line < self::LINES_ABOVE && max($counts) === 0 && ($first = fgets($file, 65536)) !== false; $line++) {
            // A mark inside quotes belongs to a name.
            $names = (string) preg_replace('/"[^"]*"/', '', $first);
            $counts = array_map(static fn (string $separator): int => substr_count($names, $separator), self::SEPARATORS);
        }

        fclose($file);

        return self::SEPARATORS[(int) array_search(max($counts), $counts, true)];
    }

    /**
     * @param  array<int, true>  $unworked  the columns whose formula has no result in the file
     * @return list<string>
     */
    private static function cells(Row $row, bool $withTimes, array $unworked): array
    {
        $cells = array_values($row->getCells());

        return array_map(static function ($cell, int $at) use ($withTimes, $unworked): string {
            // The library tells a result that is not there as a nought. Nothing is there.
            if (isset($unworked[$at])) {
                return '';
            }

            // A formula is never worked out here: what the spreadsheet last wrote beside it is read.
            $value = $cell instanceof FormulaCell ? $cell->getComputedValue() : $cell->getValue();

            return match (true) {
                $value === null => '',
                is_bool($value) => $value ? 'true' : 'false',
                $value instanceof DateTimeInterface => $value->format($withTimes && $value->format('His') !== '000000' ? 'Y-m-d H:i:s' : 'Y-m-d'),
                is_string($value) => trim($value),
                // Written the shortest way that reads back as the same number, which is the way the
                // file has it.
                default => (string) json_encode($value),
            };
        }, $cells, array_keys($cells));
    }

    /** A workbook is a zip, and a small zip can unpack to something enormous. */
    private static function unpacksToSomethingSane(string $path): bool
    {
        $zip = new ZipArchive;

        if ($zip->open($path, ZipArchive::RDONLY) !== true) {
            return false;
        }

        $size = 0;

        for ($at = 0; $at < $zip->numFiles; $at++) {
            $size += (int) ($zip->statIndex($at)['size'] ?? 0);
        }

        $zip->close();

        return $size <= self::MOST_UNPACKED;
    }
}
