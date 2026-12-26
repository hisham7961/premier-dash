<?php

declare(strict_types=1);

namespace App\Domain\Connect\Files;

use App\Domain\Connect\Contracts\ReadsAFile;
use Generator;
use JsonException;

/**
 * A list of rows as JSON: a bare list, one list under a name, or one row on each line. A row is read by itself, so a
 * long file never stands in memory as a whole. What stands inside another thing goes by both names, with a dot between.
 */
final class Json implements ReadsAFile
{
    /** @return Generator<int, array<string, string>> */
    public function rows(string $path): Generator
    {
        $text = (string) file_get_contents($path);
        $ceiling = new Ceiling;
        $begins = $this->listIn($text);
        $isBare = $begins === null;
        $at = $begins ?? 0;
        $line = 1 + substr_count($text, "\n", 0, $at);

        while (true) {
            $skipped = strspn($text, " \t\r\n,", $at);
            $line += substr_count($text, "\n", $at, $skipped);
            $at += $skipped;
            $next = $text[$at] ?? null;

            if ($next === null) {
                return $isBare ? null : throw new FileRefused(FileRefused::CUT_OFF, $line);
            }

            if ($next === ']' && ! $isBare) {
                $this->nothingLost(substr($text, $at + 1), $line);

                return null;
            }

            if ($next !== '{') {
                throw new FileRefused(FileRefused::BROKEN, $line);
            }

            $ends = $this->endOf($text, $at, $line);
            $one = substr($text, $at, $ends - $at);
            $ceiling->row($line);

            try {
                $read = json_decode($one, true, 8, JSON_THROW_ON_ERROR | JSON_BIGINT_AS_STRING);
            } catch (JsonException $broken) {
                throw new FileRefused($broken->getCode() === JSON_ERROR_DEPTH ? FileRefused::TOO_DEEP : FileRefused::BROKEN, $line, $broken);
            }

            yield $line => $this->flat($read, $line);

            $line += substr_count($one, "\n");
            $at = $ends;
        }
    }

    /** Where the rows begin, or null where they follow each other without a list around them. */
    private function listIn(string $text): ?int
    {
        if (preg_match('/^\s*\[/', $text, $found) === 1) {
            return strlen($found[0]);
        }

        // One thing with one list in it, whose name says what it is. Another thing before it is let pass, a list is not.
        return preg_match('/^\s*\{(?:\s*"[^"\\\\]{1,80}"\s*:\s*(?:"(?:[^"\\\\]|\\\\.){0,500}"|-?[\d.eE+-]+|true|false|null)\s*,)*\s*"[^"\\\\]{1,80}"\s*:\s*\[(?=\s*[{\]])/', $text, $found) === 1
            && preg_match('/^\s*\{[^\n]*\}\s*\n\s*\{/', $text) !== 1 ? strlen($found[0]) : null;
    }

    /** What stands behind the list may name how many there are, and nothing that holds more rows. */
    private function nothingLost(string $rest, int $line): void
    {
        if (preg_match('/[\[{]/', (string) preg_replace('/"(?:[^"\\\\]|\\\\.)*"/', '""', $rest)) === 1) {
            throw new FileRefused(FileRefused::BROKEN, $line);
        }
    }

    private function endOf(string $text, int $at, int $line): int
    {
        for ($deep = 0, $length = strlen($text), $from = $at; $at < $length; $at++) {
            $at += strcspn($text, '{}"', $at);

            switch ($text[$at] ?? null) {
                case '{':
                    $deep++;

                    break;

                case '}':
                    if (--$deep === 0) {
                        return $at + 1;
                    }

                    break;

                case '"':
                    for ($at++; $at < $length && $text[$at] !== '"'; $at++) {
                        $at += strcspn($text, '"\\', $at);

                        if (($text[$at] ?? '') === '"') {
                            break;
                        }

                        $at++;
                    }
            }

            if ($at - $from > 16 * Ceiling::LONGEST_CELL) {
                throw new FileRefused(FileRefused::CELL_TOO_LONG, $line);
            }
        }

        throw new FileRefused(FileRefused::CUT_OFF, $line);
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, string>
     */
    private function flat(array $row, int $line, string $before = ''): array
    {
        $flat = [];

        foreach ($row as $name => $value) {
            $flat += match (true) {
                is_array($value) && ! array_is_list($value) => $this->flat($value, $line, $before.$name.'.'),
                // A list inside a row is no cell. It is told as a column that nothing is taken from.
                is_array($value) => [$before.$name => ''],
                is_bool($value) => [$before.$name => $value ? 'true' : 'false'],
                is_string($value) => [$before.$name => trim($value)],
                $value === null => [$before.$name => ''],
                default => [$before.$name => (string) json_encode($value)],
            };

            if (count($flat) > Ceiling::MOST_COLUMNS) {
                throw new FileRefused(FileRefused::TOO_MANY_COLUMNS, $line);
            }
        }

        return $flat;
    }
}
