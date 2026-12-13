<?php

declare(strict_types=1);

namespace App\Domain\Money;

use App\Models\Currency;
use Illuminate\Support\Facades\Cache;

/**
 * How many decimal places a currency uses.
 *
 * Odoo is authoritative once currencies have synced (res.currency.decimal_places).
 * The config table is the fallback for a currency we have not mirrored yet.
 *
 * This matters a great deal here: KWD, BHD and OMR use THREE decimals, and rounding a
 * Kuwaiti dinar to two would quietly lose money on every figure in the dashboard.
 */
final class CurrencyPrecision
{
    private static ?array $cache = null;

    public static function for(string $currency): int
    {
        $currency = strtoupper($currency);

        self::$cache ??= self::load();

        if (isset(self::$cache[$currency])) {
            return self::$cache[$currency];
        }

        $configured = (array) config('premier.currency_decimals', []);

        return $configured[$currency] ?? (int) config('premier.default_currency_decimals', 2);
    }

    /**
     * @return array<string, int>
     */
    private static function load(): array
    {
        try {
            return Cache::remember('currency_precision_map', now()->addMinutes(30), function (): array {
                return Currency::query()
                    ->pluck('decimal_places', 'code')
                    ->map(fn ($v) => (int) $v)
                    ->all();
            });
        } catch (\Throwable) {
            // Before the first migration/sync there is no table to read; fall back to config.
            return [];
        }
    }

    public static function flush(): void
    {
        self::$cache = null;
        Cache::forget('currency_precision_map');
    }
}
