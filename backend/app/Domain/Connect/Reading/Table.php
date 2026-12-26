<?php

declare(strict_types=1);

namespace App\Domain\Connect\Reading;

use App\Domain\Connect\Contracts\Refused;
use SplTempFileObject;

/** A table told as text, into rows by the names of its head. Everything in it is text: no formula, no link, no guess at a kind. */
final class Table
{
    public const MOST_ROWS = 200_000;

    private const ENCODINGS = ['utf-8', 'windows-1256', 'windows-1252', 'iso-8859-1', 'utf-16'];

    /**
     * @param  array<string, mixed>  $how
     * @return list<string>
     */
    public static function head(string $text, array $how = []): array
    {
        return self::read($text, $how, 0)[0];
    }

    /**
     * @param  array<string, mixed>  $how  `separator`, `encoding`, `skip` (lines before the head)
     * @return list<array<string, string>>
     */
    public static function rows(string $text, array $how = []): array
    {
        return self::read($text, $how, self::MOST_ROWS)[1];
    }

    /**
     * @param  array<string, mixed>  $how
     * @return array{0: list<string>, 1: list<array<string, string>>}
     */
    private static function read(string $text, array $how, int $most): array
    {
        $encoding = strtolower((string) ($how['encoding'] ?? 'utf-8'));
        $text = in_array($encoding, self::ENCODINGS, true) && $encoding !== 'utf-8' ? (string) mb_convert_encoding($text, 'UTF-8', $encoding) : $text;
        $text = str_starts_with($text, "\xEF\xBB\xBF") ? substr($text, 3) : $text;

        if (! mb_check_encoding($text, 'UTF-8')) {
            throw new Refused(Refused::NOT_AN_ANSWER, 'encoding');
        }

        $file = new SplTempFileObject(8 * 1_048_576);
        $file->fwrite($text);
        $file->rewind();
        $file->setFlags(SplTempFileObject::READ_CSV);
        $file->setCsvControl((string) ($how['separator'] ?? ','), '"', '');
        [$head, $rows, $skip] = [null, [], (int) ($how['skip'] ?? 0)];

        foreach ($file as $line) {
            if (! is_array($line) || $line === [null] || $line === ['']) {
                continue;
            }

            if ($skip-- > 0) {
                continue;
            }

            $line = array_map(static fn (?string $cell): string => trim((string) $cell), $line);

            if ($head === null) {
                $head = $line;

                if (count(array_unique($head)) !== count($head)) {
                    throw new Refused(Refused::NOT_AN_ANSWER, 'other_shape');
                }

                if ($most === 0) {
                    break;
                }

                continue;
            }

            // A line that is shorter or longer than the head was cut off or holds a sign of the table: which cell is which is not known.
            if (count($line) !== count($head)) {
                throw new Refused(Refused::NOT_AN_ANSWER, 'cut_off');
            }

            if (count($rows) >= $most) {
                throw new Refused(Refused::NOT_AN_ANSWER, 'too_large');
            }

            $rows[] = array_combine($head, $line);
        }

        return [$head ?? [], $rows];
    }
}
