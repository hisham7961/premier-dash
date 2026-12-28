<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Commerce;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Intelligence\Economics\Contribution;
use App\Domain\Intelligence\Economics\Left;
use App\Domain\Intelligence\Economics\Part;
use App\Domain\Intelligence\Told\WhatAnOrderLeaves as Kind;

/** The costs that are taken off a sale of a store or a marketplace, by their names, and the figures they are read from. */
final class CostsOfASale
{
    public const string ADVERTISING = 'advertising';

    /** @var array<string, string> the figure of each cost */
    public const array FIGURES = [
        Kind::GOODS => 'store_goods_cost', Kind::MARKETPLACE_FEE => 'store_marketplace_fees', Kind::PAYMENT_FEE => 'store_payment_fees', Kind::DELIVERY => 'store_delivery_cost', Kind::WAY_BACK => 'store_way_back_cost',
        Kind::DISPUTE => 'store_lost_to_disputes',
    ];

    private const array NAMES = [
        Kind::GOODS => ['Cost of the goods', 'تكلفة البضاعة'], Kind::MARKETPLACE_FEE => ['Kept by the marketplace', 'ما احتجزه السوق'], Kind::PAYMENT_FEE => ['Payment fee', 'رسوم الدفع'],
        Kind::DELIVERY => ['Delivery', 'التوصيل'], Kind::WAY_BACK => ['Way back', 'طريق العودة'], Kind::DISPUTE => ['Lost to disputes', 'خسائر الاعتراضات'], self::ADVERTISING => ['Advertising', 'الإعلان'],
    ];

    /** @return array{en: string, ar: string} */
    public static function called(string $cost): array
    {
        return ['en' => self::NAMES[$cost][0], 'ar' => self::NAMES[$cost][1]];
    }

    public static function part(string $cost, Metric $figure): Part
    {
        return Part::from($cost, self::NAMES[$cost][0], self::NAMES[$cost][1], $figure);
    }

    /**
     * What many orders left together, out of the figures of those whose goods have a known cost. An order without one is
     * in neither side: its sale over the costs of the others would show a margin nobody made.
     *
     * @param  array<string, Metric>  $figures  `store_sales_kept` and those of {@see self::FIGURES}, of the orders with a known cost
     */
    public static function left(array $figures): Left
    {
        $sale = $figures['store_sales_kept'] ?? Metric::unavailable(Unavailable::NO_ACTIVITY);

        return Contribution::of($sale, array_map(static fn (string $cost): Part => self::part($cost, $figures[self::FIGURES[$cost]] ?? Metric::unavailable(Unavailable::NO_COST_BASIS)), array_keys(self::FIGURES)));
    }
}
