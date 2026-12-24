<?php

declare(strict_types=1);

namespace App\Domain\Legal\Documents\Reading;

use App\Domain\Support\Reading\Folded;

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
     * A line that belongs to the top of a letter and not to what it says: its number, its date, whom
     * it is to, what it is about, and the greeting. Matched against folded text.
     */
    private const HEADING = '/^\s*(?:'
        .'(?=\p{Lu})(?i:(?:(?:our|your|letter|notice|file|case|circular)\s+)?(?:ref(?:erence)?|no|number)\.?(?:\s*(?:no|number)\.?)?'
        .'|date|dated|to|from|attention|attn\.?|subject|re|cc|copy\s+to|tel(?:ephone)?\.?|fax|e-?mail|p\.?\s?o\.?\s+box|address)\s*(?::|(?<=[eo.x])\s+(?=\d))\s*\S'
        .'|(?=\p{Lu})(?i:dear\s+\S.{0,60}|to\s+whom\s+it\s+may\s+concern)[,:]?\s*$'
        .'|(?:رقم\s+(?:ال)?(?:كتاب|اشعار|مرجع|معامله|خطاب|ملف)|(?:ال)?(?:رقم|مرجع|اشاره|تاريخ|موضوع|عنوان|بريد\s+(?:ال)?الكتروني)|اشارتنا|اشارتكم|الي|من|عنايه|هاتف|فاكس|ص\.?\s?ب\.?)\s*:\s*\S'
        .'|(?:الساده|السيد|السيده|حضره)\s*[\/:]|(?:تحيه\s+طيبه|السلام\s+عليكم)(?!\p{L})'
        .')|(?<!\p{L})المحترم(?:ين|ون|ه)?\s*[،,]?\s*$/u';

    /** The top of a letter is a handful of lines. A page of a table is not one. */
    private const LONGEST_HEADING = 20;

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
            foreach (array_splice($paragraph, 0, self::headingOf($paragraph)) as [$line, $page, $section, $alone]) {
                $out[] = new Passage(self::cut(trim($alone)), $line, $page, $section);
            }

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
     * Where these words stand in the text, or null where they do not.
     *
     * Matched as the readers match: whatever way a letter or a figure was written, and across line
     * breaks. What comes back is the place, with the words as they were asked for.
     */
    public static function find(string $text, bool $paged, string $words): ?Passage
    {
        $wanted = self::flat($words);

        if ($wanted === '') {
            return null;
        }

        $lines = self::lines($text, $paged);

        foreach ($lines as $index => $line) {
            $here = self::flat($line->words);
            $joined = $here;

            // Only as many of the lines below as the passage could run over.
            for ($next = $index + 1; mb_strlen($joined) < mb_strlen($here) + mb_strlen($wanted) && isset($lines[$next]); $next++) {
                $joined .= ' '.self::flat($lines[$next]->words);
            }

            $at = mb_strpos($joined, $wanted);

            if ($at !== false && $at < max(1, mb_strlen($here))) {
                return new Passage(trim($words), $line->line, $line->page, $line->section);
            }
        }

        return null;
    }

    /**
     * How many lines at the start of a paragraph are the top of a letter.
     *
     * Text read off a page often comes without its blank lines, and the office, the number, the date
     * and the subject end in no full stop. They would be quoted as the beginning of the first
     * sentence, and cited at the line the letter starts on. Only lines above the text are taken: once
     * a line ends a sentence, or leads into a list, what follows belongs to it.
     *
     * @param  list<array{0: int, 1: ?int, 2: ?string, 3: string}>  $paragraph
     */
    private static function headingOf(array $paragraph): int
    {
        $lines = 0;

        foreach (array_slice($paragraph, 0, self::LONGEST_HEADING) as $index => [, , , $words]) {
            $words = trim(Folded::text($words));

            if (preg_match(self::HEADING, $words) === 1) {
                $lines = $index + 1;
            } elseif (preg_match('/[.;:؛؟?!]$/u', $words) === 1) {
                break;
            }
        }

        return $lines;
    }

    private static function flat(string $words): string
    {
        return mb_strtolower(trim(preg_replace('/\s+/u', ' ', Folded::text($words)) ?? $words));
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
