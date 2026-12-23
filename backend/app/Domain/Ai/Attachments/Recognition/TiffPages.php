<?php

declare(strict_types=1);

namespace App\Domain\Ai\Attachments\Recognition;

/** How many pages a TIFF holds and how large each is. A scanner or a fax puts a whole letter in one. */
final class TiffPages
{
    /** More than any limit on pages, and an end to a file whose pages point at one another. */
    private const MOST = 1000;

    private const WIDTH = 256;

    private const HEIGHT = 257;

    private const AS_SHORT = 3;

    /** @return list<array{int, int}> width and height of each page. None where the file is not a TIFF or is damaged */
    public static function sizes(string $path): array
    {
        $file = @fopen($path, 'rb');

        if ($file === false) {
            return [];
        }

        try {
            $head = (string) fread($file, 8);
            $order = ["II*\0" => ['v', 'V'], "MM\0*" => ['n', 'N']][substr($head, 0, 4)] ?? null;

            return $order === null || strlen($head) < 8 ? [] : self::walk($file, $order, unpack($order[1], $head, 4)[1]);
        } finally {
            fclose($file);
        }
    }

    /**
     * @param  resource  $file
     * @param  array{string, string}  $order  how two and how four bytes are read
     * @return list<array{int, int}>
     */
    private static function walk($file, array $order, int $at): array
    {
        [$short, $long] = $order;
        $sizes = [];

        while ($at > 0 && count($sizes) < self::MOST) {
            if (fseek($file, $at) !== 0 || strlen($entries = (string) fread($file, 2)) < 2) {
                break;
            }

            $entries = unpack($short, $entries)[1];
            $table = (string) stream_get_contents($file, 12 * $entries + 4);

            if (strlen($table) < 12 * $entries + 4) {
                break;
            }

            $found = [];

            for ($i = 0; $i < $entries; $i++) {
                ['tag' => $tag, 'as' => $as] = unpack("{$short}tag/{$short}as", $table, 12 * $i);
                $found[$tag] = unpack($as === self::AS_SHORT ? $short : $long, $table, 12 * $i + 8)[1];
            }

            $sizes[] = [$found[self::WIDTH] ?? 0, $found[self::HEIGHT] ?? 0];
            $at = unpack($long, $table, 12 * $entries)[1];
        }

        return $sizes;
    }
}
