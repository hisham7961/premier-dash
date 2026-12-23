<?php

declare(strict_types=1);

namespace App\Domain\Ai\Attachments\Recognition;

/**
 * A photograph as a PDF of one page, the right way up.
 *
 * A telephone keeps the picture as its sensor saw it and notes beside it how it was held. An engine that
 * opens the picture alone reads it lying on its side and finds fewer words. In a PDF the turn belongs to
 * the page, so whatever draws the page turns it, and brings a large photograph down to the size of
 * every other page.
 */
final class UprightPhotograph
{
    /** By the number a camera writes, the turn to the right in degrees. The mirrored ones no camera makes. */
    private const TURNS = [3 => 180, 6 => 90, 8 => 270];

    private const ORIENTATION = 0x0112;

    /** @return bool false where the picture is not one a PDF can carry as it is */
    public static function asPdf(string $photograph, string $pdf): bool
    {
        $size = @getimagesize($photograph);
        // Three colours or one. Four are for print, and programs disagree which way round they are.
        $colours = [1 => 'DeviceGray', 3 => 'DeviceRGB'][$size['channels'] ?? 3] ?? null;

        if ($size === false || $size[2] !== IMAGETYPE_JPEG || $colours === null) {
            return false;
        }

        [$width, $height] = $size;
        $turn = self::TURNS[self::orientation($photograph)] ?? 0;
        $picture = (string) file_get_contents($photograph);
        $draw = "{$width} 0 0 {$height} 0 0 cm /P Do";

        $objects = [
            '<</Type/Catalog/Pages 2 0 R>>',
            '<</Type/Pages/Kids[3 0 R]/Count 1>>',
            "<</Type/Page/Parent 2 0 R/MediaBox[0 0 {$width} {$height}]/Rotate {$turn}/Contents 4 0 R/Resources<</XObject<</P 5 0 R>>>>>>",
            '<</Length '.strlen($draw).">>stream\n{$draw}\nendstream",
            "<</Type/XObject/Subtype/Image/Width {$width}/Height {$height}/ColorSpace/{$colours}/BitsPerComponent 8/Filter/DCTDecode/Length "
                .strlen($picture).">>stream\n{$picture}\nendstream",
        ];

        $file = "%PDF-1.4\n";
        $table = "xref\n0 6\n0000000000 65535 f \n";

        foreach ($objects as $i => $object) {
            $table .= sprintf("%010d 00000 n \n", strlen($file));
            $file .= ($i + 1)." 0 obj\n{$object}\nendobj\n";
        }

        $start = strlen($file);

        return file_put_contents($pdf, $file.$table."trailer\n<</Size 6/Root 1 0 R>>\nstartxref\n{$start}\n%%EOF\n") !== false;
    }

    /** How the camera was held, out of what it wrote at the head of the file. 1 where it says nothing. */
    private static function orientation(string $photograph): int
    {
        $file = @fopen($photograph, 'rb');

        if ($file === false) {
            return 1;
        }

        try {
            fseek($file, 2);

            // Segment after segment, each with its length, until the picture itself begins.
            while (strlen($mark = (string) fread($file, 4)) === 4 && $mark[0] === "\xFF" && $mark[1] !== "\xDA") {
                $length = unpack('n', $mark, 2)[1] - 2;
                $segment = $length > 0 ? (string) fread($file, $length) : '';

                if ($mark[1] === "\xE1" && str_starts_with($segment, "Exif\0\0")) {
                    return self::orientationIn(substr($segment, 6));
                }
            }
        } finally {
            fclose($file);
        }

        return 1;
    }

    private static function orientationIn(string $table): int
    {
        [$short, $long] = str_starts_with($table, 'II') ? ['v', 'V'] : ['n', 'N'];

        if (strlen($table) < 10 || strlen($table) < ($at = unpack($long, $table, 4)[1]) + 2) {
            return 1;
        }

        for ($i = 0, $entries = unpack($short, $table, $at)[1]; $i < $entries; $i++) {
            $entry = substr($table, $at + 2 + 12 * $i, 12);

            if (strlen($entry) === 12 && unpack($short, $entry)[1] === self::ORIENTATION) {
                return unpack($short, $entry, 8)[1];
            }
        }

        return 1;
    }
}
