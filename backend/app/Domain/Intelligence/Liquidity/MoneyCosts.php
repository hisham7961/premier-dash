<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Liquidity;

use App\Domain\Analytics\Support\Metric;

/**
 * What it cost to be paid and to hold money, each cost once.
 *
 * The fee of a payment and the fee its payout names are the same fee told twice: the payments are believed, and the payout
 * only where they say nothing. That is so for each payer by itself: what a marketplace or a carrier keeps is told by nobody
 * else, however well another payer tells the fees of its payments. What a bank takes and what a rate costs are told nowhere
 * else either.
 */
final class MoneyCosts
{
    /** What the payouts say instead of the payments, never beside them. */
    public const TOLD_TWICE = 'payouts';

    /** The part of the payouts that is told twice, where another part of them is not. */
    public const REST = 'payouts_twice';

    /**
     * @param  array{payments: Metric, payouts: Metric, disputes: Metric, bank: Metric, exchange: Metric}  $told
     * @param  ?Metric  $alone  what those payers kept of their payouts of whose payments nobody told a fee
     * @return array{total: Metric, parts: array<string, array{amount: Metric, is_counted: bool}>}
     */
    public static function of(array $told, string $currency, ?Metric $alone = null): array
    {
        $paymentsSay = $told['payments']->isAvailable();

        if ($paymentsSay && $told[self::TOLD_TWICE]->isAvailable() && $alone?->money()?->isZero() === false) {
            $rest = Liquidity::less($told[self::TOLD_TWICE], $alone);
            $told = array_replace($told, [self::TOLD_TWICE => $alone]);

            return ['total' => Liquidity::total(array_values($told), $currency), 'parts' => array_map(static fn (Metric $one): array => ['amount' => $one, 'is_counted' => $one->isAvailable()], $told)
                + ($rest->money()?->isZero() ? [] : [self::REST => ['amount' => $rest, 'is_counted' => false]])];
        }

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
