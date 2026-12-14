<?php

declare(strict_types=1);

namespace App\Domain\Ai\Answer;

/**
 * Every number in the answer, checked against every number the application measured.
 *
 * This is the structural form of one rule: *"never fabricate a number to make the conversation
 * appear helpful."* A system prompt asking a model not to invent figures is a request. This is
 * a check: the figures the tools returned are collected as the answer is built, the numbers in
 * the model's prose are extracted, and anything in the prose that is not in the measurements is
 * named.
 *
 * What it deliberately does **not** do is rewrite the answer. A number the model derived
 * honestly — a difference, a share, a rounding — is unmatched too, and silently deleting it
 * would make the answer wrong in a different way. The unmatched figures are reported, the
 * answer carries a note saying which ones the application did not measure, and the reader
 * decides. Saying "I checked these and not those" is worth more than a confident edit.
 *
 * Matching is by value, not by spelling. `412556.23`, `412,556.230` and `412 556.23` are one
 * number; so are `12%` and `12`. A figure is matched if any measurement equals it once both
 * are normalised, or if it is a plain rounding of one to fewer decimals.
 */
final class FigureCheck
{
    /** Below this, a *bare* number is almost certainly a count, a year or an ordinal. */
    private const SMALL = 1000;

    /**
     * Currency codes as they are written beside a figure.
     *
     * A fixed list and not a lookup: this class does no I/O and holds no opinion about which
     * currencies the business uses. What is being recognised is a shape in prose — "950 KWD" —
     * and a code the list does not know simply leaves the number bare, which is how this class
     * read every small number before.
     */
    private const CODES = '(?:KWD|BHD|OMR|JOD|SAR|AED|QAR|USD|EUR|GBP|CHF|CAD|AUD|JPY|CNY|INR'
        .'|PKR|EGP|IQD|LBP|SYP|YER|TRY|MAD|TND|DZD|LYD|SDG|SEK|NOK|DKK|RUB|ZAR|SGD|HKD|MYR'
        .'|THB|IDR|PHP|BDT|LKR|NPR|KRW|BRL|MXN|NGN|KES)';

    /** Currency symbols, and the Arabic words a currency is written with. */
    private const MONEY = '(?:\\$|\x{20AC}|\x{00A3}|\x{00A5}|\x{FDFC}'
        .'|\x{062F}\.\x{0643}|\x{0631}\.\x{0633}|\x{062F}\.\x{0625}|\x{0631}\.\x{0642}'
        .'|\x{062F}\x{064A}\x{0646}\x{0627}\x{0631}|\x{062F}\x{0648}\x{0644}\x{0627}\x{0631}'
        .'|\x{0631}\x{064A}\x{0627}\x{0644}|\x{062F}\x{0631}\x{0647}\x{0645})';

    /** A percent sign, or the words for one. */
    private const PERCENT = '(?:%|\x{066A}|percent\\b|per cent\\b|pct\\b'
        .'|\x{0628}\x{0627}\x{0644}\x{0645}\x{0626}\x{0629}'
        .'|\x{0628}\x{0627}\x{0644}\x{0645}\x{0627}\x{0626}\x{0629}'
        .'|\x{0641}\x{064A} \x{0627}\x{0644}\x{0645}\x{0626}\x{0629}'
        .'|\x{0641}\x{064A} \x{0627}\x{0644}\x{0645}\x{0627}\x{0626}\x{0629})';

    /** One digit, Latin or Arabic-Indic. `\d` under `/u` is ASCII-only without `(*UCP)`. */
    private const DIGIT = '[\\d\\x{0660}-\\x{0669}]';

    /** What may separate the thousands groups of one number. All of these `normalise()` strips. */
    private const GROUPER = '[,\\x{066C} \\x{00A0}\\x{202F}]';

    /**
     * A number as prose writes it: grouped, spaced, Latin or Arabic-Indic digits.
     *
     * A separator is only part of the number when it actually separates *groups of three*. The
     * looser form — any run of digits, commas and spaces — swallowed the punctuation in
     * "quarter 3, 2025" into a single figure of `32025`, which is neither small nor a year, so
     * both exemptions missed it and an ordinary sentence listing years was reported to the
     * owner as an unmeasured figure. The alternation reads a properly grouped number first and
     * falls back to a plain run of digits, so "2024, 2025 and 2026" is three years and
     * "412,556.230" is still one figure.
     */
    private const PATTERN = '/-?(?:'.self::DIGIT.'{1,3}(?:'.self::GROUPER.self::DIGIT.'{3})+'
        .'|'.self::DIGIT.'+)(?:[.\\x{066B}]'.self::DIGIT.'+)?/u';

    /** What may sit between a figure and its unit: a space, an nbsp, a bidi isolate. */
    private const GAP = '[ \x{00A0}\x{202F}\x{2066}-\x{2069}]{0,2}';

    /** @var array<string, true> normalised measurements */
    private array $measured = [];

