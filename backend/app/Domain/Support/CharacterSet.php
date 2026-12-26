<?php

declare(strict_types=1);

namespace App\Domain\Support;

/**
 * Which characters a file is written in, where whoever takes it says so.
 *
 * Arabic is kept in one of three ways that are still asked for, and plain ASCII holds none of it. A
 * text that has a character the file cannot hold is never written with another in its place.
 */
final class CharacterSet
{
    public const UTF_8 = 'utf_8';

    /** With the mark in front that a spreadsheet knows it by. */
    public const UTF_8_MARKED = 'utf_8_marked';

    public const ASCII = 'ascii';

    public const WINDOWS_ARABIC = 'windows_1256';

    public const ISO_ARABIC = 'iso_8859_6';

    public const UTF_16_LITTLE = 'utf_16le';

    public const UTF_16_BIG = 'utf_16be';

    public const WINDOWS_WESTERN = 'windows_1252';

    public const ISO_WESTERN = 'iso_8859_1';

    /** What a file may be written in for somebody else. */
    public const ALL = [self::UTF_8, self::UTF_8_MARKED, self::ASCII, self::WINDOWS_ARABIC, self::ISO_ARABIC];

    /** What a file somebody brings may be written in. */
    public const READ = [...self::ALL, self::UTF_16_LITTLE, self::UTF_16_BIG, self::WINDOWS_WESTERN, self::ISO_WESTERN];

    /** What each is called where one is changed into another. */
    private const NAMED = [
        self::ASCII => 'ASCII', self::WINDOWS_ARABIC => 'CP1256', self::ISO_ARABIC => 'ISO-8859-6',
        self::UTF_16_LITTLE => 'UTF-16LE', self::UTF_16_BIG => 'UTF-16BE', self::WINDOWS_WESTERN => 'CP1252', self::ISO_WESTERN => 'ISO-8859-1',
    ];

    private const PIECE = 1024 * 1024;

    private const MARK = "\xEF\xBB\xBF";

    /** The text in these characters, or null where one of its own is not among them. */
    public static function encode(string $text, string $set): ?string
    {
        if (! isset(self::NAMED[$set])) {
            return mb_check_encoding($text, 'UTF-8') ? $text : null;
        }

        $written = @iconv('UTF-8', self::NAMED[$set], $text);

        // Some libraries put a star where they have no such character, and say nothing about it.
        return is_string($written) && @iconv(self::NAMED[$set], 'UTF-8', $written) === $text ? $written : null;
    }

    /** What is in such a file, to be shown to somebody. */
    public static function decode(string $bytes, string $set): string
    {
        $read = isset(self::NAMED[$set]) ? @iconv(self::NAMED[$set], 'UTF-8', $bytes) : $bytes;

        return (string) preg_replace('/^'.self::MARK.'/', '', (string) $read);
    }

    /**
     * Which of them a file is written in, by its bytes. Null where it is no text at all.
     *
     * What stands in one byte to a letter does not say which list of letters it is. Here it is taken for the Arabic
     * one of Windows, which is what a bank and a spreadsheet of the region write, and whoever knows better says so.
     */
    public static function recognise(string $path): ?string
    {
        $file = @fopen($path, 'rb');

        if ($file === false) {
            return null;
        }

        try {
            $piece = (string) fread($file, self::PIECE);
            $marked = match (true) {
                str_starts_with($piece, self::MARK) => self::UTF_8_MARKED,
                str_starts_with($piece, "\xFF\xFE") => self::UTF_16_LITTLE,
                str_starts_with($piece, "\xFE\xFF") => self::UTF_16_BIG,
                default => null,
            };

            if ($marked === self::UTF_16_LITTLE || $marked === self::UTF_16_BIG) {
                return $marked;
            }

            if (str_contains($piece, "\0")) {
                return self::twoBytesToALetter($piece);
            }

            $isUtf8 = true;
            $rest = '';

            for (; $piece !== ''; $piece = (string) fread($file, self::PIECE)) {
                if (str_contains($piece, "\0")) {
                    return null;
                }

                $whole = $rest.$piece;
                // A letter may go on in the next piece.
                $cut = preg_match('/[\xC2-\xF4][\x80-\xBF]{0,2}$/D', $whole, $open) === 1 && ! mb_check_encoding($open[0], 'UTF-8') ? strlen($open[0]) : 0;
                $rest = $cut === 0 ? '' : substr($whole, -$cut);
                $isUtf8 = $isUtf8 && mb_check_encoding($cut === 0 ? $whole : substr($whole, 0, -$cut), 'UTF-8');
            }

            return $isUtf8 && $rest === '' ? ($marked ?? self::UTF_8) : self::WINDOWS_ARABIC;
        } finally {
            fclose($file);
        }
    }

    /**
     * The same file in UTF-8 and without a mark, a piece at a time.
     *
     * @return bool whether every byte of it is a letter of that list
     */
    public static function rewrite(string $path, string $into, string $set): bool
    {
        [$from, $to] = [fopen($path, 'rb'), fopen($into, 'wb')];
        [$rest, $isFirst] = ['', true];
        $isWide = in_array($set, [self::UTF_16_LITTLE, self::UTF_16_BIG], true);

        try {
            while (($piece = (string) fread($from, self::PIECE)) !== '') {
                $piece = $rest.$piece;
                $rest = '';

                if ($isWide) {
                    $keep = strlen($piece) - strlen($piece) % 2;
                    // Half of a letter that takes two pairs waits for its other half.
                    $high = ord($piece[$keep - ($set === self::UTF_16_BIG ? 2 : 1)] ?? "\0");
                    $keep -= $high >= 0xD8 && $high <= 0xDB ? 2 : 0;
                    [$piece, $rest] = [substr($piece, 0, $keep), substr($piece, $keep)];
                }

                $read = isset(self::NAMED[$set]) ? @iconv(self::NAMED[$set], 'UTF-8', $piece) : $piece;

                if ($read === false) {
                    return false;
                }

                if ($isFirst) {
                    $read = (string) preg_replace('/^'.self::MARK.'/', '', $read);
                    $isFirst = false;
                }

                fwrite($to, $read);
            }

            return $rest === '';
        } finally {
            fclose($from);
            fclose($to);
        }
    }

    /** Without a mark a file of two bytes to a letter shows in its spaces, digits and line ends, whose other byte is nothing. */
    private static function twoBytesToALetter(string $piece): ?string
    {
        $looked = substr($piece, 0, 4096);
        $nothing = [0, 0];

        for ($at = 0, $length = strlen($looked); $at < $length; $at++) {
            $nothing[$at % 2] += $looked[$at] === "\0" ? 1 : 0;
        }

        return match (true) {
            $nothing[1] > 0 && $nothing[0] === 0 => self::UTF_16_LITTLE,
            $nothing[0] > 0 && $nothing[1] === 0 => self::UTF_16_BIG,
            default => null,
        };
    }

    /** What stands before the first character of such a file. */
    public static function mark(string $set): string
    {
        return $set === self::UTF_8_MARKED ? self::MARK : '';
    }
}
