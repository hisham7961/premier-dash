<?php

declare(strict_types=1);

namespace App\Domain\Analytics\Support;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Facades\DB;

/**
 * The unit a product is kept in, and the one place a quantity is brought to it.
 *
 * Odoo keeps the shelf in the unit of the product and lets every document line be written in
 * another one of the same category. Demand, arrivals, the price paid and what stood on the shelf
 * are only one subject once they are in one unit, and that unit is the product's own. The ratios
 * are the ones Odoo gives for the two units: a quantity is first brought to the reference unit of
 * the category ({@see UnitBasis::toReference()}) and then divided, once, by the ratio of this unit.
 */
final class ProductUnit
{
    /** As many places as a quotient that does not come out is written to. Odoo itself keeps six. */
    private const PLACES = 12;

    private function __construct(
        public readonly int $id,
        public readonly string $name,
        /** What this unit converts within: see {@see UnitBasis::group()}. */
        public readonly string $group,
        /** How many of the reference unit one of this unit holds, as Odoo gives it. */
        public readonly BigDecimal $ratio,
    ) {}

    /**
     * The units of these products. A product whose unit is not known, or has no ratio, has no entry.
     *
     * @param  list<int>  $productIds  products the caller already has in its scope
     * @return array<int, self>
     */
    public static function of(array $productIds): array
    {
        if ($productIds === []) {
            return [];
        }

        $found = [];

        foreach (array_chunk($productIds, 5000) as $some) {
            $rows = DB::table('products as p')
                ->join('units_of_measure as u', 'u.id', '=', 'p.uom_id')
                ->whereIn('p.id', $some)
                ->whereRaw(UnitBasis::usable('u'))
                ->selectRaw('p.id as product_id, u.id, u.name, '.UnitBasis::group('u').' as grp, '.UnitBasis::toReference('u').' as ratio')
                ->get();

            foreach ($rows as $row) {
                $found[(int) $row->product_id] = new self(
                    (int) $row->id,
                    (string) $row->name,
                    (string) $row->grp,
                    BigDecimal::of((string) $row->ratio),
                );
            }
        }

        return $found;
    }

    /** A quantity counted in the reference unit of the category, in this unit. */
    public function fromReference(BigDecimal $quantity): BigDecimal
    {
        return self::plain($quantity->dividedBy($this->ratio, self::PLACES, RoundingMode::HalfUp));
    }

    /** Whether a unit with this ratio, of the same category, is as large as this one. */
    public function isAsLargeAs(BigDecimal $ratio): bool
    {
        return $this->ratio->isEqualTo($ratio);
    }

    private static function plain(BigDecimal $quantity): BigDecimal
    {
        return BigDecimal::of(UnitBasis::trim((string) $quantity));
    }
}
