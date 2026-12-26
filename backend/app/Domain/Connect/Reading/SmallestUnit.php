<?php

declare(strict_types=1);

namespace App\Domain\Connect\Reading;

/**
 * How many places the smallest unit of a currency stands behind its main one, as ISO 4217 has it. What an Odoo account
 * keeps for itself (`App\Domain\Money\CurrencyPrecision`) says how that account rounds, and nothing about the provider.
 */
final class SmallestUnit
{
    private const NONE = ['BIF', 'CLP', 'DJF', 'GNF', 'ISK', 'JPY', 'KMF', 'KRW', 'PYG', 'RWF', 'UGX', 'UYI', 'VND', 'VUV', 'XAF', 'XOF', 'XPF'];

    private const THREE = ['BHD', 'IQD', 'JOD', 'KWD', 'LYD', 'OMR', 'TND'];

    private const FOUR = ['CLF', 'UYW'];

    public static function places(string $currency): int
    {
        return match (true) {
            in_array($currency, self::NONE, true) => 0,
            in_array($currency, self::THREE, true) => 3,
            in_array($currency, self::FOUR, true) => 4,
            default => 2,
        };
    }
}
