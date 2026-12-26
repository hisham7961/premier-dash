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
        $wide = count($headings);

        foreach ($this->read($path) as $row) {
            if ($row['sheet'] !== $sheet || $row['line'] <= $at) {
                continue;
            }

            $ceiling->row($row['line']);
            $cells = $row['cells'];

            // What stands beside the table, under no name, belongs to no column.
            yield $row['line'] => array_combine($headings, count($cells) === $wide ? $cells : array_slice(array_pad($cells, $wide, ''), 0, $wide));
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
