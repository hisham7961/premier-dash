<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Supply;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * How well a supplier does, in four parts that are each a share of cases: pieces that were good, purchases that were not
 * dearer than the one before, pieces that came of those ordered, orders that were whole on the promised day.
 *
 * A part with too few cases is not told and its weight goes to nobody. A score rests on parts that carry most of the
 * weight; otherwise there is none, however good the rest looks.
 */
final class SupplierScore
{
    /** Cases a part needs before it is told. */
    public const LEAST = 5;

    /** Weight the known parts need together, of a hundred. */
    public const CARRIES = 60;

    /** What counts where nobody approved anything else. */
    public const USUAL = ['quality' => 25, 'price' => 25, 'fulfilment' => 25, 'reliability' => 25];

    /**
     * @param  array<string, array{cases: int, good: string, all: string}>  $told  by part; `good` out of `all`
     * @param  array<string, int>  $weights  together a hundred
     * @return array{score: Metric, parts: array<string, SupplierPart>, weighs: int}
     */
    public static function of(array $told, array $weights = self::USUAL): array
    {
        $parts = [];
        $sum = BigDecimal::zero();
        $weighs = 0;

        foreach (array_keys(self::USUAL) as $key) {
            $its = $told[$key] ?? ['cases' => 0, 'good' => '0', 'all' => '0'];
            $weight = $weights[$key] ?? 0;
            $all = BigDecimal::of($its['all']);
            $share = $its['cases'] < self::LEAST || ! $all->isPositive() ? null : BigDecimal::of($its['good'])->multipliedBy(100)->dividedBy($all, 6, RoundingMode::HalfUp);
            $parts[$key] = new SupplierPart($key, $its['cases'], $share === null ? null : Metric::ok($share), $weight);

            if ($share !== null) {
                $sum = $sum->plus($share->multipliedBy($weight));
                $weighs += $weight;
            }
        }

        if ($weighs < self::CARRIES) {
            return ['score' => Metric::missing(Unavailable::INSUFFICIENT_HISTORY, 'Too few orders are told to judge this supplier.', 'الطلبات المعروفة أقل من أن يُحكم بها على هذا المورّد.'), 'parts' => $parts, 'weighs' => $weighs];
        }

        $score = Metric::ok($sum->dividedBy($weighs, 1, RoundingMode::HalfUp));

        return [
            'score' => $weighs === 100 ? $score : $score->doubted("Rests on parts that carry {$weighs} of a hundred; the others are not known.", "يستند إلى جوانب وزنها {$weighs} من مئة، والباقي غير معروف."),
            'parts' => $parts, 'weighs' => $weighs,
        ];
    }
}
