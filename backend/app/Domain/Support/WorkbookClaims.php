<?php

declare(strict_types=1);

namespace App\Domain\Support;

use ZipArchive;

/**
 * What a workbook says of its own size, asked before anything makes room for it.
 *
 * A few places in a workbook carry a number that a reader takes at its word: how many columns a row of an
 * `.xlsx` reaches over, how often a cell of an `.ods` is repeated, how many spaces stand behind one mark.
 * A file of a few kilobytes can claim a thousand million of each. The library that opens workbooks here
 * keeps to limits of its own (GHSA-84qc-g7hh-cwgg) and cuts a claim down to them. Here such a file is refused
 * as a whole and said to be so: whoever hands the library a file somebody brought asks here first.
 *
 * The parts are read as text and not as XML: no more than two pieces are in memory at a time, and what
 * cannot be read that way is refused instead of trusted.
 */
final class WorkbookClaims
{
    /** What a sheet of either kind has at most. */
    private const MOST_COLUMNS = 16_384;

    private const MOST_ROWS = 2_097_152;

    /** What a cell holds at most, which is also the most one mark can stand for. */
    private const MOST_SPACES_AT_ONCE = 32_767;

    /** Over a whole part. A sheet with this many has nothing to say. */
    private const MOST_SPACES = 4_000_000;

    private const PIECE = 1024 * 1024;

    /** How far on from its name a number may stand, and how much of two pieces is looked at together. */
    private const REACH = 256;

    /** Whether opening it would make room for more than a workbook can hold. A file that is no archive is left to its reader. */
    public static function areAbsurd(string $path): bool
    {
        $zip = new ZipArchive;

        if ($zip->open($path, ZipArchive::RDONLY) !== true) {
            return false;
        }

        try {
            for ($at = 0; $at < $zip->numFiles; $at++) {
                $part = $zip->getStreamIndex($at);

                if ($part !== false && self::isAbsurd($part)) {
                    return true;
                }
            }

            return false;
        } finally {
            $zip->close();
        }
    }

    /** @param resource $part */
    private static function isAbsurd($part): bool
    {
        $piece = (string) stream_get_contents($part, self::PIECE);
        $begins = ltrim(str_starts_with($piece, "\xEF\xBB\xBF") ? substr($piece, 3) : $piece);

        // Two bytes to a letter, or a list of letters of its own: nothing below would be found in it.
        if (preg_match('/^(?:\xFF\xFE|\xFE\xFF|\x00|<\x00)/', $begins) === 1
            || (preg_match('/^<\?xml[^>]*?encoding\s*=\s*["\']([^"\']*)/i', $begins, $named) === 1
                && ! in_array(strtolower($named[1]), ['utf-8', 'us-ascii'], true))) {
            return true;
        }

        // A picture, or anything else that no reader of a sheet can take for one.
        if (! str_starts_with($begins, '<')) {
            return false;
        }

        $spaces = $columns = 0;

        while ($piece !== '') {
            $more = (string) stream_get_contents($part, self::PIECE);
            // What may go on in the next piece is looked at together with it.
            $looked = $more === '' ? strlen($piece) : max(0, strlen($piece) - self::REACH);

            if (self::claimsTooMuch($piece, $looked, $spaces, $columns)) {
                return true;
            }

            $piece = $more === '' ? '' : substr($piece, $looked).$more;
        }

        return false;
    }

    /**
     * @param  int  $looked  where the next piece takes over
     * @param  int  $spaces  counted over the part
     * @param  int  $columns  counted since the row began
     */
    private static function claimsTooMuch(string $piece, int $looked, int &$spaces, int &$columns): bool
    {
        // A document may give an attribute to every element without writing it there. No spreadsheet does.
        if (preg_match('/<!(?:ATTLIST|ENTITY)/', $piece) === 1) {
            return true;
        }

        preg_match_all(
            '/[\s"\'](spans|text:c|table:number-columns-repeated|table:number-rows-repeated)(?=[\s=])|<(table:table-row)(?=[\s>\/])/',
            $piece, $places, PREG_SET_ORDER | PREG_OFFSET_CAPTURE,
        );

        foreach ($places as $place) {
            [$name, $at] = $place[2] ?? $place[1];

            if ($at >= $looked) {
                break;
            }

            if ($name === 'table:table-row') {
                $columns = 0;

                continue;
            }

            $said = self::saidThere(substr($piece, $at + strlen($name), self::REACH));

            // Words, and no number of anything.
            if ($said === '') {
                continue;
            }

            foreach ($said === null ? [-1] : self::numbers($said) as $number) {
                $tooMuch = $number < 0 || match ($name) {
                    'spans' => $number > self::MOST_COLUMNS,
                    'text:c' => $number > self::MOST_SPACES_AT_ONCE || ($spaces += $number) > self::MOST_SPACES,
                    // Two tables may meet between one row and the next, each with columns of its own.
                    'table:number-columns-repeated' => $number > self::MOST_COLUMNS || ($columns += $number) > 4 * self::MOST_COLUMNS,
                    default => $number > self::MOST_ROWS,
                };

                if ($tooMuch) {
                    return true;
                }
            }
        }

        return false;
    }

    /** What stands in quotation marks behind a name. Nothing where it is no attribute, null where it does not end in reach. */
    private static function saidThere(string $after): ?string
    {
        if (preg_match('/^\s*=\s*(?|"([^"]*)"|\'([^\']*)\')/', $after, $found) === 1) {
            return trim($found[1]);
        }

        return preg_match('/^\s*(?:=\s*(?:["\'].*)?)?$/s', $after) === 1 ? null : '';
    }

    /** @return list<int> the numbers of it, and -1 for whatever is none */
    private static function numbers(string $said): array
    {
        return array_map(
            static fn (string $one): int => preg_match('/^\d{1,7}$/', $one) === 1 ? (int) $one : -1,
            preg_split('/[\s:]+/', $said, -1, PREG_SPLIT_NO_EMPTY) ?: [],
        );
    }
}
