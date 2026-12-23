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

    public const ALL = [self::UTF_8, self::UTF_8_MARKED, self::ASCII, self::WINDOWS_ARABIC, self::ISO_ARABIC];

    /** What each is called where one is changed into another. */
    private const NAMED = [self::ASCII => 'ASCII', self::WINDOWS_ARABIC => 'CP1256', self::ISO_ARABIC => 'ISO-8859-6'];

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

    /** What stands before the first character of such a file. */
    public static function mark(string $set): string
    {
        return $set === self::UTF_8_MARKED ? self::MARK : '';
    }
}
