<?php

declare(strict_types=1);

namespace App\Domain\Legal\Documents\Correspondence;

use App\Domain\Legal\Documents\Reading\DatesInText;
use App\Domain\Legal\Documents\Reading\Folded;
use Brick\Math\BigDecimal;

/**
 * The dates, sums and numbers in a piece of writing, in a form that can be compared.
 *
 * "5,000.000" and "5000" are one figure, and "31 March 2027" and "31/03/2027" are one day, in
 * either set of digits. What is compared is the figure. What is shown back is how it was written.
 */
final readonly class Figures
{
    /** @param  array<string, string>  $found  the comparable form => how it was written */
    private function __construct(public array $found) {}

    public static function in(string $text): self
    {
        $folded = strtr(Folded::text($text), ['٬' => ',', '٫' => '.']);
        // "2. We enclose": the number of a paragraph is not a figure in it.
        $folded = preg_replace('/^\s*\(?\d{1,2}[.)]\s+/u', '', $folded) ?? $folded;
        $found = [];

        foreach (array_reverse(DatesInText::in($folded)) as $date) {
            $found['day:'.$date['date']] = substr($folded, $date['at'], $date['length']);
            $folded = substr_replace($folded, str_repeat(' ', $date['length']), $date['at'], $date['length']);
        }

        preg_match_all('/(?<![A-Z\d])(?=[A-Z\d\/.,\-]*\d)[A-Z\d][A-Z\d\/.,\-]*/ui', $folded, $matches);

        foreach ($matches[0] as $written) {
            $written = rtrim($written, '.,-/');
            $found[self::comparable($written)] = $written;
        }

        return new self($found);
    }

    /**
     * The figures here that are in none of the sources, as they were written.
     *
     * @param  list<string>  $sources
     * @return list<string>
     */
    public function notIn(array $sources): array
    {
        if ($this->found === []) {
            return [];
        }

        $known = [];

        foreach ($sources as $source) {
            foreach (array_keys(self::in($source)->found) as $key) {
                $known[$key] = true;

                // A paper dated 31 December 2026 speaks of 2026, and one numbered 2027/8812 of 8812.
                foreach (preg_split('/\D+/', substr($key, 4), -1, PREG_SPLIT_NO_EMPTY) ?: [] as $part) {
                    if (strlen($part) >= 3) {
                        $known['num:'.$part] = true;
                    }
                }
            }
        }

        return array_values(array_diff_key($this->found, $known));
    }

    private static function comparable(string $written): string
    {
        $plain = str_replace(',', '', $written);

        return 'num:'.(preg_match('/^\d+(?:\.\d+)?$/', $plain) === 1
            ? (string) BigDecimal::of($plain)->strippedOfTrailingZeros()
            : mb_strtoupper($written));
    }
}
