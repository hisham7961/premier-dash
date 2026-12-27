<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Supply\Views;

use App\Domain\Access\Permissions as P;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Enterprise\Supply\Lying;
use App\Domain\Enterprise\Supply\Pace;
use App\Domain\Enterprise\Supply\Rates;
use App\Domain\Enterprise\Supply\Stock;
use App\Domain\Enterprise\Supply\StockDifferences;
use App\Domain\Enterprise\Supply\SupplyCoverage;
use App\Domain\Enterprise\Supply\SupplyRules;
use App\Domain\Enterprise\Views\Answer;
use App\Domain\Enterprise\Views\Ask;
use App\Domain\Enterprise\Views\Asked\OffersItsOwn;
use App\Domain\Enterprise\Views\Blocks\Block;
use App\Domain\Enterprise\Views\Blocks\Column;
use App\Domain\Enterprise\Views\Blocks\Figures;
use App\Domain\Enterprise\Views\Blocks\Leads;
use App\Domain\Enterprise\Views\Blocks\Sentences;
use App\Domain\Enterprise\Views\Blocks\Table;
use App\Domain\Enterprise\Views\Blocks\Tile;
use App\Domain\Enterprise\Views\Building;
use App\Domain\Enterprise\Views\Filter;
use App\Domain\Enterprise\Views\Unit;
use App\Domain\Enterprise\Views\View;
use App\Domain\Enterprise\Views\ViewDefinition;
use App\Domain\Intelligence\Supply\StoreHolds;
use App\Domain\Intelligence\Supply\WhereToKeep;
use App\Domain\Money\Money;
use App\Models\User;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Closure;

