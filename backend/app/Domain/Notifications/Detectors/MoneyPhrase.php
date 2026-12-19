<?php

declare(strict_types=1);

namespace App\Domain\Notifications\Detectors;

use App\Domain\Money\CurrencyPrecision;
use App\Domain\Money\Money;

/**
 * An amount as it should read in a notification's one line of text.
 *
 * Rounded to the currency's own number of decimals and grouped in threes, because a
 * notification is read at a glance and "KWD 12,500.000" is legible where "12500.000000"
 * is not. The grouping is done on the decimal string: the value never becomes a float.
 *
 * The amount comes back wrapped in the isolate marks BidiText describes, so an Arabic
 * sentence cannot reorder it: "الطلبات KWD 0.000" was being drawn as "الطلبات 0.000 KWD".
 */
trait MoneyPhrase
{
    use BidiText;

    protected function phrase(string $amount, string $currency): string
    {
        $decimals = CurrencyPrecision::for($currency);
        $rounded = Money::of($amount, $currency)->rounded($decimals)->toDecimalString();

        $negative = str_starts_with($rounded, '-');
        $rounded = ltrim($rounded, '-');

        [$whole, $fraction] = array_pad(explode('.', $rounded, 2), 2, '');

        $grouped = strrev(implode(',', str_split(strrev($whole), 3)));
        $text = $decimals > 0 && $fraction !== ''
            ? $grouped.'.'.substr(str_pad($fraction, $decimals, '0'), 0, $decimals)
            : $grouped;

        return self::isolated(strtoupper($currency).' '.($negative ? '−' : '').$text);
    }
}
