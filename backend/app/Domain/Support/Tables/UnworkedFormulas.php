<?php

declare(strict_types=1);

namespace App\Domain\Support\Tables;

use ZipArchive;

/**
 * The cells of a workbook that hold a formula and no result.
 *
 * A program that writes a workbook without working it out leaves the result away, and the library that reads one
 * tells it as the number zero. That would be an amount nobody ever had, so whoever reads a table asks here first and
 * takes such a cell for empty. A cell is found by its place alone: where two sheets differ in it, it is empty in both.
 */
final class UnworkedFormulas
{
    private const PIECE = 1024 * 1024;

    /** A cell longer than this is none, and what stands before it is let go. */
    private const LONGEST_CELL = 256 * 1024;

    /** @return array<int, array<int, true>> by line, then by column counted from nought */
    public static function in(string $path): array
    {
        $zip = new ZipArchive;

        if ($zip->open($path, ZipArchive::RDONLY) !== true) {
            return [];
        }

        $found = [];

        try {
            for ($at = 0; $at < $zip->numFiles; $at++) {
                $name = (string) $zip->getNameIndex($at);
                $part = str_starts_with($name, 'xl/worksheets/') && str_ends_with($name, '.xml') ? $zip->getStreamIndex($at) : false;

                if ($part !== false) {
                    self::look($part, $found);
                }
            }
        } finally {
            $zip->close();
        }

        return $found;
    }

    /**
     * @param  resource  $part
     * @param  array<int, array<int, true>>  $found
     */
    private static function look($part, array &$found): void
    {
        $rest = '';

        while (($more = (string) stream_get_contents($part, self::PIECE)) !== '') {
            $cells = explode('</c>', $rest.$more);
            $rest = substr((string) array_pop($cells), -self::LONGEST_CELL);

            foreach ($cells as $cell) {
                if (! str_contains($cell, '<f') || str_contains($cell, '<v>') || str_contains($cell, '<v ')) {
                    continue;
                }

                if (preg_match('/<c\b[^>]*\br="([A-Z]{1,3})(\d{1,7})"[^>]*>(?:(?!<c\b).)*<f/s', $cell, $place) === 1) {
                    $found[(int) $place[2]][self::column($place[1])] = true;
                }
            }
        }
    }

    private static function column(string $letters): int
    {
        return array_reduce(str_split($letters), static fn (int $before, string $letter): int => $before * 26 + ord($letter) - 64, 0) - 1;
    }
}
