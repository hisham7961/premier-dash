<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Economics;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Money\Money;
use Brick\Math\BigDecimal;

/**
 * What goods cost once they stand in the warehouse: what was paid for them and their share of every cost of the way, each
 * divided by the driver that was approved for it. All amounts are in one currency; whoever asks turns them over first.
 */
final class Landed
{
    /** The driver of a share as it is told. */
    private const NAMES = [
        BroughtIn::BY_VALUE => 'value', BroughtIn::BY_WEIGHT => 'weight', BroughtIn::BY_VOLUME => 'volume', BroughtIn::BY_QUANTITY => 'quantity', BroughtIn::BY_SHARE => 'given shares',
    ];

    /**
     * @param  list<Goods>  $goods
     * @param  list<BroughtIn>  $costs
     * @return array{lines: array<string, array{goods: Money, added: Money, landed: Metric, each: Metric, parts: list<Part>}>, unallocated: list<array{cost: BroughtIn, why: ?string, why_ar: ?string}>}
     */
    public static function of(array $goods, array $costs): array
    {
        $parts = array_fill_keys(array_map(static fn (Goods $one): string => $one->key, $goods), []);
        $outside = [];

        foreach ($costs as $cost) {
            $shares = $cost->amount === null ? null : Allocation::of($cost->amount, self::weights($goods, $cost), $cost->driver === null ? null : self::NAMES[$cost->driver]);

            if ($cost->amount !== null && ! $shares->isAllocated()) {
                $outside[] = ['cost' => $cost, 'why' => $shares->why, 'why_ar' => $shares->whyAr];
            }

            foreach (array_keys($parts) as $key) {
                $parts[$key][] = $shares?->isAllocated() === true
                    ? Part::allocated($cost->key, $cost->en, $cost->ar, $shares->each[$key], (string) $shares->driver)
                    : Part::missing($cost->key, $cost->en, $cost->ar);
            }
        }

        $lines = [];

        foreach ($goods as $one) {
            $lines[$one->key] = self::line($one, $parts[$one->key]);
        }

        return ['lines' => $lines, 'unallocated' => $outside];
    }

    /**
     * @param  list<Part>  $parts
     * @return array{goods: Money, added: Money, landed: Metric, each: Metric, parts: list<Part>}
     */
    private static function line(Goods $goods, array $parts): array
    {
        $added = array_reduce($parts, static fn (Money $sum, Part $one): Money => $one->amount === null ? $sum : $sum->plus($one->amount), Money::zero($goods->value->currency));
        // A cost is added here and taken off in a contribution. What makes the one an estimate makes the other one.
        $sure = Contribution::of(Metric::ok($goods->value), $parts)->amount;
        $landed = Metric::ok($goods->value->plus($added))->asSureAs($sure)->withMeta(array_filter(['before' => array_values(array_map(static fn (Part $one): string => $one->key, array_filter($parts, static fn (Part $one): bool => $one->standing === Part::MISSING)))]));
        $quantity = BigDecimal::of($goods->quantity);

        return [
            'goods' => $goods->value, 'added' => $added, 'landed' => $landed, 'parts' => $parts,
            'each' => $quantity->isZero() ? Metric::unavailable(Unavailable::NO_ACTIVITY) : Metric::ok($goods->value->plus($added)->dividedBy($quantity))->asSureAs($landed),
        ];
    }

    /**
     * @param  list<Goods>  $goods
     * @return array<string, ?string>
     */
    private static function weights(array $goods, BroughtIn $cost): array
    {
        $weights = [];

        foreach ($goods as $one) {
            $weights[$one->key] = match ($cost->driver) {
                BroughtIn::BY_VALUE => $one->value->toDecimalString(),
                BroughtIn::BY_WEIGHT => $one->weight,
                BroughtIn::BY_VOLUME => $one->volume,
                BroughtIn::BY_QUANTITY => $one->quantity,
                BroughtIn::BY_SHARE => $cost->shares[$one->key] ?? null,
                default => null,
            };
        }

        return $weights;
    }
}
