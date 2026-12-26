<?php

declare(strict_types=1);

namespace App\Domain\Connect\Adapters\Shapes;

/**
 * What a payout is made of, put together from its items where a provider tells the items and not the sums. Each sum is
 * told as a payer words it, "kept" and "given back" without a sign, and what fits none of them is `other` with its own.
 * One item without an amount or in another currency, and there are no sums.
 */
final class PayoutSums
{
    /**
     * @param  list<array<string, mixed>>  $items  each with `kind`, `amount`, `fee`, `currency` and `on` as a count of seconds or a day
     * @return array<string, mixed>
     */
    public static function of(array $items): array
    {
        if ($items === [] || count(array_unique(array_column($items, 'currency'))) !== 1) {
            return [];
        }

        $of = static fn (array $kinds): array => array_column(array_filter($items, static fn (array $one): bool => in_array($one['kind'], $kinds, true)), 'amount');
        $told = ['charge', 'cod', 'refund', 'reserve', 'release', 'fee', 'commission', 'tax'];
        $rest = array_column(array_filter($items, static fn (array $one): bool => ! in_array($one['kind'], $told, true)), 'amount');
        $days = array_filter(array_column($items, 'on'), static fn (mixed $one): bool => $one !== null);
        $sums = [
            '@gross' => Amounts::sum($of(['charge', 'cod'])),
            '@fees' => Amounts::less(Amounts::sum(array_map(static fn (array $one): mixed => $one['fee'] ?? '0', $items)), Amounts::sum($of(['fee', 'commission', 'tax']))),
            '@refunds' => Amounts::turned(Amounts::sum($of(['refund']))),
            '@held_back' => Amounts::turned(Amounts::sum($of(['reserve']))),
            '@released' => Amounts::sum($of(['release'])),
            '@other' => Amounts::sum($rest),
        ];

        return (in_array(null, $sums, true) ? [] : $sums) + ($days === [] ? [] : ['@from' => min($days), '@to' => max($days)]);
    }
}
