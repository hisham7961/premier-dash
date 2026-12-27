<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Payables;

use App\Domain\Money\Money;
use App\Models\Invoice;

/** What is open in the books now, by the currency each document is written in. Nothing is turned into another currency here. */
final class OpenByCurrency
{
    /**
     * The companies are those the caller stands in.
     *
     * @return array<string, array{owned: Money, owed: Money}>
     */
    public static function now(): array
    {
        $open = [];

        foreach (Invoice::query()->posted()->whereIn('move_type', [...Invoice::CUSTOMER_TYPES, ...Invoice::SUPPLIER_TYPES])->where('amount_residual', '!=', 0)->groupBy('currency_code')
            ->selectRaw("currency_code, coalesce(sum(case move_type when 'out_refund' then -amount_residual else amount_residual end) filter (where move_type like 'out%'), 0) as owned, coalesce(sum(case move_type when 'in_refund' then -amount_residual else amount_residual end) filter (where move_type like 'in%'), 0) as owed")
            ->toBase()->get() as $one) {
            $open[trim((string) $one->currency_code)] = ['owned' => Money::fromDatabase($one->owned, trim((string) $one->currency_code)), 'owed' => Money::fromDatabase($one->owed, trim((string) $one->currency_code))];
        }

        return $open;
    }
}
