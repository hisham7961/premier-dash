<?php

declare(strict_types=1);

namespace App\Domain\Connect\Files;

use App\Domain\Support\Tables\NotATable;
use App\Domain\Support\Tables\TableFile;
use Generator;

/**
 * A table with its headings, whichever way it was saved: a row at a time, each cell under the name of its column.
 *
 * Banks and platforms put a title, an account and some days above the table. The line of the headings is the first one
 * that is as wide as the table and holds only words; whoever sees that another one is meant says which.
 */
final readonly class Table
{
    private const LOOKED_AT = 60;

    /** Under this name a line says what is wrong with all of it. No column can be called so. */
    public const WRONG = "\0wrong";

    public function __construct(private string $format, private ?int $headingsAt = null, private ?int $sheet = null) {}

    /** @return array{line: int, sheet: int, headings: list<string>} */
    public function headings(string $path): array
    {
        $looked = [];
        $sheet = $this->sheet;

        foreach ($this->read($path) as $row) {
            if ($this->sheet === null && $sheet !== null && $row['sheet'] !== $sheet && count($looked) > 1) {
                break;
            }

            if ($this->sheet !== null && $row['sheet'] !== $this->sheet) {
                continue;
            }

            // A sheet with one line is a cover, and the table is on the next.
            $looked = $sheet === $row['sheet'] ? $looked : [];
            $sheet = $row['sheet'];
            $looked[] = $row;

            if ($this->headingsAt === null ? count($looked) >= self::LOOKED_AT : $row['line'] >= $this->headingsAt) {
                break;
            }
        }

        if ($looked === []) {
            throw new FileRefused(FileRefused::EMPTY);
        }

        $found = $this->headingsAt === null
            ? self::widestOfWords($looked)
            : array_find($looked, fn (array $row): bool => $row['line'] === $this->headingsAt);

        return $found === null ? throw new FileRefused(FileRefused::NO_HEADINGS) : ['line' => $found['line'], 'sheet' => $found['sheet'], 'headings' => self::named($found['cells'])];
    }

    /** @return Generator<int, array<string, string>> */
    public function rows(string $path): Generator
    {
        ['line' => $at, 'sheet' => $sheet, 'headings' => $headings] = $this->headings($path);
        $ceiling = new Ceiling;
        $this->format === Format::CSV && self::isClosed($path);
        $wide = count($headings);

        foreach ($this->read($path) as $row) {
            if ($row['sheet'] !== $sheet || $row['line'] <= $at) {
                continue;
            }

            $ceiling->row($row['line']);
            $cells = $row['cells'];

            // What stands beside a table of a workbook, under no name, belongs to no column.
            $named = array_combine($headings, count($cells) === $wide ? $cells : array_slice(array_pad($cells, $wide, ''), 0, $wide));
            $wrong = $this->format === Format::CSV ? $this->wrongWith($cells, $wide, $separator ??= TableFile::separator($path)) : null;

            yield $row['line'] => $wrong === null ? $named : [...$named, self::WRONG => $wrong];
        }
    }

    /**
     * The other sheets that hold a table of their own. None where somebody said which sheet it is.
     *
     * @return list<int> counted from one
     */
    public function otherSheets(string $path, int $chosen): array
    {
        $rows = [];

        foreach ($this->sheet !== null ? [] : $this->read($path) as $row) {
            if ($row['sheet'] !== $chosen && count(array_filter($row['cells'], static fn (string $cell): bool => $cell !== '')) > 1) {
                $rows[$row['sheet']] = ($rows[$row['sheet']] ?? 0) + 1;
            }
        }

        return array_keys(array_filter($rows, static fn (int $many): bool => $many > 1));
    }

    /**
     * In plain text a mark that is missing or one too many moves everything after it. A line with more cells than there
     * are columns was cut within one, and a cell that holds whole lines swallowed them.
     *
     * @param  list<string>  $cells
     */
    private function wrongWith(array $cells, int $wide, string $separator): ?string
    {
        if (count($cells) > $wide && implode('', array_slice($cells, $wide)) !== '') {
            return 'more_cells_than_columns';
        }

        if (! str_contains(implode('', $cells), "\n")) {
            return null;
        }

        $isALine = static fn (string $said): bool => $wide > 1 && substr_count($said, $separator) >= max(1, $wide - 2);

        return array_any($cells, static fn (string $cell): bool => str_contains($cell, "\n") && array_any(array_slice(explode("\n", $cell), 1), $isALine)) ? 'lines_run_together' : null;
    }

    /**
     * A quotation mark that is never closed takes all lines after it for one cell, and none of them would be missed.
     *
     * @throws FileRefused
     */
    private static function isClosed(string $path): void
    {
        $file = @fopen($path, 'rb');

        if ($file === false) {
            return;
        }

        try {
            $marks = 0;

            while (! feof($file)) {
                $marks += substr_count((string) fread($file, 1024 * 1024), '"');
            }

            if ($marks === 0) {
                return;
            }

            rewind($file);
            $between = preg_quote(TableFile::separator($path), '/');
            [$line, $openSince] = [0, null];

            while (($said = fgets($file)) !== false) {
                $line++;

                if ($openSince !== null) {
                    if (preg_match('/^(?:[^"]|"")*+"/', $said, $its) !== 1) {
                        continue;
                    }

                    [$said, $openSince] = ['x'.substr($said, strlen($its[0])), null];
                }

                // Only a mark at the beginning of a cell opens it. One within a word is a letter of it.
                $said = (string) preg_replace('/(^|'.$between.')[ \t]*"(?:[^"]|"")*+"/', '$1', $said);
                preg_match('/(?:^|'.$between.')[ \t]*"/', $said) === 1 && $openSince = $line;
            }

            if ($openSince !== null) {
                throw new FileRefused(FileRefused::QUOTE_LEFT_OPEN, $openSince);
            }
        } finally {
            fclose($file);
        }
    }

    /** @return Generator<int, array{sheet: int, line: int, cells: list<string>}> */
    private function read(string $path): Generator
    {
        try {
            foreach (TableFile::rows($path, $this->format, withTimes: true) as $row) {
                if (count($row['cells']) > Ceiling::MOST_COLUMNS) {
                    throw new FileRefused(FileRefused::TOO_MANY_COLUMNS, $row['line']);
                }

                foreach ($row['cells'] as $cell) {
                    if (strlen($cell) > Ceiling::LONGEST_CELL) {
                        // A quotation mark that is never closed takes everything after it for one cell.
                        throw new FileRefused(FileRefused::CELL_TOO_LONG, $row['line']);
                    }
                }

                yield $row;
            }
        } catch (NotATable $broken) {
            throw new FileRefused($broken->problem === NotATable::LETTERS ? FileRefused::LETTERS : FileRefused::BROKEN, null, $broken);
        }
    }

    /**
     * @param  list<array{sheet: int, line: int, cells: list<string>}>  $rows
     * @return ?array{sheet: int, line: int, cells: list<string>}
     */
    private static function widestOfWords(array $rows): ?array
    {
        $wide = max(array_map(static fn (array $row): int => count(array_filter($row['cells'], static fn (string $cell): bool => $cell !== '')), $rows));

        return array_find($rows, static function (array $row) use ($wide): bool {
            $said = array_filter($row['cells'], static fn (string $cell): bool => $cell !== '');

            return count($said) >= 2 && count($said) * 10 >= $wide * 6 && array_all($said, static fn (string $cell): bool => preg_match('/\p{L}/u', $cell) === 1 && preg_match('/^[\d.,:\/\s-]+(?:AM|PM|[A-Z]{3})?$/u', $cell) !== 1);
        });
    }

    /**
     * Two columns of one name are two columns, and one without a name goes by its place.
     *
     * @param  list<string>  $cells
     * @return list<string>
     */
    private static function named(array $cells): array
    {
        $names = [];

        while ($cells !== [] && end($cells) === '') {
            array_pop($cells);
        }

        foreach ($cells as $at => $cell) {
            $name = mb_substr(trim((string) preg_replace('/\s+/u', ' ', $cell)), 0, 120) ?: 'column '.($at + 1);

            for ($again = 2, $tried = $name; in_array($tried, $names, true); $again++) {
                $tried = "{$name} ({$again})";
            }

            $names[] = $tried;
        }

        return $names;
    }
}
