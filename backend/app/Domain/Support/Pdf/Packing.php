<?php

declare(strict_types=1);

namespace App\Domain\Support\Pdf;

/**
 * The ways a PDF packs the bytes of a stream, undone.
 *
 * Each stops at the same number of bytes, so that a stream made to open to gigabytes is stopped on the
 * way.
 */
final class Packing
{
    /** Most bytes one part of a file may open to. */
    public const MOST = 64 * 1024 * 1024;

    /** @throws PdfRefused */
    public static function flate(string $packed): string
    {
        [$out, $broken] = self::inflated($packed);

        // A tear in it, or a sum at its end that is wrong, is no reason to lose what stands in front of that.
        return $broken === null ? $out : self::inflated($packed, $broken)[0];
    }

    /**
     * Codes of nine bits and more, each for a run of bytes the ones before it made known.
     *
     * @param  int  $early  1 where a code grows by a bit one step before it has to, which is the custom
     *
     * @throws PdfRefused
     */
    public static function lzw(string $packed, int $early): string
    {
        [$out, $known, $next, $wide, $before] = ['', [], 258, 9, null];
        [$held, $bits] = [0, 0];

        for ($at = 0, $end = strlen($packed); $at < $end; $at++) {
            $held = ($held << 8) | ord($packed[$at]);
            $bits += 8;

            if ($bits < $wide) {
                continue;
            }

            $bits -= $wide;
            $code = $held >> $bits;
            $held &= (1 << $bits) - 1;

            if ($code === 257) {
                break;
            }

            if ($code === 256) {
                [$known, $next, $wide, $before] = [[], 258, 9, null];

                continue;
            }

            $run = match (true) {
                $code < 256 => chr($code),
                isset($known[$code]) => $known[$code],
                $code === $next && $before !== null => $before.$before[0],
                default => throw PdfRefused::damaged(),
            };
            $out .= $run;

            if ($before !== null && $next < 4096) {
                $known[$next++] = $before.$run[0];
                $wide = min(12, max(9, strlen(decbin($next + $early))));
            }

            $before = $run;
            self::within($out);
        }

        return $out;
    }

    /** @throws PdfRefused */
    public static function ascii85(string $packed): string
    {
        $letters = str_replace(['<~', 'z'], ['', '!!!!!'], self::letters($packed, '~>'));

        if (strspn($letters, implode('', range('!', 'u'))) !== strlen($letters)) {
            throw PdfRefused::damaged();
        }

        $short = (5 - strlen($letters) % 5) % 5;
        $letters .= str_repeat('u', $short);
        $out = '';

        for ($at = 0, $end = strlen($letters); $at < $end; $at += 5) {
            $sum = 0;

            for ($i = 0; $i < 5; $i++) {
                $sum = $sum * 85 + ord($letters[$at + $i]) - 33;
            }

            $out .= pack('N', $sum & 0xFFFFFFFF);
        }

        return $short === 0 ? $out : substr($out, 0, -$short);
    }

    /** @throws PdfRefused */
    public static function asciiHex(string $packed): string
    {
        $letters = self::letters($packed, '>');
        $bytes = @hex2bin(strlen($letters) % 2 === 0 ? $letters : $letters.'0');

        return $bytes === false ? throw PdfRefused::damaged() : $bytes;
    }

    /** @throws PdfRefused */
    public static function runLength(string $packed): string
    {
        $out = '';

        for ($at = 0, $end = strlen($packed); $at < $end && ($says = ord($packed[$at])) !== 128;) {
            $out .= $says < 128 ? substr($packed, $at + 1, $says + 1) : str_repeat($packed[$at + 1] ?? '', 257 - $says);
            $at += $says < 128 ? $says + 2 : 2;
            self::within($out);
        }

        return $out;
    }

    /**
     * Undo what is done to the rows of a table or a picture before they are packed, where each says how it
     * differs from the one above it.
     *
     * @throws PdfRefused
     */
    public static function unpredicted(string $bytes, int $how, int $columns, int $colours, int $bits): string
    {
        if ($how < 2) {
            return $bytes;
        }

        // The other way there is belongs to pictures of another kind of file, and nothing here is one.
        if ($how < 10) {
            throw PdfRefused::damaged();
        }

        [$columns, $step] = [max(1, $columns), max(1, intdiv($colours * $bits + 7, 8))];
        $wide = max(1, intdiv($colours * $bits * $columns + 7, 8));
        $before = array_fill(0, max($columns, $wide), 0);
        $out = '';

        foreach (str_split($bytes, $wide + 1) as $line) {
            $row = array_values((array) unpack('C*', substr($line, 1)));

            if (count($row) !== $wide) {
                break;
            }

            $kind = ord($line[0]);

            foreach ($row as $i => $value) {
                $left = $i >= $step ? $row[$i - $step] : 0;
                $above = $before[$i];
                $corner = $i >= $step ? $before[$i - $step] : 0;
                $row[$i] = ($value + match ($kind) {
                    1 => $left,
                    2 => $above,
                    3 => intdiv($left + $above, 2),
                    4 => self::nearest($left, $above, $corner),
                    default => 0,
                }) & 0xFF;
            }

            $before = $row;
            $out .= pack('C*', ...$row);
        }

        return $out;
    }

    /**
     * @param  int  $careful  from where on it is taken byte by byte
     * @return array{0: string, 1: int|null} what it opens to, and where the piece begins that does not open
     */
    private static function inflated(string $packed, int $careful = PHP_INT_MAX): array
    {
        $state = inflate_init(ZLIB_ENCODING_DEFLATE);
        $out = '';

        for ($at = 0, $end = $state === false ? 0 : strlen($packed); $at < $end; $at += $long) {
            $long = $at < $careful ? 8192 : 1;
            $more = @inflate_add($state, substr($packed, $at, $long));

            if ($more === false) {
                return [$out, $at];
            }

            $out .= $more;
            self::within($out);

            if (inflate_get_status($state) === ZLIB_STREAM_END) {
                break;
            }
        }

        return [$out, null];
    }

    private static function nearest(int $left, int $above, int $corner): int
    {
        $guess = $left + $above - $corner;
        [$a, $b, $c] = [abs($guess - $left), abs($guess - $above), abs($guess - $corner)];

        return $a <= $b && $a <= $c ? $left : ($b <= $c ? $above : $corner);
    }

    /** What is written in letters, without its blanks and as far as its end. */
    private static function letters(string $packed, string $end): string
    {
        return explode($end, (string) preg_replace('~[\x00\s]+~', '', $packed), 2)[0];
    }

    /** @throws PdfRefused */
    private static function within(string $out): void
    {
        if (strlen($out) > self::MOST) {
            throw PdfRefused::tooLarge();
        }
    }
}
