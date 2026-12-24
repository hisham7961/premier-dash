<?php

declare(strict_types=1);

namespace App\Domain\Support\Reading;

use Normalizer;

/**
 * Whether a text names something, however either of the two is written.
 *
 * Both are brought into one form before they are held together: small letters, no accents and no vowel signs, one
 * letter for the several forms of an Arabic one, and nothing between the words but a space. `Al-Noor`, `al noor` and
 * `AlNoor` are one name then. {@see self::beginningInTheDatabase()} says the same to the database, and the two stand together
 * here so that neither changes without the other.
 */
final class NameInText
{
    /** Accents, vowel signs, the stretching character, and what steers the direction. */
    private const MARKS = '\x{0300}-\x{036F}\x{0610}-\x{061A}\x{0640}\x{064B}-\x{065F}\x{0670}\x{200B}-\x{200F}\x{202A}-\x{202E}\x{2066}-\x{2069}';

    private const LETTERS = ['ٱىةکی٠١٢٣٤٥٦٧٨٩۰۱۲۳۴۵۶۷۸۹', 'ايهكي01234567890123456789'];

    /** What a register puts behind a name or before it, as it reads without its dots. */
    private const FORM_BEHIND = 'co|company|corp|inc|ltd|limited|llc|l l c|wll|w l l|kscc?|k s c c?|est|establishment|ذ م م|ش م ك|ش م م|ش ش و';

    private const FORM_BEFORE = 'شركه|موسسه';

    /** A name of several words written as one is looked for inside a longer word from this length on. */
    private const LONG = 8;

    private const BEGINNING = 4;

    public static function folded(string $written): string
    {
        $plain = Normalizer::normalize($written, Normalizer::FORM_KD);
        $plain = (string) preg_replace('/['.self::MARKS.']/u', '', mb_strtolower($plain === false ? $written : $plain));
        $plain = strtr($plain, array_combine(mb_str_split(self::LETTERS[0]), mb_str_split(self::LETTERS[1])));

        return trim((string) preg_replace('/[^\p{L}\p{N}]+/u', ' ', $plain));
    }

    /**
     * The first letters of the name in a column as {@see self::folded()} gives it, without the word for a company before
     * them and without a space. Few names begin with letters that are in a text, and reading no more of each of many
     * thousands is what makes asking quick.
     */
    public static function beginningInTheDatabase(string $column): string
    {
        $marks = preg_replace('/\\\\x\{([0-9A-F]{4})\}/', '\\\\u$1', self::MARKS);
        $letters = "regexp_replace(lower(normalize(left({$column}, 20), NFKD)), '[^[:alnum:]]+|[{$marks}]+', '', 'g')";

        return "left(regexp_replace(translate({$letters}, '".self::LETTERS[0]."', '".self::LETTERS[1]."'), '^(".self::FORM_BEFORE.")', ''), ".self::BEGINNING.')';
    }

    /** The text in which the database finds the beginning of every name that is in it, and of some that are not. */
    public static function asOneWord(string $folded): string
    {
        return str_replace(' ', '', $folded).' '.str_replace(' ', '', (string) preg_replace('/(?<![^ ])لل/u', 'ال', $folded));
    }

    /**
     * Whether a name stands in a text other than as a part of something that may be named.
     *
     * @param  string  $text  as it is folded
     * @param  string  $name  as it is folded
     * @param  list<string>  $open  folded names that may be named, whatever is inside them
     */
    public static function stands(string $text, string $name, array $open = []): bool
    {
        if ($name === '') {
            return false;
        }

        $around = array_filter($open, static fn (string $one): bool => str_contains(' '.$one.' ', ' '.$name.' '));

        return array_any(explode('|', self::without($text, array_values($around))), static fn (string $part): bool => self::isIn(trim($part), $name));
    }

    /** @return list<string> the name as it is folded, and without its legal form where more than one word is left */
    public static function formsOf(string $name): array
    {
        $whole = self::folded($name);
        $short = (string) preg_replace(['/( (?:'.self::FORM_BEHIND.'))+$/u', '/^(?:'.self::FORM_BEFORE.') /u'], '', $whole);

        return array_values(array_unique($whole !== $short && str_contains($short, ' ') && mb_strlen(str_replace(' ', '', $short)) >= self::BEGINNING ? [$whole, $short] : [$whole]));
    }

    /**
     * The text without these names. A line stands where one was, so that what was apart does not become one name.
     *
     * @param  list<string>  $names
     */
    public static function without(string $text, array $names): string
    {
        $apart = static fn (string $one): string => ' '.str_replace(' ', '  ', $one).' ';
        usort($names, static fn (string $a, string $b): int => strlen($b) <=> strlen($a));
        $left = $apart($text);

        foreach (array_filter($names) as $name) {
            $left = str_replace($apart($name), ' | ', $left);
        }

        return trim((string) preg_replace('/ +/', ' ', $left));
    }

    private static function isIn(string $text, string $name): bool
    {
        $words = $text === '' ? [] : explode(' ', $text);
        $sought = str_replace(' ', '', $name);

        foreach ($words as $at => $first) {
            if ($name !== $sought && mb_strlen($sought) >= self::LONG && str_contains($first, $sought)) {
                return true;
            }

            foreach (self::beginningsOf($first) as $run) {
                for ($next = $at + 1; strlen($run) < strlen($sought) && isset($words[$next]); $next++) {
                    $run .= $words[$next];
                }

                if ($run === $sought) {
                    return true;
                }
            }
        }

        return false;
    }

    /** @return list<string> an Arabic word also without the letter that joins it to the one before: "for", "with", "and" */
    private static function beginningsOf(string $word): array
    {
        return array_values(array_filter([
            $word,
            preg_match('/^[وفبكل]\p{Arabic}{3,}/u', $word) === 1 ? mb_substr($word, 1) : null,
            preg_match('/^لل\p{Arabic}{2,}/u', $word) === 1 ? 'ال'.mb_substr($word, 2) : null,
        ]));
    }
}
