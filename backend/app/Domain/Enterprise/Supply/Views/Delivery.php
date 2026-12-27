<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Supply\Views;

use App\Domain\Access\Permissions as P;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Enterprise\Supply\Deliveries;
use App\Domain\Enterprise\Supply\Rates;
use App\Domain\Enterprise\Supply\SupplyCoverage;
use App\Domain\Enterprise\Views\Answer;
use App\Domain\Enterprise\Views\Ask;
use App\Domain\Enterprise\Views\Blocks\Bars;
use App\Domain\Enterprise\Views\Blocks\Beside;
use App\Domain\Enterprise\Views\Blocks\Block;
use App\Domain\Enterprise\Views\Blocks\Column;
use App\Domain\Enterprise\Views\Blocks\Figures;
use App\Domain\Enterprise\Views\Blocks\Sentences;
use App\Domain\Enterprise\Views\Blocks\Table;
use App\Domain\Enterprise\Views\Building;
use App\Domain\Enterprise\Views\Filter;
use App\Domain\Enterprise\Views\Unit;
use App\Domain\Enterprise\Views\View;
use App\Domain\Enterprise\Views\ViewDefinition;
use App\Domain\Intelligence\Supply\CarrierCell;
use App\Domain\Intelligence\Supply\CarrierCompare;
use App\Domain\Money\Money;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/** The last part of the way: how the carriers did, what a parcel that really arrived cost, and how quick the own store was. */
final readonly class Delivery implements View
{
    use OfSupply;

    public const KEY = 'supply.delivery';

    private const TILES = ['parcels_sent', 'parcel_first_try_rate', 'average_parcel_days', 'parcel_return_rate', 'average_parcel_cost', 'cod_with_carriers'];

    /** How a carrier did, in this order. */
    private const BETTER = ['delivered' => true, 'first' => true, 'returned' => false, 'days' => false, 'on_time' => true, 'cost' => false];

    public function __construct(private Deliveries $deliveries, private SupplyCoverage $coverage, private Rates $rates, private Told $told) {}

    public function definition(): ViewDefinition
    {
        return new ViewDefinition(self::KEY, 'supply', self::say('delivery.title'), self::say('delivery.about'), [P::ENTERPRISE_VIEW_SUPPLY], ['D06.09', 'D06.10', 'S9.1.3'], ['parcels', 'orders'], [Filter::SOURCE]);
    }

    public function answer(Ask $ask): Answer
    {
        $coverage = $this->coverage->of($ask->companies, ['parcels']);

        if (! SupplyCoverage::tellsAny($ask->companies, 'parcels')) {
            return self::nothingYet($ask, 'parcels', $coverage);
        }

        $currency = $ask->currency ?? $this->rates->ownOf($ask->companies[0]);
        $source = $ask->only(Filter::SOURCE) === null ? null : (string) $ask->only(Filter::SOURCE);
        $its = $this->deliveries->of($ask->companies, $ask->days, $currency, $source);
        $gaps = array_values(array_filter([$its['unpriced'] > 0 ? self::say('delivery.unpriced', ['n' => $its['unpriced']]) : null, $its['foreign'] > 0 ? self::say('delivery.foreign', ['n' => $its['foreign'], 'currency' => $currency]) : null]));

        return Building::for($ask)
            ->block('glance', self::say('delivery.glance'), fn (): Figures => new Figures('glance', self::say('delivery.glance'), $this->told->tiles($ask, self::TILES, $source === null ? [] : ['source' => [(int) $source]])))
            ->block('carriers', self::say('delivery.carriers'), static fn (): ?Table => self::carriers($ask, $its, $currency))
            ->block('beside', self::say('delivery.beside'), static fn (): array => self::beside($its, $currency))
            ->block('kinds', self::say('delivery.kinds'), static fn (): ?Table => self::kinds($ask, $its, $currency))
            ->block('door', self::say('delivery.door'), static fn (): ?Table => self::door($its, $currency))
            ->block('zones', self::say('delivery.zones'), fn (): ?Table => $source !== null ? null : $this->zones($ask))
            ->block('failures', self::say('delivery.failures'), fn (): ?Bars => $this->failures($ask))
            ->block('packing', self::say('delivery.packing'), fn (): ?Table => $this->packing($ask))
            ->block('charged', self::say('delivery.charged'), fn (): ?Table => $this->charged($ask))
            ->answer($coverage, $gaps, self::say('delivery.method', ['n' => CarrierCompare::LEAST, 'currency' => $currency]));
    }

    /**
     * What stands for one or for some of these cells together, each rate over those parcels that say it.
     *
     * @param  list<CarrierCell>  $cells
     * @return array<string, Metric>
     */
    private static function rates(array $cells, string $currency): array
    {
        $sum = static fn (string $what): int => array_sum(array_column($cells, $what));
        $part = static fn (int $some, int $of): Metric => $of === 0 ? Metric::unavailable(Unavailable::DATA_NOT_AVAILABLE) : Unit::on(Metric::ok(BigDecimal::of($some * 100)->dividedBy($of, 1, RoundingMode::HalfUp)), Unit::PERCENT);
        $add = static fn (string $what): BigDecimal => array_reduce($cells, static fn (BigDecimal $all, CarrierCell $one): BigDecimal => $all->plus($one->{$what}), BigDecimal::zero());
        [$closed, $priced, $delivered, $there, $silent] = [$sum('closed'), $sum('priced'), $sum('delivered'), $sum('pricedThere'), $sum('backUntold')];
        // Over the parcels that say what they cost, and what is told of those that arrived among them.
        $cost = $there === 0 ? Metric::unavailable(Unavailable::DATA_NOT_AVAILABLE) : Metric::ok(Money::of((string) $add('cost'), $currency)->dividedBy($there));

        foreach (array_filter([$priced < $closed ? self::say('delivery.some_unpriced', ['n' => $closed - $priced]) : null, $silent > 0 ? self::say('delivery.back_untold', ['n' => $silent]) : null]) as $said) {
            $cost = $cost->doubted($said->in('en'), $said->in('ar'));
        }

        return [
            'delivered' => $part($delivered, $closed), 'first' => $part($sum('first'), $sum('tried')), 'returned' => $part($sum('returned'), $closed),
            'days' => $sum('timed') === 0 ? Metric::unavailable(Unavailable::DATA_NOT_AVAILABLE) : self::days($add('days')->dividedBy($sum('timed'), 1, RoundingMode::HalfUp)), 'on_time' => $part($sum('onTime'), $sum('promised')),
            'cost' => $cost,
        ];
    }

    /** @param  array{cells: array<string, list<CarrierCell>>, names: array<string, array<string, mixed>>, unpriced: int, foreign: int}  $its */
    private static function carriers(Ask $ask, array $its, string $currency): ?Table
    {
        $rows = [];

        foreach ($its['cells'] as $key => $cells) {
            $sent = array_sum(array_column($cells, 'sent'));
            $rows[] = self::row(md5($key), ['name' => self::told((string) $its['names'][$key]['name']), 'parcels' => Metric::ok($sent), ...self::rates($cells, $currency)], null, $sent < CarrierCompare::LEAST ? Block::UNKNOWN : null);
        }

        return $rows === [] ? null : self::paged($ask, 'carriers', self::say('delivery.carriers'), self::columns(['name' => Column::WORDS.'!', 'parcels' => Column::FIGURE.'!', ...array_fill_keys(array_keys(self::BETTER), Column::FIGURE)]), $rows, self::say('delivery.carriers_how', ['n' => CarrierCompare::LEAST]));
    }

    /**
     * The two that sent most, over the parcels both of them had; and why the others cannot be laid beside the first.
     *
     * @param  array{cells: array<string, list<CarrierCell>>, names: array<string, array<string, mixed>>, unpriced: int, foreign: int}  $its
     * @return list<Beside|Sentences>
     */
    private static function beside(array $its, string $currency): array
    {
        $keys = array_keys($its['cells']);
        [$first, $not, $made] = [$keys[0] ?? null, [], null];

        foreach (array_slice($keys, 1, 6) as $key) {
            $told = CarrierCompare::of($its['cells'][$first], $its['cells'][$key]);
            $with = ['one' => (string) $its['names'][$first]['name'], 'other' => (string) $its['names'][$key]['name'], 'n' => $told['of'][1], 'least' => CarrierCompare::LEAST];

            if ($told['why'] !== null) {
                $not[] = self::sentence(self::say('delivery.why.'.$told['why'], $with), Block::UNKNOWN);

                continue;
            }

            if ($made === null) {
                $shown = static fn (string $rate, Metric $value): Metric => ! $value->isAvailable() ? $value : match ($rate) {
                    'days' => self::days(BigDecimal::of((string) $value->decimal())->toScale(1, RoundingMode::HalfUp)), 'cost' => Metric::ok(Money::of((string) $value->decimal(), $currency))->asSureAs($value), default => Unit::on(Metric::ok(BigDecimal::of((string) $value->decimal())->toScale(1, RoundingMode::HalfUp)), Unit::PERCENT)
                };
                $made = new Beside('beside', self::say('delivery.beside'), [['key' => 'one', 'title' => self::told($with['one']), 'link' => null], ['key' => 'other', 'title' => self::told($with['other']), 'link' => null]],
                    array_map(static function (string $rate, bool $isMore) use ($told, $shown): array {
                        [$one, $other] = [$told['one'][$rate], $told['other'][$rate]];
                        $by = $one->isAvailable() && $other->isAvailable() ? BigDecimal::of((string) $one->decimal())->compareTo((string) $other->decimal()) : 0;

                        return ['key' => $rate, 'title' => self::say('columns.'.$rate), 'values' => ['one' => $shown($rate, $one), 'other' => $shown($rate, $other)], 'better' => $by === 0 ? null : (($by > 0) === $isMore ? 'one' : 'other')];
                    }, array_keys(self::BETTER), self::BETTER), self::say('delivery.beside_how', ['kinds' => $told['kinds'], 'a' => $told['parcels'][0], 'b' => $told['parcels'][1]]));
            }
        }

        return array_values(array_filter([$made, self::sentences('not_beside', self::say('delivery.not_beside'), $not)]));
    }

    /** @param  array{cells: array<string, list<CarrierCell>>, names: array<string, array<string, mixed>>, unpriced: int, foreign: int}  $its */
    private static function kinds(Ask $ask, array $its, string $currency): ?Table
    {
        $rows = [];

        foreach ($its['cells'] as $key => $cells) {
            foreach ($cells as $at => $cell) {
                $rows[] = [$cell->sent, self::row(md5($key).'-'.$at, [
                    'name' => self::told((string) $its['names'][$key]['name']), 'service' => self::say('delivery.service.'.($cell->service ?? 'none')), 'country' => self::told($cell->country ?? '-'), 'weight' => self::say('delivery.weight.'.($cell->weight ?? 'none')),
                    'paid' => self::say($cell->isPaidAtTheDoor ? 'delivery.at_the_door' : 'delivery.before'), 'parcels' => Metric::ok($cell->sent), ...self::rates([$cell], $currency),
                ])];
            }
        }

        usort($rows, static fn (array $one, array $other): int => $other[0] <=> $one[0]);

        return $rows === [] ? null : self::paged($ask, 'kinds', self::say('delivery.kinds'), self::columns(['name' => Column::WORDS.'!', 'service' => Column::WORDS.'!', 'country' => Column::WORDS, 'weight' => Column::WORDS, 'paid' => Column::WORDS, 'parcels' => Column::FIGURE.'!', ...array_fill_keys(array_keys(self::BETTER), Column::FIGURE)]),
            array_column($rows, 1), self::say('delivery.kinds_how'));
    }

    /** @param  array{cells: array<string, list<CarrierCell>>, names: array<string, array<string, mixed>>, unpriced: int, foreign: int}  $its */
    private static function door(array $its, string $currency): ?Table
    {
        $all = array_merge(...array_values($its['cells']));
        $rows = [];

        foreach (['at_the_door' => true, 'before' => false] as $key => $cash) {
            $some = array_values(array_filter($all, static fn (CarrierCell $one): bool => $one->isPaidAtTheDoor === $cash));
            $rows[] = $some === [] ? null : self::row($key, ['paid' => self::say('delivery.'.$key), 'parcels' => Metric::ok(array_sum(array_column($some, 'sent'))), ...self::rates($some, $currency)]);
        }

        $rows = array_values(array_filter($rows));

        return count($rows) < 2 ? null : new Table('door', self::say('delivery.door'), self::columns(['paid' => Column::WORDS.'!', 'parcels' => Column::FIGURE, ...array_fill_keys(array_keys(self::BETTER), Column::FIGURE)]), $rows, 1, 1, 2, says: self::say('delivery.door_how'));
    }

    private function zones(Ask $ask): ?Table
    {
        $part = static fn (int $some, int $of): Metric => $of === 0 ? Metric::unavailable(Unavailable::DATA_NOT_AVAILABLE) : Unit::on(Metric::ok(BigDecimal::of($some * 100)->dividedBy($of, 1, RoundingMode::HalfUp)), Unit::PERCENT);
        $rows = array_map(static fn (array $one, int $at): array => self::row('zone-'.$at, [
            'zone' => self::told($one['zone']), 'name' => self::told($one['carrier']), 'parcels' => Metric::ok($one['sent']), 'delivered' => $part($one['delivered'], $one['closed']), 'returned' => $part($one['returned'], $one['closed']),
        ]), $zones = $this->deliveries->zones($ask->companies, $ask->days), array_keys($zones));

        return $rows === [] ? null : self::paged($ask, 'zones', self::say('delivery.zones'), self::columns(['name' => Column::WORDS.'!', 'zone' => Column::WORDS.'!', 'parcels' => Column::FIGURE.'!', 'delivered' => Column::FIGURE, 'returned' => Column::FIGURE]), $rows, self::say('delivery.zones_how'));
    }

    private function failures(Ask $ask): ?Bars
    {
        $these = $this->deliveries->failures($ask->companies, $ask->days);

        return $these === [] ? null : new Bars('failures', self::say('delivery.failures'), self::say('columns.parcels'), array_map(static fn (string|int $why, int $n): array => ['key' => md5((string) $why), 'title' => self::told($why), 'value' => Metric::ok($n), 'beside' => null, 'link' => null], array_keys($these), $these), says: self::say('delivery.failures_how'));
    }

    private function packing(Ask $ask): ?Table
    {
        $these = $this->deliveries->packing($ask->companies, $ask->days);
        $hours = static fn (?string $some): ?Metric => $some === null ? null : Unit::on(Metric::ok(BigDecimal::of($some)), Unit::HOURS);
        $rows = array_map(static fn (array $one): array => self::row('week-'.$one['day'], ['week' => $one['day'], 'parcels' => Metric::ok($one['orders']), 'most_a_day' => Metric::ok($one['most_a_day']), 'packed' => $hours($one['packed']), 'handed' => $hours($one['handed']), 'handed_most' => $hours($one['most'])]), $these);

        return array_all($these, static fn (array $one): bool => $one['packed'] === null && $one['handed'] === null) ? null
            : self::paged($ask, 'packing', self::say('delivery.packing'), self::columns(['week' => Column::DAY.'!', 'parcels' => Column::FIGURE, 'most_a_day' => Column::FIGURE, 'packed' => Column::FIGURE.'!', 'handed' => Column::FIGURE.'!', 'handed_most' => Column::FIGURE]), $rows, self::say('delivery.packing_how'));
    }

    private function charged(Ask $ask): ?Table
    {
        $these = $this->deliveries->chargedFor($ask->companies, $ask->days);

        return $these === [] ? null : self::paged($ask, 'charged', self::say('delivery.charged'), self::columns(['name' => Column::WORDS.'!', 'amount' => Column::FIGURE.'!', 'parcels' => Column::FIGURE, 'one_parcel' => Column::FIGURE]), array_map(static function (array $one): array {
            $all = Money::of($one['amount'], $one['currency']);

            return self::row('part-'.md5($one['part'].$one['currency']), ['name' => self::told($one['part']), 'amount' => Metric::ok($all), 'parcels' => Metric::ok($one['parcels']), 'one_parcel' => Metric::ok($all->dividedBy($one['parcels']))]);
        }, $these), self::say('delivery.charged_how'));
    }
}