    /** Record a figure the application itself produced. */
    public function measured(int|float|string|null $value): void
    {
        if ($value === null) {
            return;
        }

        $key = self::normalise((string) $value);

        if ($key === null) {
            return;
        }

        $this->measured[$key] = true;

        // A figure quoted to fewer decimals is the same figure. Recorded up front so the
        // check does not have to guess at read time how a model chose to round.
        foreach ([0, 1, 2, 3] as $places) {
            $rounded = self::normalise(number_format((float) $key, $places, '.', ''));

            if ($rounded !== null) {
                $this->measured[$rounded] = true;
            }
        }
    }

    /** @param iterable<mixed> $values */
    public function measuredMany(iterable $values): void
    {
        foreach ($values as $value) {
            if (is_array($value)) {
                $this->measuredMany($value);
            } elseif (is_int($value) || is_float($value) || is_string($value)) {
                $this->measured($value);
            }
        }
    }

    public function isEmpty(): bool
    {
        return $this->measured === [];
    }

    /**
     * Which numbers in this text the application did not measure.
     *
     * @return list<string> as they were written, in the order they appear, without repeats
     */
    public function unmatched(string $text): array
    {
        $unmatched = [];

        foreach (self::placed($text) as [$written, $start, $end]) {
            $key = self::normalise($written);

            if ($key === null || isset($this->measured[$key])) {
                continue;
            }

            // A number written beside a currency or a percent sign is a claim about the
            // business, whatever its size. "950 KWD", "0.000 KWD" and a margin of "42%" are
            // figures, and a figure nothing measured is the thing this class exists to name;
            // the exemptions below are for numbers that carry no unit at all.
            if (! self::carriesUnit($text, $start, $end)) {
                // Small whole numbers are counts, quarters, list positions and the "top 5" in
                // "the top 5 customers". Naming those as suspicious would bury the real cases.
                if (abs((float) $key) < self::SMALL && (float) $key === floor((float) $key)) {
                    continue;
                }

                // A year. Written bare, with no thousands separator and no decimals — a figure
                // of two thousand and twenty-six is written `2,026`, and is still checked.
                if (preg_match('/^\d{4}$/', str_replace(['٠', '١', '٢', '٣', '٤', '٥', '٦', '٧', '٨', '٩'], ['0', '1', '2', '3', '4', '5', '6', '7', '8', '9'], $written)) === 1
                    && (float) $key >= 1900 && (float) $key <= 2100) {
                    continue;
                }
            }

            $unmatched[$written] = true;
        }

        // Keyed to drop repeats, and back to strings on the way out: PHP turns a key like
        // "42" into an integer, and a figure the reader is shown is text, not arithmetic.
        return array_map(strval(...), array_keys($unmatched));
    }

    /**
     * Is this number written beside a currency or a percent sign?
     *
     * Either side counts: a figure is written "950 KWD" in English prose and "KWD 950" in the
     * application's own phrasing, and Arabic puts the currency word on the right of a number
     * that is itself laid out right to left.
     */
    private static function carriesUnit(string $text, int $start, int $end): bool
    {
        $after = substr($text, $end);
        $before = substr($text, 0, $start);

        return preg_match('/^'.self::GAP.'(?:'.self::PERCENT.'|'.self::CODES.'\\b|'.self::MONEY.')/u', $after) === 1
            || preg_match('/(?:'.self::CODES.'|'.self::MONEY.')'.self::GAP.'$/u', $before) === 1;
    }

    /**
     * Every number in the text, with where it sits, so its neighbours can be read.
     *
     * @return list<array{0: string, 1: int, 2: int}> the number as written, the byte offset it
     *                                                starts at, and the byte offset after it
     */
    private static function placed(string $text): array
    {
        preg_match_all(self::PATTERN, $text, $found, PREG_OFFSET_CAPTURE);

        $placed = [];

        foreach ($found[0] as [$raw, $offset]) {
            // Grouped numbers may be spaced ("412 556.23"), so the pattern allows a space and
            // a match can end in whitespace it does not own. The figure is what trimming leaves.
            $written = trim($raw);

            if (preg_match('/\d/u', $written) !== 1) {
                continue;
            }

            $start = $offset + strlen($raw) - strlen(ltrim($raw));

            $placed[] = [$written, $start, $start + strlen($written)];
        }

        return $placed;
    }

    /**
     * @return list<string>
     */
    public static function numbersIn(string $text): array
    {
        return array_map(static fn (array $one): string => $one[0], self::placed($text));
    }

    /** A number as a comparable string, or null when it is not one. */
    public static function normalise(string $written): ?string
    {
        // Arabic-Indic digits and separators, written as the reader sees them.
        $latin = strtr($written, [
            '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4',
            '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
            '٫' => '.', '٬' => ',',
        ]);

        $bare = str_replace([',', ' ', "\u{00A0}", "\u{202F}"], '', $latin);

        if (! is_numeric($bare)) {
            return null;
        }

        // Trailing zeros carry no information about the value: 500.000 is 500.
        $value = (float) $bare;

        if (! is_finite($value)) {
            return null;
        }

        $formatted = rtrim(rtrim(number_format($value, 6, '.', ''), '0'), '.');

        return $formatted === '' || $formatted === '-' ? '0' : $formatted;
    }
}
