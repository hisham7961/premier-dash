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
    /** Below this, a number is almost certainly a count, a year or an ordinal. */
    private const SMALL = 1000;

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

        foreach (self::numbersIn($text) as $written) {
            $key = self::normalise($written);

            if ($key === null || isset($this->measured[$key])) {
                continue;
            }

            // Small whole numbers are counts, quarters, list positions and the "top 5" in
            // "the top 5 customers". Naming those as suspicious would bury the real cases.
            if (abs((float) $key) < self::SMALL && (float) $key === floor((float) $key)) {
                continue;
            }

            // A year. Written bare, with no thousands separator and no decimals — a figure of
            // two thousand and twenty-six is written `2,026`, and is still checked.
            if (preg_match('/^\d{4}$/', str_replace(['٠', '١', '٢', '٣', '٤', '٥', '٦', '٧', '٨', '٩'], ['0', '1', '2', '3', '4', '5', '6', '7', '8', '9'], $written)) === 1
                && (float) $key >= 1900 && (float) $key <= 2100) {
                continue;
            }

            $unmatched[$written] = true;
        }

        return array_keys($unmatched);
    }

    /**
     * @return list<string>
     */
    public static function numbersIn(string $text): array
    {
        preg_match_all('/-?\d[\d,\x{066C}\x{0660}-\x{0669} ]*(?:[.\x{066B}]\d+)?/u', $text, $found);

        return array_values(array_filter(
            array_map(trim(...), $found[0]),
            static fn (string $one): bool => preg_match('/\d/u', $one) === 1,
        ));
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
