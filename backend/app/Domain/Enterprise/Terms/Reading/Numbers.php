<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Terms\Reading;

use App\Domain\Support\Reading\AmountsInText;
use App\Domain\Support\Reading\Folded;
use Brick\Math\BigDecimal;

/** The numbers one sentence states, whatever digits it is written in: shares of a hundred, amounts, pieces, days, and all of them together. */
final readonly class Numbers
{
    private const string FIGURE = '\d{1,3}(?:[,٬]\d{3})+(?:[.٫]\d{1,6})?|\d+(?:[.٫]\d{1,6})?';

    /**
     * @param  list<string>  $percents
     * @param  list<array{amount: string, currency: string, at: int, sure: bool}>  $amounts
     * @param  list<string>  $pieces
     * @param  list<array{days: int, of_work: bool, at: int}>  $days
     * @param  list<string>  $all  every figure, also those of which nobody knows what they count
     */
    private function __construct(public array $percents, public array $amounts, public array $pieces, public array $days, public array $all) {}

    public static function in(string $words, ?string $home = null): self
    {
        $folded = Folded::of($words);
        $text = mb_strtolower($folded->text);

        // A figure that could not be read may be any of them: then none of the others is told from it.
        if (str_contains($folded->text, Folded::LEFT_OUT)) {
            return new self([], [], [], [], []);
        }

        $find = static function (string $after) use ($text): array {
            preg_match_all('/(?<![\d.,٫٬])('.self::FIGURE.')\s*\)?\s*(?:'.$after.')/u', $text, $found, PREG_OFFSET_CAPTURE);

            return $found;
        };
        $percents = $find('%|٪|per\s?cent(?:age)?|percent|(?:ب|في\s+)ال(?:مايه|ميه)');
        $pieces = $find('(?:pieces?|units?|pcs|items?|cartons?)\b|(?:قطع(?:ه)?|وحد(?:ه|ات)|حب(?:ه|ات)|كرتون(?:ه)?)(?!\p{L})');
        // "ninety (90) days": the figure in the brackets counts, and is met once.
        $days = $find('(?<what>(?:(?:calendar|working|business)\s+)?days?\b|(?:يوما?|ايام)(?:\s+عمل)?(?!\p{L}))');
        preg_match_all('/(?<![\d.,٫٬])('.self::FIGURE.')(?![\d])/u', $text, $all);
        $plain = static fn (array $these): array => array_values(array_map(static fn (array $one): string => self::plain($one[0]), $these));

        return new self(
            $plain($percents[1]),
            array_map(static fn (array $one): array => ['amount' => $one['amount'], 'currency' => $one['currency'], 'at' => $one['at'], 'sure' => $one['sure']], AmountsInText::in($folded, $home)),
            $plain($pieces[1]),
            array_values(array_filter(array_map(static fn (array $one, array $what): array => ['days' => (int) self::plain($one[0]), 'of_work' => preg_match('/working|business|عمل/u', $what[0]) === 1, 'at' => (int) $one[1]], $days[1], $days['what']), static fn (array $one): bool => $one['days'] > 0 && $one['days'] <= 3650)),
            array_values(array_unique(array_map(self::plain(...), $all[1]))),
        );
    }

    /**
     * The numbers of a body the sentence does not say, however it writes them. An amount in millions says its number too.
     *
     * @param  list<string>  $numbers
     * @return list<string>
     */
    public function without(array $numbers): array
    {
        return array_values(array_diff($numbers, $this->all, array_column($this->amounts, 'amount')));
    }

    private static function plain(string $figure): string
    {
        $figure = strtr(str_replace([',', '٬'], '', $figure), ['٫' => '.']);

        return strlen($figure) > 20 ? '0' : AmountsInText::plain(BigDecimal::of($figure));
    }
}
