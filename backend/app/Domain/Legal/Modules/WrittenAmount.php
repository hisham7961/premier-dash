<?php

declare(strict_types=1);

namespace App\Domain\Legal\Modules;

use App\Domain\Money\CurrencyPrecision;
use Brick\Math\BigDecimal;

/**
 * An amount as somebody wrote it down, without the noughts the column stores behind it.
 *
 * It keeps at least the decimals its currency is written with, and never rounds away one that was
 * recorded: a contract may name a price finer than the smallest coin.
 */
final class WrittenAmount
{
    public static function of(string $amount, string $currency): string
    {
        $written = BigDecimal::of($amount)->strippedOfTrailingZeros();

        return (string) $written->toScale(max($written->getScale(), CurrencyPrecision::for($currency)));
    }
}
