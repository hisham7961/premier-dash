<?php

declare(strict_types=1);

namespace App\Domain\Legal\Documents\Reading;

/**
 * A document's text as lines and as sentences, each knowing its page, line and section.
 *
 * Every passage is an exact piece of the text that was read, line breaks included, so a quotation
 * can be found again in the document it is said to come from.
 */
final class Passages
{
    /** A quotation longer than this is cut, and ends in an ellipsis so that nobody reads it as whole. */
    public const LONGEST = 600;

    /** "7.2", "Clause 7", "المادة 7" at the start of a line. A bare "31 March" is not one. */
    private const NUMBERED = '/^\s*(?:(?:clause|article|section|الماده|ماده|البند|بند)\s*\(?\s*(\d{1,3}(?:\.\d{1,3}){0,4})|\(?(\d{1,3}(?:\.\d{1,3}){1,4})\s*[.):\-]?\s|\(?(\d{1,3})\s*[.):\-]\s)/ui';

    /**
     * @return list<Passage>
     */
    public static function lines(string $text, bool $paged): array
    {
        $out = [];

        foreach (self::placed($text, $paged) as [$line, $page, $section, $words]) {
            if (trim($words) !== '') {
                $out[] = new Passage(trim($words), $line, $page, $section);
            }
        }

        return $out;
    }

    /**
     * The sentences, so that a clause wrapped over several lines is quoted whole.
     *
     * @return list<Passage>
     */
    public static function sentences(string $text, bool $paged): array
    {
        $out = [];
        $paragraph = [];

        $close = static function () use (&$paragraph, &$out): void {
            if ($paragraph === []) {
                return;
            }

            $words = implode("\n", array_column($paragraph, 3));
            $parts = preg_split(
                '/(?<=[.;؛؟!])\s+(?=[\p{Lu}\p{Arabic}(])/u',
                $words,
                -1,
                PREG_SPLIT_OFFSET_CAPTURE | PREG_SPLIT_NO_EMPTY,
            ) ?: [];

            foreach ($parts as [$sentence, $offset]) {
                // Count the breaks before the first word of the sentence, not before its blanks.
                $offset += strlen($sentence) - strlen(ltrim($sentence));
                [$line, $page, $section] = $paragraph[substr_count(substr($words, 0, $offset), "\n")];

                if (trim($sentence) !== '') {
                    $out[] = new Passage(self::cut(trim($sentence)), $line, $page, $section);
                }
            }

            $paragraph = [];
        };

        $page = null;

        foreach (self::placed($text, $paged) as $placed) {
            [, $on, , $words] = $placed;

            // A blank line, a new page or a new clause number ends what came before it.
            if (trim($words) === '' || $on !== $page || self::numbering($words) !== null) {
                $close();
            }

            $page = $on;

            if (trim($words) !== '') {
                $paragraph[] = $placed;
            }
        }

        $close();

        return $out;
    }

    /**
     * Every line with its line number, its page if pages are known, and the clause it falls under.
     *
     * @return list<array{0: int, 1: ?int, 2: ?string, 3: string}>
     */
    private static function placed(string $text, bool $paged): array
    {
        $out = [];
        $section = null;
        $line = 0;

        foreach (explode("\f", $text) as $index => $page) {
            // Without pages a form feed is only a break, and the count of lines runs on through it.
            $line = $paged ? 0 : $line;

            foreach (explode("\n", $page) as $words) {
                $line++;
                $section = self::numbering($words) ?? $section;
                $out[] = [$line, $paged ? $index + 1 : null, $section, $words];
            }
        }

        return $out;
    }

    private static function numbering(string $words): ?string
    {
        if (preg_match(self::NUMBERED, Folded::text($words), $m) !== 1) {
            return null;
        }

        return ($m[1] ?? '') !== '' ? $m[1] : (($m[2] ?? '') !== '' ? $m[2] : ($m[3] ?? null));
    }

    private static function cut(string $words): string
    {
        return mb_strlen($words) <= self::LONGEST ? $words : rtrim(mb_substr($words, 0, self::LONGEST - 1)).'…';
    }
}
