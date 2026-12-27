<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Commerce\Views;

use App\Domain\Access\Permissions as P;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Enterprise\Commerce\Elsewhere;
use App\Domain\Enterprise\Views\Answer;
use App\Domain\Enterprise\Views\Ask;
use App\Domain\Enterprise\Views\Blocks\Beside;
use App\Domain\Enterprise\Views\Blocks\Column;
use App\Domain\Enterprise\Views\Blocks\Leads;
use App\Domain\Enterprise\Views\Blocks\Table;
use App\Domain\Enterprise\Views\Building;
use App\Domain\Enterprise\Views\Filter;
use App\Domain\Enterprise\Views\View;
use App\Domain\Enterprise\Views\ViewDefinition;
use App\Domain\Intelligence\Commerce\CostsOfASale;
use App\Domain\Intelligence\Economics\Left;
use App\Domain\Intelligence\ResultRow;
use App\Domain\Support\ReadOnce;

/** Stores and marketplaces beside each other on one ground: orders whose goods have a known cost, one currency, without tax. */
final readonly class Channels implements View
{
    use OfCommerce;

    public const string KEY = 'commerce.channels';

    public function __construct(private Elsewhere $elsewhere) {}

    public function definition(): ViewDefinition
    {
        return new ViewDefinition(
            self::KEY, 'commerce', self::say('channels.title'), self::say('channels.about'), [P::ENTERPRISE_VIEW_COMMERCE], ['D04.02', 'D04.03', 'D04.14', 'S7.1.3'], ['orders', 'returns', 'charges', 'payouts', 'parcels', 'listings'], [Filter::CHANNEL],
        );
    }

    public function answer(Ask $ask): Answer
    {
        return ReadOnce::during(fn (): Answer => Building::for($ask)
            ->add(self::say('blocks.beside'), static fn (): ?Beside => self::beside($ask))
            ->add(self::say('blocks.taken_by_costs'), static fn (): ?Table => self::costs($ask), P::FINANCE_VIEW_PROFIT)
            ->add(self::say('blocks.elsewhere'), fn (): Table => $this->ideas($ask))
            ->add(self::say('blocks.ways'), static fn (): Leads => self::leads(['commerce.marketplaces', 'commerce.prices', 'commerce.returns']))
            ->answer(self::coverage($ask), method: self::say('channels.method')));
    }

    private static function beside(Ask $ask): ?Beside
    {
        $shown = ['store_sales', 'average_store_order', 'store_order_count', 'store_cancel_rate', 'store_return_rate'];
        $rows = array_slice(self::by($ask, 'source', $shown), 0, 6, true);

        if ($rows === []) {
            return null;
        }

        $values = static fn (string $figure): array => array_map(static fn (ResultRow $one): Metric => self::shown($figure, $one->metrics[$figure]), $rows);
        $left = self::seesProfit($ask) ? array_intersect_key(self::left($ask, 'source'), $rows) : [];
        $none = array_map(static fn (): Metric => Metric::unavailable(Unavailable::NO_COST_BASIS), $rows);
        $question = static fn (string $key, array $values, ?string $better): array => ['key' => $key, 'title' => self::say('tiles.'.$key), 'values' => $values, 'better' => $better];

        return new Beside('beside', self::say('blocks.beside'), array_map(static fn (int|string $key, ResultRow $one): array => ['key' => (string) $key, 'title' => (string) $one->labels['source'], 'link' => self::to(OrdersLeft::KEY, $ask->isAboutOne() ? $ask->companies[0] : null, ['channel' => (string) $key])], array_keys($rows), $rows), [
            $question('store_sales', $values('store_sales'), 'more'), ...self::seesProfit($ask) ? [
                $question('left', array_replace($none, array_map(self::amountOf(...), $left)), 'more'), $question('left_share', array_replace($none, array_map(self::shareOf(...), $left)), 'more'),
            ] : [],
            $question('store_order_count', $values('store_order_count'), 'more'), $question('average_store_order', $values('average_store_order'), 'more'), $question('store_cancel_rate', $values('store_cancel_rate'), 'less'), $question('store_return_rate', $values('store_return_rate'), 'less'),
        ], self::say('channels.beside_how'));
    }

    /** What each cost takes of a hundred of the sales, store by store. */
    private static function costs(Ask $ask): ?Table
    {
        $names = array_map(static fn (ResultRow $one): string => (string) $one->labels['source'], self::by($ask, 'source', ['store_sales']));
        $left = self::left($ask, 'source');

        return $left === [] ? null : new Table('taken_by_costs', self::say('blocks.taken_by_costs'), [
            new Column('store', self::say('columns.store'), Column::WORDS, true), new Column('kept', self::say('columns.kept'), Column::FIGURE, true),
            ...array_map(static fn (string $cost): Column => new Column($cost, self::say('as_told', ['words' => CostsOfASale::called($cost)]), Column::FIGURE), array_keys(CostsOfASale::FIGURES)),
            new Column('share', self::say('columns.left_share'), Column::FIGURE, true), new Column('unknown', self::say('columns.unknown')),
        ], array_map(static fn (int|string $store, Left $one): array => ['key' => 'store-'.$store, 'link' => null, 'tone' => null, 'cells' => array_filter([
            'store' => $names[$store] ?? '', 'kept' => $one->sale, 'share' => self::shareOf($one), 'unknown' => self::unknown($one),
            ...array_column(array_map(static fn ($part): array => [$part->key, $part->amount === null ? ($part->why ?? Metric::unavailable(Unavailable::DATA_NOT_AVAILABLE)) : self::share(Metric::ok($part->amount), $one->sale)], $one->parts), 1, 0),
        ], static fn (mixed $cell): bool => $cell !== null)], array_keys($left), $left), all: count($left), says: self::say('channels.costs_how'));
    }

    private function ideas(Ask $ask): Table
    {
        $ideas = $this->elsewhere->ideas(self::context($ask), 10);

        return new Table('elsewhere', self::say('blocks.elsewhere'), [
            new Column('about', self::say('columns.about'), Column::WORDS, true), new Column('where', self::say('columns.where'), Column::WORDS, true), new Column('seen', self::say('columns.rests_on')), new Column('first', self::say('columns.first_check')),
        ], array_map(static fn (array $one): array => ['key' => $one['key'], 'link' => $one['link'], 'tone' => null, 'cells' => ['about' => $one['about'], 'where' => $one['where'], 'seen' => $one['seen'], 'first' => $one['first']]], $ideas), all: count($ideas), says: self::say('channels.elsewhere_how'));
    }
}
