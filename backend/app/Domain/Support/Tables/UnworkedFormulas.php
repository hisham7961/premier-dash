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

    /** @return array<int, array<int, array<int, true>>> by sheet in the order of the workbook, counted from one, then by line, then by column counted from nought */
    public static function in(string $path): array
    {
        $zip = new ZipArchive;

        if ($zip->open($path, ZipArchive::RDONLY) !== true) {
            return [];
        }

        $found = [];

        try {
            foreach (self::sheets($zip) as $at => $name) {
                $part = $zip->getStream($name);

                if ($part !== false) {
                    $found[$at] = [];
                    self::look($part, $found[$at]);
                }
            }
        } finally {
            $zip->close();
        }

        return $found;
    }

    /**
     * The parts that hold the sheets, in the order a person sees them. What a sheet is called says nothing of its place.
     *
     * @return array<int, string> from one on
     */
    private static function sheets(ZipArchive $zip): array
    {
        $parts = [];

        foreach (self::elements((string) $zip->getFromName('xl/_rels/workbook.xml.rels'), 'Relationship') as $one) {
            $target = $one['Target'] ?? '';
            $parts[$one['Id'] ?? ''] = str_starts_with($target, '/') ? substr($target, 1) : 'xl/'.$target;
        }

        $sheets = [];

        foreach (self::elements((string) $zip->getFromName('xl/workbook.xml'), 'sheet') as $at => $one) {
            $id = array_find($one, static fn (string $value, string $name): bool => str_ends_with($name, ':id'));
            $sheets[$at + 1] = $parts[$id ?? ''] ?? '';
        }

        return array_filter($sheets, static fn (string $name): bool => $name !== '');
    }

    /** @return list<array<string, string>> the attributes of each element of one name */
    private static function elements(string $xml, string $name): array
    {
        preg_match_all('/<(?:\w+:)?'.$name.'\b([^>]*)>/', $xml, $found);

        return array_map(static function (string $its): array {
            preg_match_all('/([\w:]+)\s*=\s*(?:"([^"]*)"|\'([^\']*)\')/', $its, $pairs, PREG_SET_ORDER);

            return array_combine(array_column($pairs, 1), array_map(static fn (array $pair): string => html_entity_decode($pair[3] ?? $pair[2], ENT_QUOTES | ENT_XML1), $pairs));
        }, $found[1]);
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
