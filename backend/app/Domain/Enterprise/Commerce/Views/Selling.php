<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Commerce\Views;

use App\Domain\Access\Permissions as P;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Enterprise\Commerce\Countries;
use App\Domain\Enterprise\Things\WordOf;
use App\Domain\Enterprise\Views\Answer;
use App\Domain\Enterprise\Views\Ask;
use App\Domain\Enterprise\Views\Blocks\Bars;
use App\Domain\Enterprise\Views\Blocks\Column;
use App\Domain\Enterprise\Views\Blocks\Course;
use App\Domain\Enterprise\Views\Blocks\Figures;
use App\Domain\Enterprise\Views\Blocks\Leads;
use App\Domain\Enterprise\Views\Blocks\Shares;
use App\Domain\Enterprise\Views\Blocks\Table;
use App\Domain\Enterprise\Views\Blocks\Tile;
use App\Domain\Enterprise\Views\Building;
use App\Domain\Enterprise\Views\Filter;
use App\Domain\Enterprise\Views\View;
use App\Domain\Enterprise\Views\ViewDefinition;
use App\Domain\Enterprise\WhatIf\ToAQuestion;
use App\Domain\Intelligence\ResultRow;
use App\Domain\Support\ReadOnce;

/** How the stores and marketplaces do: the first page of commerce. */
final readonly class Selling implements View
{
    use OfCommerce;

    public const string KEY = 'commerce.selling';

    private const array SHOWN = ['store_sales', 'store_order_count', 'average_store_order', 'store_new_customers', 'store_cancel_rate', 'store_return_rate'];

    public function definition(): ViewDefinition
    {
        return new ViewDefinition(
            self::KEY, 'commerce', self::say('selling.title'), self::say('selling.about'), [P::ENTERPRISE_VIEW_COMMERCE], ['D04.01', 'D04.02', 'S7.1.3'], ['orders', 'returns', 'charges', 'payouts', 'parcels'], [Filter::CHANNEL],
        );
    }

    public function answer(Ask $ask): Answer
    {
        return ReadOnce::during(static fn (): Answer => Building::for($ask)
            ->add(self::say('blocks.at_a_glance'), static fn (): Figures => self::figures($ask))
            ->add(self::say('blocks.over_time'), static fn (): ?Course => self::course($ask, 'over_time', ['store_sales']))
            ->add(self::say('blocks.stores'), static fn (): Table => self::table($ask))
            ->add(self::say('blocks.countries'), static fn (): ?Bars => self::countries($ask))
            ->add(self::say('blocks.states'), static fn (): ?Shares => self::states($ask))
            ->add(self::say('blocks.ways'), static fn (): Leads => self::leads(['commerce.audit', 'commerce.orders', 'commerce.channels', 'commerce.products', 'commerce.returns', 'commerce.catalogue'])->and([...ToAQuestion::of('commerce', $ask), ...ToAQuestion::ahead('commerce', $ask)]))
            ->answer(self::coverage($ask), method: self::say('selling.method')));
    }

    private static function figures(Ask $ask): Figures
    {
        // Asked by store, as the table below asks it: one question answers both.
        [$now, $before] = [self::ask($ask, self::SHOWN, ['dimensions' => ['source'], 'totals' => true]), $ask->against === null ? null : self::ask($ask, self::SHOWN, ['dimensions' => ['source'], 'totals' => true], $ask->against)];
        $tiles = array_map(static fn (string $one): Tile => self::tile($one, $now, $before), self::SHOWN);
        array_splice($tiles, 1, 0, [self::tile('store_sales_kept', self::sold($ask)), ...self::seesProfit($ask) ? [self::leftTile(self::left($ask)[''])] : []]);

        return new Figures('at_a_glance', self::say('blocks.at_a_glance'), $tiles);
    }

    private static function table(Ask $ask): Table
    {
        [$now, $before] = [self::by($ask, 'source', self::SHOWN, ['totals' => true]), $ask->against === null ? [] : self::by($ask, 'source', self::SHOWN, ['totals' => true], $ask->against)];
        $sees = self::seesProfit($ask);
        $left = $sees ? self::left($ask, 'source') : [];

        return new Table('stores', self::say('blocks.stores'), [
            new Column('store', self::say('columns.store'), Column::WORDS, true), new Column('sales', self::say('tiles.store_sales'), Column::FIGURE, true), new Column('moved', self::say('columns.moved'), Column::FIGURE), new Column('orders', self::say('tiles.store_order_count'), Column::FIGURE),
            new Column('cancelled', self::say('tiles.store_cancel_rate'), Column::FIGURE), new Column('returned', self::say('tiles.store_return_rate'), Column::FIGURE),
            ...$sees ? [new Column('left', self::say('columns.left'), Column::FIGURE, true), new Column('share', self::say('columns.left_share'), Column::FIGURE), new Column('unknown', self::say('columns.unknown'))] : [],
        ], array_map(static fn (ResultRow $one): array => [
            'key' => 'store-'.$one->keys['source'], 'link' => self::to(OrdersLeft::KEY, $ask->isAboutOne() ? $ask->companies[0] : null, ['channel' => (string) $one->keys['source']]), 'tone' => null,
            'cells' => array_filter([
                'store' => (string) $one->labels['source'], 'sales' => $one->metrics['store_sales'], 'moved' => isset($before[$one->keys['source']]) ? self::moved($one->metrics['store_sales'], $before[$one->keys['source']]->metrics['store_sales'], 'store_sales') : null,
                'orders' => $one->metrics['store_order_count'], 'cancelled' => self::percent($one->metrics['store_cancel_rate']), 'returned' => self::percent($one->metrics['store_return_rate']),
                ...$sees ? (isset($left[$one->keys['source']]) ? ['left' => self::amountOf($left[$one->keys['source']]), 'share' => self::shareOf($left[$one->keys['source']]), 'unknown' => self::unknown($left[$one->keys['source']])] : ['left' => Metric::unavailable(Unavailable::NO_COST_BASIS), 'share' => Metric::unavailable(Unavailable::NO_COST_BASIS)]) : [],
            ], static fn (mixed $cell): bool => $cell !== null),
        ], array_values($now)), all: count($now), says: self::say('selling.stores_how'));
    }

    private static function countries(Ask $ask): ?Bars
    {
        $rows = array_filter(self::by($ask, 'country', ['store_sales', 'store_order_count']), static fn (ResultRow $one): bool => $one->metrics['store_sales']->isAvailable());
        $shown = array_slice($rows, 0, 10, true);

        return $rows === [] ? null : new Bars('countries', self::say('blocks.countries'), self::say('tiles.store_sales'), array_map(static fn (int|string $code, ResultRow $one): array => [
            'key' => $code === '' ? 'untold' : (string) $code, 'title' => $code === '' ? self::say('not_told') : Countries::called((string) $code), 'value' => $one->metrics['store_sales'], 'beside' => $one->metrics['store_order_count'],
            'link' => $code === '' ? null : self::to(OrdersLeft::KEY, $ask->isAboutOne() ? $ask->companies[0] : null, ['country' => (string) $code]),
        ], array_keys($shown), $shown), self::say('tiles.store_order_count'), count($rows) > 10 ? self::say('more_of_them', ['n' => count($rows) - 10]) : null);
    }

    private static function states(Ask $ask): ?Shares
    {
        $rows = self::by($ask, 'told_state', ['store_orders_placed'], ['totals' => true]);
        $all = self::ask($ask, ['store_orders_placed'], ['dimensions' => ['told_state'], 'totals' => true])->totals['store_orders_placed'];

        return $rows === [] ? null : new Shares('states', self::say('blocks.states'), $all, array_map(static fn (int|string $state, ResultRow $one): array => [
            'key' => (string) $state ?: 'unknown', 'title' => WordOf::of('orders', 'state', (string) $state ?: 'unknown'), 'value' => $one->metrics['store_orders_placed'], 'share' => self::share($one->metrics['store_orders_placed'], $all)->decimal(), 'link' => null,
        ], array_keys($rows), $rows));
    }
}
