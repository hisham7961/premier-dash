<?php

declare(strict_types=1);

namespace App\Domain\Connect\Adapters\Shapes;

use App\Domain\Connect\Contracts\ShapesARow;
use Brick\Math\BigDecimal;
use Brick\Math\Exception\MathException;

/**
 * A line of the daily report of App Store Connect: so many units of one thing in one country, and what the owner gets for
 * each. A unit taken back is told with a minus. Here the units are one row and what they brought another, in its currency.
 */
final class AppSales implements ShapesARow
{
    /** What tells one line from another: all that is not counted. A column Apple adds one day changes nothing here. */
    private const OF = [
        'SKU', 'Version', 'Product Type Identifier', 'Developer Proceeds', 'Customer Currency', 'Country Code', 'Currency of Proceeds', 'Apple Identifier', 'Customer Price', 'Promo Code',
        'Parent Identifier', 'Subscription', 'Period', 'CMB', 'Device', 'Supported Platforms', 'Proceeds Reason', 'Preserved Pricing', 'Client', 'Order Type',
    ];

    public function shape(string $dataset, array $told): array
    {
        $type = strtoupper((string) ($told['Product Type Identifier'] ?? ''));
        $told['@what'] = substr(hash('sha256', implode("\x1f", array_map(static fn (string $column): string => trim((string) ($told[$column] ?? '')), self::OF))), 0, 24);
        $told['@app'] = trim((string) ($told['Parent Identifier'] ?? '')) ?: ($told['SKU'] ?? null);

        try {
            $units = BigDecimal::of((string) ($told['Units'] ?? ''));
            $each = BigDecimal::of((string) ($told['Developer Proceeds'] ?? ''))->abs();
        } catch (MathException) {
            return [$told];
        }

        $rows = [['@measure' => $units->isNegative() ? 'refunds' : self::measure($type), '@value' => (string) $units->abs(), '@unit' => 'units'] + $told];
        $proceeds = $units->multipliedBy($each);

        return $proceeds->isZero() ? $rows : [...$rows, ['@measure' => 'proceeds', '@value' => (string) $proceeds, '@unit' => strtolower((string) ($told['Currency of Proceeds'] ?? ''))] + $told];
    }

    private static function measure(string $type): string
    {
        return match (true) {
            str_starts_with($type, 'IA3') => 'restored',
            str_starts_with($type, 'IA'), str_starts_with($type, 'FI') => 'in_app_purchases',
            preg_match('/^F?7/', $type) === 1 => 'updates',
            str_starts_with($type, '3') => 'redownloads',
            preg_match('/^F?1/', $type) === 1 => 'downloads',
            default => 'other_units',
        };
    }
}
