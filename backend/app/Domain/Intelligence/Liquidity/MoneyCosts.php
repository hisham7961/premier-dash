<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Liquidity;

use App\Domain\Analytics\Support\Metric;

/**
 * What it cost to be paid and to hold money, each cost once.
 *
 * The fee of a payment and the fee a payout names are the same fee told twice: the payments are believed, and the payout
 * only where they say nothing. What a bank takes and what a rate costs are told nowhere else.
 */
final class MoneyCosts
{
    /** What the payouts say instead of the payments, never beside them. */
    public const TOLD_TWICE = 'payouts';

    /**
     * @param  array{payments: Metric, payouts: Metric, disputes: Metric, bank: Metric, exchange: Metric}  $told
     * @return array{total: Metric, parts: array<string, array{amount: Metric, is_counted: bool}>}
     */
    public static function of(array $told, string $currency): array
    {
        $paymentsSay = $told['payments']->isAvailable();
        $parts = [];

        foreach ($told as $part => $amount) {
            $parts[$part] = ['amount' => $amount, 'is_counted' => $amount->isAvailable() && match ($part) {
                'payments' => $paymentsSay,
                self::TOLD_TWICE => ! $paymentsSay,
                default => true,
            }];
        }

        // Where the payouts speak for the payments, the payments are not missing from the sum.
        $left = $told['payments']->isAvailable() || ! $told[self::TOLD_TWICE]->isAvailable() ? self::TOLD_TWICE : 'payments';

        return ['total' => Liquidity::total(array_values(array_diff_key($told, [$left => 1])), $currency), 'parts' => $parts];
    }
}
