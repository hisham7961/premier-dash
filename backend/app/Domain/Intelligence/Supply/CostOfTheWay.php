<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Supply;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Intelligence\Economics\BroughtIn;
use App\Domain\Intelligence\Economics\Goods;
use App\Domain\Intelligence\Economics\Landed;
use App\Domain\Money\Money;
use Brick\Math\BigDecimal;

/**
 * What a consignment cost until it stood in the store. {@see Landed} divides the bills among the articles; here is said
 * which bills are a cost at all, and which of them the books hold already.
 *
 * A tax that comes back is none. Of one nobody said whether it does, nothing is added and the figure says that it is
 * before it. A bill nobody said how to divide is a cost of the whole consignment and of no article.
 */
final class CostOfTheWay
{
    private const TAX = 'tax';

    /**
     * @param  list<WayLine>  $lines
     * @param  list<WayCost>  $costs
     * @param  bool  $isClosed  nothing more of it is to come: what is missing by now did not arrive
     */
    public static function of(array $lines, array $costs, string $currency, bool $isClosed): WayTold
    {
        $back = array_values(array_filter($costs, static fn (WayCost $one): bool => $one->comesBack === true));
        $open = array_values(array_filter($costs, static fn (WayCost $one): bool => $one->comesBack !== true && ($one->amount === null || ($one->kind === self::TAX && $one->comesBack === null))));
        $borne = array_values(array_filter($costs, static fn (WayCost $one): bool => $one->comesBack !== true && ! in_array($one, $open, true)));
        $before = [array_map(static fn (WayCost $one): string => mb_strtolower($one->en), $open), array_map(static fn (WayCost $one): string => $one->ar, $open)];
        $sure = static fn (Metric $figure): Metric => $open === [] ? $figure : $figure->doubted('Without '.implode(', ', $before[0]).': it is not known what of it stays a cost.', 'من دون '.implode('، ', $before[1]).': لا يُعرف ما يبقى منها تكلفة.', ['before' => array_map(static fn (WayCost $one): string => $one->key, $open)]);
        $added = $sure(Metric::ok(self::sum($borne, $currency)));
        $priced = $lines !== [] && array_all($lines, static fn (WayLine $one): bool => $one->value !== null);
        $goods = $priced ? Metric::ok(array_reduce($lines, static fn (Money $sum, WayLine $one): Money => $sum->plus($one->value ?? $sum), Money::zero($currency))) : self::noPrice();
        $counted = $priced && array_all($lines, static fn (WayLine $one): bool => $one->quantity !== null);
        $divided = $counted ? Landed::of(
            array_map(static fn (WayLine $one): Goods => new Goods($one->key, (string) $one->quantity, $one->value ?? Money::zero($currency), $one->weight, $one->volume), $lines),
            array_map(static fn (WayCost $one): BroughtIn => new BroughtIn($one->key, $one->en, $one->ar, in_array($one, $open, true) ? null : $one->amount, $one->driver, $one->shares), [...$borne, ...$open]),
        ) : ['lines' => [], 'unallocated' => []];
        $by = array_column(array_map(static fn (WayCost $one): array => ['key' => $one->key, 'its' => $one], $borne), 'its', 'key');
        $told = [];

        foreach ($lines as $one) {
            $its = $divided['lines'][$one->key] ?? null;
            $told[$one->key] = $its === null
                ? ['landed' => self::noPrice(), 'each' => self::noPrice(), 'each_arrived' => null, 'parts' => []]
                : ['landed' => $its['landed'], 'each' => $its['each'], 'each_arrived' => self::eachThatArrived($one, $its['landed'], $isClosed), 'parts' => $its['parts']];
        }

        return new WayTold(
            $goods, $added, $goods->isAvailable() ? Metric::ok(self::money($goods, $currency)->plus(self::sum($borne, $currency)))->asSureAs($added) : $goods,
            self::outside($borne, $currency, $sure), Metric::ok(self::sum($back, $currency)), $told,
            array_map(static fn (array $one): array => ['cost' => $by[$one['cost']->key], 'why' => (string) $one['why'], 'why_ar' => (string) $one['why_ar']], $divided['unallocated']), $open,
            array_filter(array_column(array_map(static fn (WayCost $one): array => ['key' => $one->key, 'its' => $one->amount], $borne), 'its', 'key')),
            array_filter(array_column(array_map(static fn (WayLine $one): array => ['key' => $one->key, 'its' => $one->value], $lines), 'its', 'key')),
        );
    }

