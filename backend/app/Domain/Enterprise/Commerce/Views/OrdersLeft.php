<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Commerce\Views;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\Permissions as P;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Enterprise\Commerce\Countries;
use App\Domain\Enterprise\Things\Views\Order360;
use App\Domain\Enterprise\Things\WordOf;
use App\Domain\Enterprise\Views\Answer;
use App\Domain\Enterprise\Views\Ask;
use App\Domain\Enterprise\Views\Asked\OffersItsOwn;
use App\Domain\Enterprise\Views\Blocks\Column;
use App\Domain\Enterprise\Views\Blocks\Figures;
use App\Domain\Enterprise\Views\Blocks\Steps;
use App\Domain\Enterprise\Views\Blocks\Table;
use App\Domain\Enterprise\Views\Blocks\Tile;
use App\Domain\Enterprise\Views\Building;
use App\Domain\Enterprise\Views\Filter;
use App\Domain\Enterprise\Views\View;
use App\Domain\Enterprise\Views\ViewDefinition;
use App\Domain\Intelligence\Commerce\CostsOfASale;
use App\Domain\Intelligence\Commerce\LeftOfOrders;
use App\Domain\Intelligence\Commerce\OrderLeft;
use App\Domain\Intelligence\Economics\Left;
use App\Domain\Intelligence\Economics\Part;
use App\Domain\Intelligence\Told\WhatAnOrderLeaves;
use App\Domain\Support\ReadOnce;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** Every order with what it left, and what each cost of it rests on. */
final readonly class OrdersLeft implements OffersItsOwn, View
{
    use OfCommerce;

    public const string KEY = 'commerce.orders';

    /** States an order that was sold can be in. */
    private const array STATES = ['placed', 'confirmed', 'processing', 'shipped', 'delivered', 'completed', 'returned'];

    public function __construct(private LeftOfOrders $orders) {}

    public function definition(): ViewDefinition
    {
        return new ViewDefinition(
            self::KEY, 'commerce', self::say('orders.title'), self::say('orders.about'), [P::ENTERPRISE_VIEW_COMMERCE], ['D04.05', 'S7.1.3', 'X7.1', 'T09'], ['orders', 'returns', 'charges', 'payouts', 'parcels', 'ad_days'],
            [Filter::CHANNEL, Filter::COUNTRY, Filter::STATE, Filter::SEARCH],
            sorts: [['key' => 'day', 'title' => self::say('orders.newest')], ['key' => 'left', 'title' => self::say('orders.least_left')]],
        );
    }

    public function choices(User $reader, array $companies): array
    {
        return [
            Filter::STATE => array_map(static fn (string $one): array => ['value' => $one, 'title' => WordOf::of('orders', 'state', $one)], self::STATES),
            Filter::COUNTRY => Countries::choices($companies),
        ];
    }

    public function answer(Ask $ask): Answer
    {
        return ReadOnce::during(fn (): Answer => Building::for($ask)
            ->add(self::say('blocks.at_a_glance'), static fn (): Figures => self::figures($ask))
            ->add(self::say('blocks.from_sale_to_left'), static fn (): ?Steps => self::steps(self::left($ask)['']), P::FINANCE_VIEW_PROFIT)
            ->block('orders', self::say('orders.title'), fn (): Table => $this->table($ask))
            ->add(self::say('blocks.costs'), fn (): Table => $this->costs($ask), P::FINANCE_VIEW_PROFIT)
            ->answer(self::coverage($ask, ['orders']), method: self::say('orders.method')));
    }

    private static function figures(Ask $ask): Figures
    {
        [$now, $before] = [self::sold($ask), $ask->against === null ? null : self::sold($ask, $ask->against)];
        [$orders, $were] = [self::ask($ask, ['store_order_count']), $ask->against === null ? null : self::ask($ask, ['store_order_count'], days: $ask->against)];
        $tiles = [self::tile('store_sales_kept', $now, $before), self::tile('store_order_count', $orders, $were), self::tile('store_given_back_of_orders', $now, $before)];

        if (self::seesProfit($ask)) {
            $left = self::left($ask)[''];
            array_unshift($tiles, self::leftTile($left), new Tile('left_share', self::say('tiles.left_share'), self::shareOf($left), isMoreBetter: true));
            $tiles[] = new Tile('cost_known', self::say('tiles.cost_known'), self::covered($left->sale, $now->totals['store_sales_kept']), isMoreBetter: true, says: self::say('tiles.cost_known_how'));
        }

        return new Figures('at_a_glance', self::say('blocks.at_a_glance'), $tiles);
    }

    /** From what was kept of the sales down to what is left, one step for each cost. One that nobody told is named and leaves the end open. */
    public static function steps(Left $left): ?Steps
    {
        if (! $left->sale->isAvailable() || $left->sale->money()?->isZero() === true) {
            return null;
        }

        $parts = array_values(array_filter($left->parts, static fn (Part $one): bool => $one->amount?->isZero() !== true));

        return new Steps('from_sale_to_left', self::say('blocks.from_sale_to_left'), self::say('sale'), $left->sale, array_map(static fn (Part $one): array => [
            'key' => $one->key, 'title' => self::say('as_told', ['words' => ['en' => $one->en, 'ar' => $one->ar]]), 'share' => null, 'link' => null,
            'value' => $one->amount === null ? ($one->why ?? self::money(null, null)) : self::negative($one),
        ], $parts), self::say('left_of_it'), self::amountOf($left), self::say($left->isWhole() ? 'blocks.steps_how' : 'blocks.steps_before'));
    }

    /** @param  list<object>  $orders  rows of `fabric_orders`: the same order as its sources tell it */
    public static function ofOne(Ask $ask, array $orders): ?Steps
    {
        if ($orders === []) {
            return null;
        }

        $days = array_column($orders, 'on_day');
        $context = MetricContext::from(app(CompanyContext::class), DateRange::of(min($days), max($days), 'custom'), $orders[0]->currency);
        $told = app(LeftOfOrders::class)->page($context, ['orders' => array_map(intval(...), array_column($orders, 'id'))])['orders'];

        return $told === [] ? null : self::steps($told[0]->left);
    }

    private static function negative(Part $one): Metric
    {
        $taken = Metric::ok($one->amount->negated());

        return $one->basis === null ? $taken : $taken->doubted($one->basis, self::basisInArabic($one));
    }

    private static function basisInArabic(Part $one): string
    {
        return (string) __('enterprise_commerce.basis.'.($one->standing === Part::ALLOCATED ? 'allocated' : 'assumed'), [], 'ar');
    }

    private function table(Ask $ask): Table
    {
        $told = $this->orders->page(self::context($ask), array_filter([
            'source' => self::stores($ask), 'country' => $ask->only(Filter::COUNTRY), 'state' => $ask->only(Filter::STATE), 'search' => $ask->only(Filter::SEARCH),
        ]), self::seesProfit($ask) ? match ($ask->sort) {
            'left' => LeftOfOrders::LEAST_LEFT, '-left' => LeftOfOrders::MOST_LEFT, default => LeftOfOrders::NEWEST,
        } : LeftOfOrders::NEWEST, $ask->page, $ask->size);
        $things = self::things($ask, $told['orders']);
        $sees = self::seesProfit($ask);

        return new Table('orders', self::say('orders.title'), array_values(array_filter([
            new Column('order', self::say('columns.order'), Column::WORDS, true), new Column('store', self::say('columns.store')), new Column('day', self::say('columns.day'), Column::DAY, sort: 'day'), new Column('state', self::say('columns.state')),
            new Column('ordered', self::say('columns.ordered_with_tax'), Column::FIGURE), new Column('kept', self::say('columns.kept'), Column::FIGURE, ! $sees),
            ...$sees ? [new Column('left', self::say('columns.left'), Column::FIGURE, true, 'left'), new Column('share', self::say('columns.left_share'), Column::FIGURE), new Column('unknown', self::say('columns.unknown'))] : [],
        ])), array_map(static fn (OrderLeft $one): array => [
            'key' => 'order-'.$one->id, 'link' => isset($things[$one->id]) ? self::to(Order360::KEY, $one->company, ['order' => $things[$one->id]]) : null, 'tone' => $sees && self::isLoss($one) ? 'act' : null,
            'cells' => [
                'order' => $one->number ?? $one->key, 'store' => $one->sourceName, 'day' => $one->day, 'state' => WordOf::of('orders', 'state', $one->state), 'ordered' => $one->ordered, 'kept' => $one->left->sale,
                ...$sees ? ['left' => self::amountOf($one->left), 'share' => self::shareOf($one->left), 'unknown' => self::unknown($one->left)] : [],
            ],
        ], $told['orders']), $ask->page, max(1, (int) ceil($told['all'] / $ask->size)), $told['all'], says: self::say($sees ? 'orders.how' : 'orders.how_without_costs'));
    }

    /** Lost money for sure: every cost that goes off can only make it worse, so a missing one takes nothing from that. */
    private static function isLoss(OrderLeft $one): bool
    {
        return $one->left->amount->money()?->isNegative() === true;
    }

    /** What the costs rest on: how they are read, for how many orders they are known, and the rule where one is shared out. */
    private function costs(Ask $ask): Table
    {
        $known = $this->orders->known(self::context($ask), array_filter(['source' => self::stores($ask), 'country' => $ask->only(Filter::COUNTRY)]));
        $told = self::sold($ask);
        $rows = [];

        foreach ([...array_keys(CostsOfASale::FIGURES), CostsOfASale::ADVERTISING] as $cost) {
            $of = $known[$cost] ?? null;

            if ($of === null && $cost !== CostsOfASale::ADVERTISING && $cost !== WhatAnOrderLeaves::GOODS) {
                continue;
            }

            $rows[] = ['key' => $cost, 'link' => null, 'tone' => $of !== null && $of['known'] < $of['of'] ? 'watch' : null, 'cells' => array_filter([
                'cost' => self::say('as_told', ['words' => CostsOfASale::called($cost)]), 'amount' => $cost === CostsOfASale::ADVERTISING ? null : $told->totals[CostsOfASale::FIGURES[$cost]],
                'known' => $of === null ? self::say('costs.by_campaign') : self::say('costs.of', ['n' => $of['known'], 'of' => $of['of']]), 'how' => self::say('costs.'.$cost),
            ], static fn (mixed $cell): bool => $cell !== null)];
        }

        return new Table('costs', self::say('blocks.costs'), [
            new Column('cost', self::say('columns.cost'), Column::WORDS, true), new Column('amount', self::say('columns.amount'), Column::FIGURE, true), new Column('known', self::say('columns.known_for')), new Column('how', self::say('columns.basis')),
        ], $rows, all: count($rows), says: self::say('costs.how'));
    }

    /**
     * The thing each order is, to lead to its own page.
     *
     * @param  list<OrderLeft>  $orders
     * @return array<int, int> by the number of the order
     */
    private static function things(Ask $ask, array $orders): array
    {
        return $orders === [] ? [] : DB::table('fabric_orders as o')->join('fabric_entity_links as l', static fn ($on) => $on->on('l.legal_entity_id', '=', 'o.legal_entity_id')->on('l.key', '=', 'o.key')->whereRaw("l.origin = 'source:' || o.connect_source_id"))
            ->whereIn('o.legal_entity_id', $ask->companies)->whereIn('o.id', array_map(static fn (OrderLeft $one): int => $one->id, $orders))->where('l.kind', 'order')->where('l.state', 'linked')->whereNull('l.valid_to')->pluck('l.fabric_entity_id', 'o.id')->map(intval(...))->all();
    }
}
