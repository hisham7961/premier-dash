<?php

declare(strict_types=1);

namespace World;

/** Things to sell where no books say what is sold. Every name, number and price is made up. */
final class Catalogue
{
    private const THINGS = [
        // name, category, price and cost in dinars, grams, days it keeps
        ['Vitamin C 1000 tablets', 'Supplements', 6.5, 3.1, 180, 540], ['Omega-3 capsules', 'Supplements', 9.9, 5.2, 260, 540], ['Hand cream', 'Care', 4.25, 1.9, 150, 720],
        ['Digital thermometer', 'Devices', 7.75, 4.0, 90, null], ['Blood pressure monitor', 'Devices', 24.5, 15.2, 620, null], ['Baby shampoo', 'Care', 3.4, 1.55, 420, 720],
        ['Protein bar box', 'Food', 8.9, 5.6, 780, 240], ['Sunscreen SPF 50', 'Care', 7.2, 3.3, 130, 540], ['Heating pad', 'Devices', 13.5, 8.1, 900, null], ['Collagen powder', 'Supplements', 16.9, 9.4, 380, 420],
        ['Nitrile gloves box', 'Supplies', 3.9, 2.6, 520, 1080], ['Electric toothbrush', 'Devices', 19.5, 11.8, 340, null], ['Honey jar', 'Food', 11.0, 6.7, 640, 720], ['Eye drops', 'Care', 2.85, 1.2, 40, 360],
        ['Yoga mat', 'Sport', 9.25, 4.9, 1400, null], ['Air humidifier', 'Devices', 27.0, 17.5, 2100, null], ['Baby wipes carton', 'Supplies', 6.1, 4.2, 3600, 720], ['Gift basket', 'Food', 22.0, 13.0, 1900, 180],
    ];

    /** @return list<array{sku: string, barcode: ?string, name: string, brand: string, category: string, price: int, cost: ?int, grams: int, keeps: ?int}> */
    public static function of(string $currency, float $forADinar = 1.0): array
    {
        $places = 10 ** Money::places($currency);
        $all = [self::abc($currency, $forADinar)];

        foreach (self::THINGS as $at => [$name, $category, $price, $cost, $grams, $keeps]) {
            $all[] = [
                'sku' => sprintf('INV-%04d', 201 + $at), 'barcode' => self::barcode(201 + $at), 'name' => $name.' (example)', 'brand' => ['Nadira', 'Warda', 'Safina'][$at % 3].' example', 'category' => $category,
                'price' => (int) round($price * $forADinar * $places), 'cost' => (int) round($cost * $forADinar * $places), 'grams' => $grams, 'keeps' => $keeps,
            ];
        }

        return $all;
    }

    /** The article whose number every company of the world uses for something of its own. @return array{sku: string, barcode: ?string, name: string, brand: string, category: string, price: int, cost: ?int, grams: int, keeps: ?int} */
    public static function abc(string $currency, float $forADinar = 1.0): array
    {
        $places = 10 ** Money::places($currency);

        return [
            'sku' => 'ABC', 'barcode' => null, 'name' => 'Travel kit '.$currency.' (example)', 'brand' => 'Nadira example', 'category' => 'Supplies',
            'price' => (int) round(12.5 * $forADinar * $places), 'cost' => (int) round(7.4 * $forADinar * $places), 'grams' => 450, 'keeps' => null,
        ];
    }

    /** Thirteen digits out of the range a shop may give to its own goods, with the digit that proves them. */
    public static function barcode(int $number): string
    {
        $twelve = sprintf('29%010d', $number);
        $sum = 0;

        foreach (str_split($twelve) as $at => $digit) {
            $sum += (int) $digit * ($at % 2 === 0 ? 1 : 3);
        }

        return $twelve.((10 - $sum % 10) % 10);
    }
}
