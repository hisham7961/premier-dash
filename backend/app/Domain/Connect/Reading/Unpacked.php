<?php

declare(strict_types=1);

namespace App\Domain\Connect\Reading;

use App\Domain\Connect\Contracts\Refused;
use App\Domain\Connect\Manifest\Made;
use ZipArchive;

/**
 * Opens a packed report piece by piece. A small file can be a huge one, so it stops at a length, and at so many times what
 * it was packed to, before more of it is written down. Its end is held to the sum it carries: half a report is none.
 */
final class Unpacked
{
    private const PIECE = 16_384;

    /** @throws Refused */
    public static function to(string $from, string $to, Made $made): void
    {
        $file = fopen($to, 'wb');

        try {
            match ($made->packed) {
                'gzip' => self::gzip($from, $file, $made),
                'zip' => self::zip($from, $file, $made),
                default => self::plain($from, $file, $made),
            };
        } finally {
            fclose($file);
        }
    }

    /** @param  resource  $to */
    private static function plain(string $from, $to, Made $made): void
    {
        filesize($from) > $made->mostBytes && throw new Refused(Refused::NOT_AN_ANSWER, 'too_large');
        $file = fopen($from, 'rb');
        stream_copy_to_stream($file, $to);
        fclose($file);
    }

    /** @param  resource  $to */
    private static function gzip(string $from, $to, Made $made): void
    {
        $file = fopen($from, 'rb');
        $opening = inflate_init(ZLIB_ENCODING_GZIP);
        [$long, $most] = [0, self::most((int) filesize($from), $made)];

        try {
            while (! feof($file)) {
                // One piece holds at most a thousand times itself, which is less than what may be held at once.
                $piece = (string) fread($file, self::PIECE);
                $more = $piece === '' ? '' : @inflate_add($opening, $piece);
                $more === false && throw new Refused(Refused::NOT_AN_ANSWER, 'cut_off');
                $long += strlen($more);
                $long > $most && throw new Refused(Refused::NOT_AN_ANSWER, 'too_large');
                fwrite($to, $more);
            }
        } finally {
            fclose($file);
        }

        inflate_get_status($opening) === ZLIB_STREAM_END || throw new Refused(Refused::NOT_AN_ANSWER, 'cut_off');
    }

    /** @param  resource  $to */
    private static function zip(string $from, $to, Made $made): void
    {
        $zip = new ZipArchive;
        $zip->open($from, ZipArchive::RDONLY) === true || throw new Refused(Refused::NOT_AN_ANSWER, 'cut_off');

        try {
            // One report is one file. Which of several would be the right one is not guessed, and what it is called is not used.
            $its = $zip->numFiles === 1 ? $zip->statIndex(0) : false;
            $its === false && throw new Refused(Refused::NOT_AN_ANSWER, 'other_shape');
            $most = self::most((int) filesize($from), $made);
            $its['size'] > $most && throw new Refused(Refused::NOT_AN_ANSWER, 'too_large');
            $file = $zip->getStreamIndex(0);
            $file === false && throw new Refused(Refused::NOT_AN_ANSWER, 'other_shape');
            [$long, $sum] = [0, hash_init('crc32b')];

            while (! feof($file) && ($piece = @fread($file, self::PIECE)) !== false && $piece !== '') {
                $long += strlen($piece);
                $long > $most && throw new Refused(Refused::NOT_AN_ANSWER, 'too_large');
                hash_update($sum, $piece);
                fwrite($to, $piece);
            }

            fclose($file);
            $long === $its['size'] && hash_final($sum) === sprintf('%08x', $its['crc'] & 0xFFFFFFFF) || throw new Refused(Refused::NOT_AN_ANSWER, 'cut_off');
        } finally {
            $zip->close();
        }
    }

    private static function most(int $packed, Made $made): int
    {
        return min($made->mostBytes, max(Made::SMALL, $packed * $made->mostTimes));
    }
}
