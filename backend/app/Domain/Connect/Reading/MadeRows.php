<?php

declare(strict_types=1);

namespace App\Domain\Connect\Reading;

use App\Domain\Connect\Contracts\Refused;
use App\Domain\Connect\Files\Ceiling;
use App\Domain\Connect\Files\FileRefused;
use App\Domain\Connect\Files\Format;
use App\Domain\Connect\Files\Table;
use App\Domain\Connect\Manifest\Made;
use Generator;
use JsonException;

/**
 * The rows of a report that was made, one after the other out of its file. It is the report that was asked for when it has
 * the columns and is of the days. What stands under its last day, a sum or a line of the provider, is no row where the
 * manifest says how it begins; any other line without a day may be a day in another form, and then nothing of it is taken.
 */
final readonly class MadeRows
{
    private const PIECE = 65_536;

    public function __construct(private Made $made, private string $path, private ?string $from, private ?string $to) {}

    /**
     * Looks through it once to its end.
     *
     * @throws Refused where it is not what was asked for, as a whole
     */
    public function isWhole(): void
    {
        foreach ($this->rows() as $row) {
            // Taken one by one; what is wrong with any of them is said while they come.
        }
    }

    /** @return Generator<int, list<array{0: array<string, mixed>, 1: list<mixed>}>> at least one part, which may be empty */
    public function inParts(int $size, int $done): Generator
    {
        $part = [];
        $nth = 0;

        foreach ($this->rows() as $row) {
            if ($nth++ < $done) {
                continue;
            }

            $part[] = [$row, []];

            if (count($part) === $size) {
                yield $part;
                $part = [];
            }
        }

        yield $part;
    }

    /** @return Generator<int, array<string, mixed>> */
    private function rows(): Generator
    {
        $isOver = false;

        try {
            foreach ($this->made->as === 'csv' ? $this->table() : $this->things() as $row) {
                array_diff($this->made->columns, array_map(strval(...), array_keys($row))) === [] || throw new Refused(Refused::NOT_AN_ANSWER, 'other_columns');

                if ($this->made->day === null) {
                    yield $row;

                    continue;
                }

                $day = $row[$this->made->day];

                if (! is_string($day) || preg_match('/^\d{4}-\d{2}-\d{2}$/D', $day) !== 1) {
                    $isOver = is_string($day) && array_any($this->made->below, static fn (string $begins): bool => str_starts_with($day, $begins))
                        ? true : throw new Refused(Refused::NOT_AN_ANSWER, 'other_shape');

                    continue;
                }

                // A row behind the sums would be of another table.
                $isOver && throw new Refused(Refused::NOT_AN_ANSWER, 'other_shape');

                if (($this->from !== null && $day < $this->from) || ($this->to !== null && $day > $this->to)) {
                    throw new Refused(Refused::NOT_AN_ANSWER, 'other_days');
                }

                yield $row;
            }
        } catch (FileRefused $broken) {
            throw new Refused(Refused::NOT_AN_ANSWER, in_array($broken->why, [FileRefused::TOO_MANY_ROWS, FileRefused::TOO_LONG], true) ? 'too_large' : 'other_shape');
        }
    }

    /** @return Generator<int, array<string, mixed>> */
    private function table(): Generator
    {
        $table = new Table(Format::CSV, headingsAt: 1);
        // Without a row under them, only the headings say that it is this report.
        array_diff($this->made->columns, $table->headings($this->path)['headings']) === [] || throw new Refused(Refused::NOT_AN_ANSWER, 'other_columns');

        foreach ($table->rows($this->path) as $row) {
            isset($row[Table::WRONG]) && throw new Refused(Refused::NOT_AN_ANSWER, 'cut_off');

            yield $row;
        }
    }

    /**
     * One thing on each line, or a list of them. Read piece by piece, for a list of a whole account is long.
     *
     * @return Generator<int, array<string, mixed>>
     */
    private function things(): Generator
    {
        $file = fopen($this->path, 'rb');
        $ceiling = new Ceiling;
        // Where the thing that is being read began, how deep it is and whether a text is open.
        [$text, $at, $deep, $begins, $isText, $isList, $isClosed, $nth] = ['', 0, 0, 0, false, null, false, 0];

        try {
            while (true) {
                $more = (string) fread($file, self::PIECE);
                $text .= $more;
                $long = strlen($text);

                while ($at < $long) {
                    if ($isText) {
                        $at += strcspn($text, '"\\', $at);

                        if ($at >= $long || ($text[$at] === '\\' && $at + 1 >= $long)) {
                            break;
                        }

                        $isText = $text[$at] === '\\';
                        $at += $isText ? 2 : 1;

                        continue;
                    }

                    if ($deep === 0) {
                        $at += strspn($text, $isList === false ? " \t\r\n" : " \t\r\n,", $at);
                        $next = $text[$at] ?? null;

                        if ($next === null) {
                            break;
                        }

                        if ($next === '[' && $isList === null) {
                            $isList = true;
                            $at++;

                            continue;
                        }

                        if ($next === ']' && $isList === true && ! $isClosed) {
                            $isClosed = true;
                            $at++;

                            continue;
                        }

                        $next === '{' && ! $isClosed || throw new Refused(Refused::NOT_AN_ANSWER, 'other_shape');
                        $isList ??= false;
                        [$begins, $deep] = [$at, 1];
                        $at++;

                        continue;
                    }

                    $at += strcspn($text, '{}"', $at);

                    if ($at >= $long) {
                        break;
                    }

                    $isText = $text[$at] === '"';
                    $deep += ['{' => 1, '}' => -1, '"' => 0][$text[$at]];
                    $at++;

                    if ($deep === 0) {
                        $ceiling->row(++$nth);

                        yield $nth => self::told(substr($text, $begins, $at - $begins));
                    }
                }

                // Only what is still being read is kept.
                $cut = $deep === 0 ? min($at, $long) : $begins;
                [$text, $at, $begins] = [substr($text, $cut), $at - $cut, 0];
                strlen($text) > 16 * Ceiling::LONGEST_CELL && throw new Refused(Refused::NOT_AN_ANSWER, 'other_shape');

                if ($more === '' && feof($file)) {
                    break;
                }
            }
        } finally {
            fclose($file);
        }

        // Nothing at all is not the same as a list with nothing in it, nor as a report without an address.
        $isList === null && throw new Refused(Refused::NOT_AN_ANSWER, 'empty');
        $deep === 0 && ($isList !== true || $isClosed) || throw new Refused(Refused::NOT_AN_ANSWER, 'cut_off');
    }

    /** @return array<string, mixed> */
    private static function told(string $one): array
    {
        try {
            return (array) Exact::json($one);
        } catch (JsonException) {
            throw new Refused(Refused::NOT_AN_ANSWER, 'cut_off');
        }
    }
}
