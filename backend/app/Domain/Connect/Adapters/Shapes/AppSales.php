<?php

declare(strict_types=1);

namespace App\Domain\Connect\Adapters\Shapes;

use App\Domain\Connect\Contracts\LaidAside;
use App\Domain\Connect\Contracts\ShapesARow;
use Brick\Math\BigDecimal;
use Brick\Math\Exception\MathException;

/**
 * A line of the daily report of App Store Connect: so many units of one thing in one country, and what the owner gets for
 * each. A unit taken back is told with a minus, and so is one that was credited because it was bought again in a bundle.
 * Here the units are one row and what they brought another, in its currency.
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
            $price = BigDecimal::of((string) ($told['Customer Price'] ?? '0') ?: '0');
        } catch (MathException) {
            return [$told];
        }

        // A refund of a part of the price, as Apple writes it. For how many units the amount stands is not said, so no sum is made of it.
        if ($units->isZero() && ! ($each->isZero() && $price->isZero())) {
            throw new LaidAside('not_an_amount', $told['@what']);
        }

        $isTakenBack = $units->isNegative();
        $isOfABundle = strtoupper(trim((string) ($told['CMB'] ?? ''))) === 'CMB-C';

        $rows = [['@measure' => $isTakenBack ? ($isOfABundle ? 'bundle_credits' : 'refunds') : self::measure($type), '@value' => (string) $units->abs(), '@unit' => 'units'] + $told];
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
