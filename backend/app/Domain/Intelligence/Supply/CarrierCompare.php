<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Supply;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * Two carriers beside each other, like with like: only parcels of the same promise, country, class of weight and way of
 * paying, and only where both had enough of them. Each such kind counts as much on one side as on the other, so a
 * carrier that got the hard parcels is not the worse one for it. Where there is no such kind it is not compared, and it
 * is said why.
 *
 * A zone is a word of one carrier and means nothing at another: the country stands in its place.
 */
final class CarrierCompare
{
    /** Parcels that came to an end, of one kind and carrier, before they say anything. */
    public const LEAST = 30;

    public const RATES = ['delivered', 'first', 'returned', 'days', 'on_time', 'cost'];

    /**
     * @param  list<CarrierCell>  $one
     * @param  list<CarrierCell>  $other
     * @return array{why: ?string, kinds: int, parcels: array{0: int, 1: int}, of: array{0: int, 1: int}, one: array<string, Metric>, other: array<string, Metric>}
     */
    public static function of(array $one, array $other): array
    {
        $by = static fn (array $cells): array => array_column(array_map(static fn (CarrierCell $its): array => ['mark' => $its->mark(), 'its' => $its], array_values(array_filter($cells, static fn (CarrierCell $its): bool => $its->mark() !== null && $its->closed >= self::LEAST))), 'its', 'mark');
        [$mine, $theirs] = [$by($one), $by($other)];
        $kinds = array_keys(array_intersect_key($mine, $theirs));
        $all = static fn (array $cells): int => array_sum(array_map(static fn (CarrierCell $its): int => $its->closed, $cells));
        $of = [$all($one), $all($other)];

        if ($kinds === []) {
            $none = array_fill_keys(self::RATES, Metric::unavailable(Unavailable::NOTHING_TO_COMPARE));

            return ['why' => self::why($one, $other, $of), 'kinds' => 0, 'parcels' => [0, 0], 'of' => $of, 'one' => $none, 'other' => $none];
        }

        $told = ['one' => [], 'other' => []];

        foreach (self::RATES as $rate) {
            [$sums, $weighs] = [[BigDecimal::zero(), BigDecimal::zero()], 0];

            foreach ($kinds as $kind) {
                [$a, $b] = [self::rate($mine[$kind], $rate), self::rate($theirs[$kind], $rate)];

                if ($a !== null && $b !== null) {
                    $weight = $mine[$kind]->closed + $theirs[$kind]->closed;
                    $sums = [$sums[0]->plus($a->multipliedBy($weight)), $sums[1]->plus($b->multipliedBy($weight))];
                    $weighs += $weight;
                }
            }

            foreach (['one' => $mine, 'other' => $theirs] as $side => $cells) {
                $told[$side][$rate] = $weighs === 0 ? Metric::unavailable(Unavailable::DATA_NOT_AVAILABLE) : Metric::ok($sums[$side === 'one' ? 0 : 1]->dividedBy($weighs, 6, RoundingMode::HalfUp));
                $silent = $rate === 'cost' ? array_sum(array_map(static fn (CarrierCell $its): int => $its->backUntold, array_intersect_key($cells, array_flip($kinds)))) : 0;
                $told[$side][$rate] = $silent === 0 ? $told[$side][$rate] : $told[$side][$rate]->doubted("At least: for {$silent} parcels that came back nobody says what the way back cost.", "على الأقل: {$silent} طرداً عاد ولم يذكر أحد كلفة عودته.");
            }
        }

        return ['why' => null, 'kinds' => count($kinds), 'parcels' => [$all(array_intersect_key($mine, array_flip($kinds))), $all(array_intersect_key($theirs, array_flip($kinds)))], 'of' => $of, ...$told];
    }

    /** What it costs to bring one parcel to a customer: those that came back were paid for as well. */
    private static function rate(CarrierCell $its, string $rate): ?BigDecimal
    {
        $part = static fn (int|string $some, int $of, int $times = 100): ?BigDecimal => $of === 0 ? null : BigDecimal::of($some)->multipliedBy($times)->dividedBy($of, 8, RoundingMode::HalfUp);

        return match ($rate) {
            'delivered' => $part($its->delivered, $its->closed), 'returned' => $part($its->returned, $its->closed),
            'first' => $its->tried < self::LEAST ? null : $part($its->first, $its->tried),
            'days' => $its->timed < self::LEAST ? null : $part($its->days, $its->timed, 1),
            'on_time' => $its->promised < self::LEAST ? null : $part($its->onTime, $its->promised),
            default => $its->priced < $its->closed ? null : $part($its->cost, $its->delivered, 1),
        };
    }

    /**
     * @param  list<CarrierCell>  $one
     * @param  list<CarrierCell>  $other
     * @param  array{0: int, 1: int}  $of
     */
    private static function why(array $one, array $other, array $of): string
    {
        if (min($of) < self::LEAST) {
            return 'few';
        }

        foreach (['service', 'country', 'weight', 'paying'] as $side) {
            $has = static fn (array $cells): array => array_filter(array_unique(array_map(static fn (CarrierCell $its): string => $its->by($side), $cells)));
            [$a, $b] = [$has($one), $has($other)];

            if ($a === [] || $b === []) {
                return 'no_'.$side;
            }

            if (array_intersect($a, $b) === []) {
                return $side;
            }
        }

        return 'few_alike';
    }
}
