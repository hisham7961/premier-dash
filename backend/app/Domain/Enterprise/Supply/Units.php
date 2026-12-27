<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Supply;

use App\Domain\Analytics\Support\ProductUnit;
use App\Domain\Analytics\Support\UnitBasis;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\DB;

/**
 * How many of an article's own unit one of the unit holds that a store counts in. The books say it for their articles.
 * A store that names no unit, or calls it a piece, counts pieces; of any other word nobody knows how many it holds.
 */
final readonly class Units
{
    /** What a single piece is called. */
    private const PIECE = ['piece', 'pieces', 'pc', 'pcs', 'unit', 'units', 'each', 'ea', 'item', 'items', 'قطعة', 'قطع', 'وحدة', 'وحدات'];

    /**
     * @param  array<int, ProductUnit>  $own  by the article of the books
     * @param  array<string, array<string, ?BigDecimal>>  $others  by group and name, how much of the reference one holds; null where two of a name hold another number
     */
    private function __construct(private array $own, private array $others) {}

    /** @param  list<int>  $books  articles of the books */
    public static function of(array $books): self
    {
        $own = ProductUnit::of($books);
        $others = [];

        if ($own !== []) {
            $groups = array_values(array_unique(array_map(static fn (ProductUnit $one): string => $one->group, $own)));
            $rows = DB::table('units_of_measure as u')->whereNull('u.removed_at')->whereRaw(UnitBasis::usable('u'))->whereIn(DB::raw(UnitBasis::group('u')), $groups)->selectRaw(UnitBasis::group('u').' as grp, u.name, '.UnitBasis::toReference('u').' as ratio')->get();

            foreach ($rows as $one) {
                [$name, $ratio] = [self::word((string) $one->name), BigDecimal::of((string) $one->ratio)];
                $was = $others[$one->grp][$name] ?? $ratio;
                $others[$one->grp][$name] = array_key_exists($name, $others[$one->grp] ?? []) && ! ($others[$one->grp][$name]?->isEqualTo($ratio) ?? false) ? null : $was;
            }
        }

        return new self($own, $others);
    }

    /** @return ?BigDecimal null where the unit is named and nobody says how many of the article it holds */
    public function holds(?string $unit, ?int $book): ?BigDecimal
    {
        $name = self::word($unit);
        $own = $book === null ? null : $this->own[$book] ?? null;

        if ($name === '' || ($own !== null && self::isOne($name, self::word($own->name)))) {
            return BigDecimal::one();
        }

        if ($own === null) {
            return in_array($name, self::PIECE, true) ? BigDecimal::one() : null;
        }

        $of = $this->others[$own->group] ?? [];
        $ratio = $of[$name] ?? array_find($of, static fn (?BigDecimal $its, string $called): bool => self::isOne($name, $called));

        return $ratio === null ? null : $own->fromReference($ratio);
    }

    public static function word(?string $unit): string
    {
        return mb_strtolower(trim((string) $unit));
    }

    private static function isOne(string $one, string $other): bool
    {
        return $one === $other || (in_array($one, self::PIECE, true) && in_array($other, self::PIECE, true));
    }
}
