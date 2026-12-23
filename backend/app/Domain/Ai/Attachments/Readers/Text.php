<?php

declare(strict_types=1);

namespace App\Domain\Ai\Attachments\Readers;

/**
 * The bits every reader needs: is this text at all, and where does it stop.
 *
 * `clean()` is the gate that keeps noise out of a model call. Three formats arrive looking
 * like text and are not: UTF-16 with a byte-order mark, a binary file with the wrong
 * extension, and a PDF whose fonts carry no character map. The first is converted, the second
 * refused, and the third refused by the same test — because a page of glyph ids that happen to
 * fall in the Latin range is indistinguishable, to anything downstream, from a page of words.
 */
final class Text
{
    /** How much of one cell of a table is kept. */
    public const OF_A_CELL = 200;

    /** Below this share of printable characters, the bytes are not text. */
    private const PRINTABLE_SHARE = 0.85;

    /**
     * Above this share of C0 control bytes, the file is not text in any encoding.
     *
     * Two per cent is generous: a text file contains none at all. Random bytes contain about
     * eleven per cent, and UTF-16 without a byte-order mark is around half nulls.
     */
    private const CONTROL_SHARE = 0.02;

    /** Bytes that are letters in the Arabic code page, used only to choose which fallback. */
    private const ARABIC_BYTES = '/[\xC1-\xDA\xE0-\xF2]/';

    /**
     * Normalise to valid UTF-8, or null if these bytes are not text.
     */
    public static function clean(string $raw): ?string
    {
        if ($raw === '') {
            return '';
        }

        // A byte-order mark says what the encoding is; honour it rather than guessing.
        foreach ([
            "\xEF\xBB\xBF" => 'UTF-8',
            "\xFF\xFE\x00\x00" => 'UTF-32LE',
            "\x00\x00\xFE\xFF" => 'UTF-32BE',
            "\xFF\xFE" => 'UTF-16LE',
            "\xFE\xFF" => 'UTF-16BE',
        ] as $mark => $encoding) {
            if (str_starts_with($raw, $mark)) {
                $body = substr($raw, strlen($mark));
                $raw = $encoding === 'UTF-8' ? $body : (string) mb_convert_encoding($body, 'UTF-8', $encoding);

                break;
            }
        }

        // The gate that keeps a binary file from becoming plausible-looking words. Any
        // single-byte code page converts arbitrary bytes into letters quite happily — run
        // random bytes through the Arabic page and you get fluent-looking nonsense — so the
        // question has to be asked of the bytes, before any conversion, and C0 control
        // characters answer it: a document contains none, and binary is full of them.
        if (! self::plausiblyText($raw)) {
            return null;
        }

        if (! mb_check_encoding($raw, 'UTF-8')) {
            $converted = self::reencode($raw);

            if ($converted === null) {
                return null;
            }

            $raw = $converted;
        }

        // Control characters other than tab, newline and carriage return have no business in
        // a document, and their presence is the clearest sign the file is not one.
        $stripped = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $raw) ?? $raw;

        return self::looksLikeText($stripped) ? self::normalise($stripped) : null;
    }

    /** Do these bytes carry so few control characters that they could be a document? */
    private static function plausiblyText(string $raw): bool
    {
        $length = strlen($raw);

        if ($length === 0) {
            return true;
        }

        // Counted on bytes, not characters: this runs before anything is known about the
        // encoding, which is the only point at which the question can be answered cheaply.
        $controls = preg_match_all('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', $raw);

        return $controls !== false && ($controls / $length) <= self::CONTROL_SHARE;
    }

    /**
     * One attempt at the code page an old export is likely to be in.
     *
     * Two candidates, in the order the file's own bytes suggest: the Arabic code page when a
     * tenth of the file sits in its letter range, the Western one otherwise. No further
     * guessing — a wrong guess past this point produces confident-looking wrong words, which
     * is worse than saying the file could not be read.
     */
    private static function reencode(string $raw): ?string
    {
        $arabic = preg_match_all(self::ARABIC_BYTES, $raw);
        $order = ($arabic !== false && $arabic / max(strlen($raw), 1) >= 0.10)
            ? ['CP1256', 'Windows-1252']
            : ['Windows-1252', 'CP1256'];

        foreach ($order as $encoding) {
            // iconv for the Arabic page, which this build of mbstring does not carry; mbstring
            // for the Western one, which it does.
            $converted = $encoding === 'CP1256'
                ? @iconv('CP1256', 'UTF-8', $raw)
                : @mb_convert_encoding($raw, 'UTF-8', $encoding);

            if (is_string($converted) && $converted !== '' && mb_check_encoding($converted, 'UTF-8')) {
                return $converted;
            }
        }

        return null;
    }

    /**
     * Does what came out read like words?
     *
     * Measured on the characters themselves: letters, digits, punctuation, space. A page of
     * private-use glyphs from a subsetted font fails this, which is the point — it is how a
     * scanned PDF with a broken text layer is told apart from a readable one.
     */
    public static function looksLikeText(string $text): bool
    {
        $trimmed = trim($text);

        if ($trimmed === '') {
            return true;
        }

        $total = mb_strlen($trimmed);
        // A break between lines or pages is no noise, however short the lines of a table are.
        $noise = preg_match_all('/[\x{E000}-\x{F8FF}\x{FFF0}-\x{FFFF}\x{0000}-\x{0008}\x{000B}\x{000E}-\x{001F}]/u', $trimmed);

        return $total > 0 && (($total - (int) $noise) / $total) >= self::PRINTABLE_SHARE;
    }

    /** Collapse the whitespace a reader never sees but a model is charged for. */
    public static function normalise(string $text): string
    {
        $text = str_replace(["\r\n", "\r"], "\n", $text);
        $text = preg_replace('/[ \t]+/u', ' ', $text) ?? $text;
        $text = preg_replace('/\n{3,}/u', "\n\n", $text) ?? $text;

        return trim($text);
    }

    /**
     * Cut at a character count, on a line break where there is one nearby.
     *
     * @return array{0: string, 1: bool} the text, and whether anything was cut
     */
    public static function cap(string $text, int $characters): array
    {
        if (mb_strlen($text) <= $characters) {
            return [$text, false];
        }

        $cut = mb_substr($text, 0, $characters);
        $break = mb_strrpos($cut, "\n");

        // Only step back to a line break if it is near the end; otherwise a file with one very
        // long line would lose almost everything.
        if ($break !== false && $break > (int) ($characters * 0.8)) {
            $cut = mb_substr($cut, 0, $break);
        }

        return [rtrim($cut), true];
    }

    /**
     * Split long text into parts a model can take one at a time.
     *
     * All of it, however many parts that makes: a part is asked for by its number, and the last one
     * is the end of what was kept of the file. What is kept has its own limit, and a file that was
     * longer is marked as read in part.
     *
     * @return list<string>
     */
    public static function parts(string $text, int $characters): array
    {
        $parts = [];

        do {
            [$chunk, $cut] = self::cap($text, $characters);
            $parts[] = $chunk;
            $text = ltrim(mb_substr($text, mb_strlen($chunk)));
        } while ($cut && $text !== '');

        return $parts;
    }
}
