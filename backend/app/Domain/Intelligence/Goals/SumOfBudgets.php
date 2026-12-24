<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Goals;

use App\Domain\Money\Money;

/** What several planned amounts come to. Amounts in different currencies stay beside each other. */
final class SumOfBudgets
{
    /**
     * @param  iterable<array{amount: string|null, currency: string|null}>  $amounts
     * @return list<Money> one for each currency, by its name
     */
    public static function of(iterable $amounts): array
    {
        $sums = [];

        foreach ($amounts as $one) {
            if ($one['amount'] !== null && $one['currency'] !== null) {
                $money = Money::of($one['amount'], $one['currency']);
                $sums[$one['currency']] = isset($sums[$one['currency']]) ? $sums[$one['currency']]->plus($money) : $money;
            }
        }

        ksort($sums);

        return array_values($sums);
    }
}
