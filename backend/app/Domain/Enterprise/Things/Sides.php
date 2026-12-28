<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Things;

use App\Domain\Access\Permissions as P;
use App\Models\User;

/**
 * Who may read what an origin says of a thing: what the sources tell with the right of its area, what stands in Odoo with
 * the right of its page there. Whoever may not is told that there is something and nothing of it.
 */
final class Sides
{
    private const OF_A_SOURCE = [
        'product' => P::ENTERPRISE_VIEW_COMMERCE, 'order' => P::ENTERPRISE_VIEW_COMMERCE, 'customer' => P::ENTERPRISE_VIEW_CUSTOMERS, 'campaign' => P::ENTERPRISE_VIEW_MARKETING,
        'supplier' => P::ENTERPRISE_VIEW_SUPPLY, 'place' => P::ENTERPRISE_VIEW_SUPPLY, 'project' => P::ENTERPRISE_VIEW_TECHNOLOGY,
    ];

    private const OF_THE_MIRROR = [
        'product' => P::PRODUCTS_VIEW, 'order' => P::SALES_VIEW, 'customer' => P::SALES_VIEW_CUSTOMERS, 'supplier' => P::PURCHASES_VIEW, 'place' => P::INVENTORY_VIEW,
    ];

    public static function mayRead(User $reader, string $kind, string $origin): bool
    {
        $needs = str_starts_with($origin, 'odoo:') ? self::OF_THE_MIRROR[$kind] ?? null : self::OF_A_SOURCE[$kind];

        return $needs !== null && $reader->hasPermission($needs);
    }

    /** The right that opens what the sources tell of such a thing. */
    public static function needs(string $kind): string
    {
        return self::OF_A_SOURCE[$kind];
    }

    /** @return list<string> the kinds of which somebody may read what the sources say */
    public static function kindsFor(User $reader): array
    {
        return array_keys(array_filter(self::OF_A_SOURCE, $reader->hasPermission(...)));
    }
}