    /**
     * Some lines of one consignment that are one article: what all its pieces came to together, over all of them.
     *
     * @param  non-empty-array<array-key, WayLine>  $lines  by their key in what the consignment came to
     * @return array{pieces: BigDecimal, landed: Metric, goods: Metric, each: Metric, each_arrived: ?Metric}
     */
    public static function together(array $lines, WayTold $told, string $currency, bool $isClosed): array
    {
        $its = array_intersect_key($told->lines, $lines);
        $sum = static fn (array $some): Metric => array_find($some, static fn (Metric $one): bool => $one->money() === null)
            ?? Metric::ok(array_reduce($some, static fn (Money $all, Metric $one): Money => $all->plus($one->money() ?? Money::zero($currency)), Money::zero($currency)))->asSureAs(...array_values($some));
        $count = static fn (string $what): ?string => array_any($lines, static fn (WayLine $one): bool => $one->{$what} === null) ? null
            : (string) array_reduce($lines, static fn (BigDecimal $all, WayLine $one): BigDecimal => $all->plus((string) $one->{$what}), BigDecimal::zero());
        $landed = $sum(array_column($its, 'landed'));
        $pieces = BigDecimal::of($count('quantity') ?? '0');
        $all = new WayLine((string) array_key_first($lines), $count('quantity'), null, $count('received'));

        return [
            'pieces' => $pieces, 'landed' => $landed, 'goods' => $sum(array_map(static fn (WayLine $one): Metric => $one->value === null ? self::noPrice() : Metric::ok($one->value), $lines)),
            'each' => count($its) === 1 || $landed->money() === null || ! $pieces->isPositive() ? $its[array_key_first($its)]['each'] : Metric::ok($landed->money()->dividedBy($pieces))->asSureAs($landed),
            'each_arrived' => self::eachThatArrived($all, $landed, $isClosed),
        ];
    }

    /** What was lost on the way was paid for as well: those that came bear it. While some may still come, nobody bears anything. */
    private static function eachThatArrived(WayLine $line, Metric $landed, bool $isClosed): ?Metric
    {
        if (! $isClosed || $line->received === null || $line->quantity === null || $landed->money() === null) {
            return null;
        }

        $came = BigDecimal::of($line->received);

        return match (true) {
            $came->isGreaterThanOrEqualTo($line->quantity) => null,
            $came->isPositive() => Metric::ok($landed->money()->dividedBy($came))->asSureAs($landed),
            default => Metric::unavailable(Unavailable::NO_ACTIVITY),
        };
    }

    /**
     * @param  list<WayCost>  $borne
     * @param  callable(Metric): Metric  $sure
     */
    private static function outside(array $borne, string $currency, callable $sure): Metric
    {
        $silent = array_filter($borne, static fn (WayCost $one): bool => $one->isInStock === null);
        $told = $sure(Metric::ok(self::sum(array_values(array_filter($borne, static fn (WayCost $one): bool => $one->isInStock !== true)), $currency)));

        return $silent === [] ? $told : $told->doubted('Of some of it nobody said whether the books hold it already.', 'لم يذكر أحد عن بعضها ما إذا كانت الدفاتر تتضمنها.');
    }

    /** @param  list<WayCost>  $costs */
    private static function sum(array $costs, string $currency): Money
    {
        return array_reduce($costs, static fn (Money $sum, WayCost $one): Money => $one->amount === null ? $sum : $sum->plus($one->amount), Money::zero($currency));
    }

    private static function money(Metric $figure, string $currency): Money
    {
        return $figure->money() ?? Money::zero($currency);
    }

    private static function noPrice(): Metric
    {
        return Metric::missing(Unavailable::DATA_NOT_AVAILABLE, 'Not every article of it has a price, a quantity and a rate of its day.', 'ليس لكل أصنافها سعر وكمية وسعر صرف ليومها.');
    }
}
