<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Reorder;

use Illuminate\Support\Facades\DB;

/**
 * Whose stock Odoo counts at all. A service and goods that are not tracked have no line of stock because none is ever
 * kept, so no line says nothing about them, while of what is counted it says that the shelf is empty.
 */
final class KeptOnAShelf
{
    /**
     * @param  list<int>  $productIds
     * @return list<int> those of them that are counted, or were
     */
    public static function among(array $productIds): array
    {
        return $productIds === [] ? [] : DB::table('products')->whereIn('id', $productIds)
            ->where(static fn ($its) => $its->where('is_storable', true)
                ->orWhereExists(static fn ($line) => $line->selectRaw('1')->from('inventory_balances')->whereColumn('inventory_balances.product_id', 'products.id')))
            ->orderBy('id')->pluck('id')->map(intval(...))->all();
    }
}
