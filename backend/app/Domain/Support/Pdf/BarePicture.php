<?php

declare(strict_types=1);

namespace App\Domain\Support\Pdf;

/**
 * A photograph with what is seen of it, and nothing that was written beside it.
 *
 * A telephone notes in the file where and when a picture was taken, whose telephone it was and how it
 * was held. It keeps a small one of its own in there, which can still show what was cut off or painted
 * over later, and can put a film behind its end. The file is written anew from the parts the picture
 * itself is made of. Those are copied as they are, so nothing of what is seen is lost.
 */
final class BarePicture
{
    private const BEGINS = "\xFF\xD8";

    private const ENDS = "\xFF\xD9";

    /** The second byte of what a JPEG is drawn with: its size and colours, its tables and its scans. */
    private const DRAWN_WITH = '~[\xC0-\xCF\xDA-\xDF]~';

    /** What means nothing outside a scan, and has no length. */
    private const STANDS_ALONE = '~[\x00\x01\xD0-\xD8]~';

    private const SCAN = "\xDA";

    /** A mark within a scan that is not one of those a scan is written with. */
    private const NOT_ITS_OWN = '~\xFF+[^\x00\xD0-\xD7\xFF]~';

    /** What a JPEG 2000 can hold beside its picture, by the name of the box it is in. */
    private const BESIDE_IT = ['jp2i', 'uinf', 'uuid', 'xml '];

    /** @throws PdfRefused where it is not a picture */
    public static function jpeg(string $bytes): string
    {
        $end = strlen($bytes);
        $at = strpos($bytes, self::BEGINS);
        $at = $at === false ? $end : $at + 2;
        $out = '';
        $isDrawn = false;

        // Part after part, each with its length, past whatever stands between two of them.
        while ($at < $end && ($at = strpos($bytes, "\xFF", $at)) !== false) {
            $at += strspn($bytes, "\xFF", $at);
            $kind = $bytes[$at++] ?? self::ENDS[1];

            if ($kind === self::ENDS[1]) {
                break;
            }

            if (preg_match(self::STANDS_ALONE, $kind) === 1) {
                continue;
            }

            $long = $end - $at < 2 ? 0 : (int) unpack('n', $bytes, $at)[1];

            if ($long < 2) {
                break;
            }

            $part = self::kept($kind, substr($bytes, $at + 2, $long - 2));
            $out .= $part === null ? '' : "\xFF".$kind.pack('n', strlen($part) + 2).$part;
            $at += $long;

            if ($kind === self::SCAN && $at < $end) {
                // The scan itself has no length. It ends where a mark stands that is none of its own.
                $stops = preg_match(self::NOT_ITS_OWN, $bytes, $found, PREG_OFFSET_CAPTURE, $at) === 1 ? $found[0][1] : $end;
                $out .= substr($bytes, $at, $stops - $at);
                [$at, $isDrawn] = [$stops, true];
            }
        }

        return $isDrawn ? self::BEGINS.$out.self::ENDS : throw PdfRefused::damaged();
    }

    public static function jpeg2000(string $bytes): string
    {
        // One that has no boxes is the picture and nothing else.
        if (substr($bytes, 4, 4) !== 'jP  ') {
            return $bytes;
        }

        $out = '';

        for ($at = 0, $end = strlen($bytes); $at + 8 <= $end; $at += $long) {
            $long = (int) unpack('N', $bytes, $at)[1];
            $long = match (true) {
                $long === 0 => $end - $at,
                $long === 1 && $at + 16 <= $end => (int) unpack('J', $bytes, $at + 8)[1],
                default => $long,
            };

            if ($long < 8) {
                throw PdfRefused::damaged();
            }

            $out .= in_array(substr($bytes, $at + 4, 4), self::BESIDE_IT, true) ? '' : substr($bytes, $at, $long);
        }

        return $out;
    }

    /**
     * What is kept of one part. Of the two that say how the colours are meant only that is kept, because a
     * small picture can stand behind it.
     */
    private static function kept(string $kind, string $part): ?string
    {
        return match (true) {
            preg_match(self::DRAWN_WITH, $kind) === 1 => $part,
            $kind === "\xE0" && strlen($part) >= 14 && str_starts_with($part, "JFIF\0") => substr($part, 0, 12)."\0\0",
            $kind === "\xEE" && strlen($part) >= 12 && str_starts_with($part, 'Adobe') => substr($part, 0, 12),
            default => null,
        };
    }
}