/** What lies in which store, how much room is left there, what storing costs, where goods would lie better, and where a count and the books differ. */
final readonly class StoresView implements OffersItsOwn, View
{
    use OfSupply;

    public const KEY = 'supply.stores';

    public function __construct(private Stock $stock, private SupplyRules $rules, private StockDifferences $differences, private SupplyCoverage $coverage, private Rates $rates) {}

    public function definition(): ViewDefinition
    {
        return new ViewDefinition(self::KEY, 'supply', self::say('stores.title'), self::say('stores.about'), [P::ENTERPRISE_VIEW_SUPPLY], ['D06.06', 'D06.07'], ['stock', 'orders', 'odoo:stock'], [Filter::PLACE, Filter::SEARCH], isOfDays: false);
    }

    public function choices(User $reader, array $companies): array
    {
        $places = [];

        foreach ($this->stock->of($companies, $reader->hasPermission(P::INVENTORY_VIEW)) as $one) {
            $places[$one->store] = ['value' => $one->store, 'title' => $one->storeName];
        }

        return [Filter::PLACE => array_values($places)];
    }

    public function answer(Ask $ask): Answer
    {
        $withBooks = $ask->has(P::INVENTORY_VIEW);
        $coverage = $this->coverage->of($ask->companies, ['stock'], $withBooks);
        [$place, $search] = [$ask->only(Filter::PLACE), mb_strtolower((string) $ask->only(Filter::SEARCH))];
        $all = $this->stock->of($ask->companies, $withBooks);

        if ($all === []) {
            return self::nothingYet($ask, 'stores', $coverage);
        }

        $every = $all;
        $all = array_values(array_filter($all, static fn (Lying $one): bool => $search === '' || str_contains(mb_strtolower($one->name.' '.$one->sku), $search)));
        $some = array_values(array_filter($all, static fn (Lying $one): bool => $place === null || $one->store === $place));
        $pace = Pace::inStores($ask->companies, $withBooks);
        $rules = [];

        foreach ($ask->companies as $company) {
            $rules += $this->rules->stores($company);
        }

        $currency = $ask->currency ?? $this->rates->ownOf($ask->companies[0]);
        $moves = $this->moves($all, $every, $pace, $rules, $place);

        return Building::for($ask)
            ->block('glance', self::say('stores.glance'), fn (): Figures => $this->glance($ask, $some, $moves['moves'], $currency))
            ->block('stores', self::say('stores.stores'), fn (): Table => $this->stores($ask, $some, $rules, $currency))
            ->block('moves', self::say('stores.moves'), static fn (): ?Sentences => self::better($moves))
            ->block('articles', self::say('stores.articles'), static fn (): ?Table => self::articles($ask, $some, $pace))
            ->block('differences', self::say('stores.differences'), fn (): Table|Sentences => $this->differ($ask, $search), P::INVENTORY_VIEW)
            ->block('rules', self::say('stores.rules'), static fn (): Leads => new Leads('rules', self::say('stores.rules'), [['key' => 'rules', 'title' => self::say('stores.rules_open'), 'says' => self::say('stores.rules_how'), 'link' => '/enterprise/supply/rules']]))
            ->answer(SupplyCoverage::withCounts($coverage, $every), [...self::ofTheCounts($some, $every), ...($withBooks ? [] : [self::say('without_books')])], self::say('stores.method', ['weeks' => intdiv(Pace::DAYS, 7)]));
    }

    /**
     * @param  list<Lying>  $some
     * @param  list<array<string, mixed>>  $moves
     */
    private function glance(Ask $ask, array $some, array $moves, string $currency): Figures
    {
        $counted = array_values(array_filter($some, static fn (Lying $one): bool => ! $one->isSecond));
        $sum = static fn (Closure $what): Metric => self::together(self::ofOneUnit($counted), $what);
        $tiles = [
            new Tile('stores', self::say('stores.stores'), Metric::ok(count(array_unique(array_map(static fn (Lying $one): string => $one->store, $some))))), new Tile('on_hand', self::say('stores.on_hand'), $sum(self::onHand(...)), says: self::say('stores.on_hand_how')),
            new Tile('free', self::say('stores.free'), $sum(self::free(...)), says: self::say('stores.free_how')), new Tile('damaged', self::say('stores.damaged'), $sum(static fn (Lying $one): ?string => $one->damaged), isMoreBetter: false, says: self::say('stores.damaged_how')),
            new Tile('to_move', self::say('stores.to_move'), Metric::ok(count($moves)), says: self::say('stores.to_move_how')),
        ];

        if ($ask->has(P::INVENTORY_VIEW_VALUATION)) {
            $tiles[] = new Tile('value', self::say('stores.value'), $this->worth($counted, $currency), says: self::say('stores.value_how'));
        }

        return new Figures('glance', self::say('stores.glance'), $tiles);
    }

    /**
     * What can be added at all: goods in a unit nobody knows the size of are in no number of pieces.
     *
     * @param  list<Lying>  $these
     * @return list<Lying>
     */
    private static function ofOneUnit(array $these): array
    {
        return array_values(array_filter($these, static fn (Lying $one): bool => ! $one->isApart()));
    }

    private static function onHand(Lying $one): string
    {
        return $one->onHand;
    }

    private static function free(Lying $one): ?string
    {
        return $one->sellable();
    }

    /** @param  list<Lying>  $these */
    private static function allOf(array $these): BigDecimal
    {
        return array_reduce($these, static fn (BigDecimal $all, Lying $one): BigDecimal => $all->plus($one->onHand), BigDecimal::zero());
    }

    /** @param  list<Lying>  $these */
    private function worth(array $these, string $currency): Metric
    {
        $parts = [];

        foreach ($these as $one) {
            if (! BigDecimal::of($one->onHand)->isZero()) {
                $money = $this->rates->turned($one->company, $one->value, $one->currency, $currency, $one->on);
                $parts[] = $money === null ? Metric::unavailable(Unavailable::VALUATION_NOT_AVAILABLE) : Metric::ok($money->multipliedBy($one->onHand));
            }
        }

        return $parts === [] ? Metric::ok(Money::zero($currency)) : self::sum($parts, $currency);
    }

    /**
     * @param  list<Lying>  $some
     * @param  array<string, array{says: array<string, mixed>, version: int}>  $rules
     */
    private function stores(Ask $ask, array $some, array $rules, string $currency): Table
    {
        $by = [];

        foreach ($some as $one) {
            $by[$one->store][] = $one;
        }

        $seesWorth = $ask->has(P::INVENTORY_VIEW_VALUATION);
        $rows = [];

        foreach ($by as $store => $its) {
            $says = $rules[$store]['says'] ?? [];
            $pieces = self::ofOneUnit($its);
            $sum = static fn (Closure $what): Metric => self::together($pieces, $what);
            $on = self::allOf($pieces);
            $cost = isset($says['cost_a_month']) ? $this->rates->turned($its[0]->company, (string) $says['cost_a_month'], $this->rates->ownOf($its[0]->company), $currency, max(array_map(static fn (Lying $one): string => $one->on, $its))) : null;
            $full = isset($says['pieces']) ? $on->multipliedBy(100)->dividedBy((string) $says['pieces'], 1, RoundingMode::HalfUp) : null;
            $rows[] = self::row('store-'.md5((string) $store), [
                'name' => self::told($its[0]->storeName), 'kind' => self::say('stores.kinds.'.$its[0]->storeKind), 'articles' => Metric::ok(count(array_unique(array_map(static fn (Lying $one): string => $one->article, $its)))), 'on_hand' => self::pieces($on), 'free' => $sum(self::free(...)),
                'reserved' => $sum(static fn (Lying $one): ?string => $one->reserved), 'damaged' => $sum(static fn (Lying $one): ?string => $one->damaged), 'full' => $full === null ? null : Unit::on(Metric::ok($full), Unit::PERCENT), 'a_month' => $cost === null ? null : Metric::ok($cost),
                'a_piece' => $cost === null || ! $on->isPositive() ? null : Metric::ok($cost->dividedBy($on)), ...($seesWorth ? ['value' => $this->worth($its, $currency)] : []), 'counted_on' => max(array_map(static fn (Lying $one): string => $one->on, $its)),
                'counts' => array_all($its, static fn (Lying $one): bool => $one->isSecond) ? self::say('stores.second') : null,
            ], self::way('stores', ['place' => (string) $store]), match (true) {
                $full !== null && $full->isGreaterThan(100) => Block::ACT, $full !== null && $full->isGreaterThanOrEqualTo(90) => Block::WATCH, default => null
            });
        }

        return self::paged($ask, 'stores', self::say('stores.stores'), self::columns(['name' => Column::WORDS.'!', 'kind' => Column::WORDS, 'articles' => Column::FIGURE, 'on_hand' => Column::FIGURE.'!', 'free' => Column::FIGURE.'!', 'reserved' => Column::FIGURE, 'damaged' => Column::FIGURE, 'full' => Column::FIGURE, 'a_month' => Column::FIGURE,
            'a_piece' => Column::FIGURE, ...($seesWorth ? ['value' => Column::FIGURE] : []), 'counted_on' => Column::DAY, 'counts' => Column::WORDS]), $rows, self::say('stores.stores_how'));
    }

    /**
     * @param  list<Lying>  $all  what was searched for
     * @param  list<Lying>  $every  all that lies anywhere
     * @param  array<string, string>  $pace
     * @param  array<string, array{says: array<string, mixed>, version: int}>  $rules
     * @return array{moves: list<array{name: string, from: string, to: string, pieces: string, lasts: int}>, silent: int}
     */
    private function moves(array $all, array $every, array $pace, array $rules, mixed $place): array
    {
        [$by, $names, $held, $isFull] = [[], [], [], []];

        // Whatever lies in a store takes its room, also what is not sold and what was not searched for.
        foreach ($every as $one) {
            $held[$one->store] = ($held[$one->store] ?? BigDecimal::zero())->plus($one->isApart() ? '0' : $one->onHand);
            // Nobody knows how much room is taken by goods in a unit without a size, so none is promised.
            $isFull[$one->store] = ($isFull[$one->store] ?? false) || $one->isApart();
        }

        foreach ($all as $one) {
            // What an old count says is there may be gone, and nothing is moved because of it.
            if ($one->isSold() && $one->sellable() !== null && ! $one->isOld() && ! $one->isApart()) {
                $by[$one->company.'|'.$one->article][$one->store][] = $one;
                $names[$one->store] = $one->storeName;
            }
        }

        $room = [];

        foreach (array_keys($names) as $store) {
            $says = $rules[$store]['says'] ?? [];
            $room[$store] = isset($says['pieces']) ? ($isFull[$store] ? BigDecimal::zero() : BigDecimal::max('0', BigDecimal::of((string) $says['pieces'])->minus($held[$store]))) : null;
        }

        $better = static function (array $stores) use ($pace, $rules, &$room): array {
            return WhereToKeep::of(array_map(static function (string $store, array $its) use ($pace, $rules, &$room): StoreHolds {
                $says = $rules[$store]['says'] ?? [];
                $free = array_reduce($its, static fn (BigDecimal $sum, Lying $one): BigDecimal => $sum->plus((string) $one->sellable()), BigDecimal::zero());
                $number = static fn (string $key): ?int => isset($says[$key]) ? (int) $says[$key] : null;

                return new StoreHolds($store, (string) $free, $pace[$store.'|'.$its[0]->article] ?? null, $number('least_days'), $number('most_days'), $number('days_to_reach') ?? 0, $room[$store] === null ? null : (string) $room[$store]);
            }, array_keys($stores), $stores));
        };
        $by = array_filter($by, static fn (array $stores): bool => count($stores) > 1);
        // The room of a store is given once: to the article that is gone there first.
        $lasts = array_map(static fn (array $stores): int => min([PHP_INT_MAX, ...array_column($better($stores)['moves'], 'lasts')]), $by);
        uksort($by, static fn (string $one, string $other): int => [$lasts[$one], $one] <=> [$lasts[$other], $other]);
        [$found, $silent] = [[], 0];

        foreach ($by as $stores) {
            $told = $better($stores);
            $silent += $told['silent'] === [] ? 0 : 1;
            $name = array_values($stores)[0][0]->name;

            foreach ($told['moves'] as $move) {
                $room[$move['to']] = $room[$move['to']]?->minus($move['pieces']);

                if ($place === null || $move['from'] === $place || $move['to'] === $place) {
                    $found[] = ['name' => $name, 'from' => $names[$move['from']], 'to' => $names[$move['to']], 'pieces' => $move['pieces'], 'lasts' => $move['lasts']];
                }
            }
        }

        usort($found, static fn (array $one, array $other): int => $one['lasts'] <=> $other['lasts']);

        return ['moves' => $found, 'silent' => $silent];
    }

    /** @param  array{moves: list<array{name: string, from: string, to: string, pieces: string, lasts: int}>, silent: int}  $moves */
    private static function better(array $moves): ?Sentences
    {
        $these = array_map(static fn (array $one): array => self::sentence(self::say('stores.move', ['name' => $one['name'], 'from' => $one['from'], 'to' => $one['to'], 'n' => self::plain($one['pieces']), 'days' => $one['lasts']]), Block::WATCH), array_slice($moves['moves'], 0, 12));

        if ($moves['silent'] > 0) {
            $these[] = self::sentence(self::say('stores.silent', ['n' => $moves['silent']]), Block::UNKNOWN);
        }

        return self::sentences('moves', self::say('stores.moves'), $these, self::say('stores.moves_how'));
    }

    /**
     * @param  list<Lying>  $some
     * @param  array<string, string>  $pace
     */
    private static function articles(Ask $ask, array $some, array $pace): ?Table
    {
        $by = [];

        foreach ($some as $one) {
            $by[$one->store.'|'.$one->article][] = $one;
        }

        $rows = [];

        foreach ($by as $key => $its) {
            [$on, $free] = [self::allOf($its), self::together($its, self::free(...))];
            $aDay = isset($pace[$key]) ? BigDecimal::of($pace[$key]) : null;
            $rows[] = [$on, self::row('article-'.md5((string) $key), [
                'name' => self::told($its[0]->name), 'store' => self::told($its[0]->storeName), 'on_hand' => self::pieces($on), 'free' => $free, 'coming' => self::together($its, static fn (Lying $one): ?string => $one->coming),
                'a_day' => $aDay === null ? null : self::pieces($aDay->toScale(2, RoundingMode::HalfUp)), 'lasts' => $aDay === null || ! $aDay->isPositive() ? null : self::lasts($its, $free, $aDay),
            ])];
        }

        usort($rows, static fn (array $one, array $other): int => $other[0]->compareTo($one[0]));

        return $rows === [] ? null : self::paged($ask, 'articles', self::say('stores.articles'), self::columns(['name' => Column::WORDS.'!', 'store' => Column::WORDS.'!', 'on_hand' => Column::FIGURE.'!', 'free' => Column::FIGURE, 'coming' => Column::FIGURE, 'a_day' => Column::FIGURE, 'lasts' => Column::FIGURE]), array_column($rows, 1), self::say('stores.articles_how'));
    }

    /** @param  list<Lying>  $its */
    private static function lasts(array $its, Metric $free, BigDecimal $aDay): ?Metric
    {
        // How long an old count would have lasted says nothing of today.
        if (array_any($its, static fn (Lying $one): bool => $one->isOld())) {
            return null;
        }

        $days = $free->decimal() === null ? null : BigDecimal::max('0', $free->decimal())->dividedBy($aDay, 0, RoundingMode::Down);

        return self::days($days)->asSureAs($free);
    }

    private function differ(Ask $ask, string $search): Table|Sentences
    {
        $these = array_values(array_filter($this->differences->of($ask->companies), static fn (array $one): bool => $search === '' || str_contains(mb_strtolower($one['name']), $search)));

        if ($these === []) {
            $n = $this->differences->compared($ask->companies);

            return new Sentences('differences', self::say('stores.differences'), [$n === 0 ? self::sentence(self::say('stores.none_compared'), Block::UNKNOWN, '/enterprise/matches?kind=product') : self::sentence(self::say('stores.agree', ['n' => $n]))], self::say('stores.differences_how'));
        }

        return self::paged($ask, 'differences', self::say('stores.differences'), self::columns(['name' => Column::WORDS.'!', 'counted' => Column::FIGURE.'!', 'in_stock_books' => Column::FIGURE.'!', 'more' => Column::FIGURE, 'counted_on' => Column::DAY, 'looked' => Column::STATE]),
            array_map(static fn (array $one): array => self::row('difference-'.$one['company'].'-'.$one['thing'], [
                'name' => self::told($one['name']), 'counted' => self::pieces($one['counted']), 'in_stock_books' => self::pieces($one['in_books']), 'more' => self::pieces($one['more']), 'counted_on' => $one['counted_on'],
                'looked' => $one['look'] === null ? Column::state(self::say('stores.nobody_looked'), Block::WATCH) : Column::state(self::say('rules.found.'.$one['look']->found), Block::GOOD),
            ], '/enterprise/supply/rules'), $these), self::say('stores.differences_how'));
    }
}
