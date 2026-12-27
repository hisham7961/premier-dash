<?php

declare(strict_types=1);

namespace App\Domain\Connect\Adapters\Shapes;

/**
 * What a payout is made of, put together from its items where a provider tells the items and not the sums. Each sum is
 * told as a payer words it, "kept" and "given back" without a sign, and what fits none of them is `other` with its own.
 * One item without an amount, without its fee or in another currency, and there are no sums. Neither are there any that
 * do not come to what was paid out, where all of it is among the items.
 */
final class PayoutSums
{
    /** What is itself a fee or a reserve carries none. Of everything else a fee that is not told is unknown. */
    private const OF_NO_SALE = ['fee', 'commission', 'tax', 'reserve', 'release'];

    /**
     * @param  list<array<string, mixed>>  $items  each with `kind`, `amount`, `fee`, `currency` and `on` as a count of seconds or a day
     * @param  ?string  $paidOut  what the payout came to, where nothing of it can be missing from the items
     * @return array<string, mixed>
     */
    public static function of(array $items, ?string $paidOut = null): array
    {
        $currencies = array_column($items, 'currency');

        if ($items === [] || ! array_all($currencies, static fn (mixed $one): bool => is_string($one)) || count(array_unique($currencies)) !== 1) {
            return [];
        }

        $of = static fn (array $kinds): array => array_column(array_filter($items, static fn (array $one): bool => in_array($one['kind'], $kinds, true)), 'amount');
        $told = ['charge', 'cod', 'refund', 'reserve', 'release', 'fee', 'commission', 'tax'];
        $rest = array_column(array_filter($items, static fn (array $one): bool => ! in_array($one['kind'], $told, true)), 'amount');
        $days = array_filter(array_column($items, 'on'), static fn (mixed $one): bool => $one !== null);
        $sums = [
            '@gross' => Amounts::sum($of(['charge', 'cod'])),
            '@fees' => Amounts::less(Amounts::sum(array_map(static fn (array $one): mixed => $one['fee'] ?? (in_array($one['kind'], self::OF_NO_SALE, true) ? '0' : null), $items)), Amounts::sum($of(['fee', 'commission', 'tax']))),
            '@refunds' => Amounts::turned(Amounts::sum($of(['refund']))),
            '@held_back' => Amounts::turned(Amounts::sum($of(['reserve']))),
            '@released' => Amounts::sum($of(['release'])),
            '@other' => Amounts::sum($rest),
        ];

        $comesTo = Amounts::sum([$sums['@gross'], Amounts::turned($sums['@fees']), Amounts::turned($sums['@refunds']), Amounts::turned($sums['@held_back']), $sums['@released'], $sums['@other']]);
        $isWhole = $comesTo !== null && ($paidOut === null || Amounts::compare($comesTo, $paidOut) === 0);

        return ($isWhole ? $sums : []) + ($days === [] ? [] : ['@from' => min($days), '@to' => max($days)]);
    }
}
