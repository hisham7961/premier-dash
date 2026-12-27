<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Commerce\Views;

use App\Domain\Access\Permissions as P;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Enterprise\Things\WordOf;
use App\Domain\Enterprise\Views\Answer;
use App\Domain\Enterprise\Views\Ask;
use App\Domain\Enterprise\Views\Blocks\Beside;
use App\Domain\Enterprise\Views\Blocks\Column;
use App\Domain\Enterprise\Views\Blocks\Figures;
use App\Domain\Enterprise\Views\Blocks\Leads;
use App\Domain\Enterprise\Views\Blocks\Table;
use App\Domain\Enterprise\Views\Blocks\Tile;
use App\Domain\Enterprise\Views\Building;
use App\Domain\Enterprise\Views\Filter;
use App\Domain\Enterprise\Views\View;
use App\Domain\Enterprise\Views\ViewDefinition;
use App\Domain\Intelligence\Commerce\FeesTaken;
use App\Domain\Intelligence\Commerce\OrdersInPayouts;
use App\Domain\Intelligence\ResultRow;
use App\Domain\Money\CurrencyConverter;
use App\Domain\Support\ReadOnce;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\DB;

/** What marketplaces take, what they say they still owe, and how much of that is told by them. */
final readonly class Marketplaces implements View
{
    use OfCommerce;

    public const string KEY = 'commerce.marketplaces';

    public function definition(): ViewDefinition
    {
        return new ViewDefinition(
            self::KEY, 'commerce', self::say('marketplaces.title'), self::say('marketplaces.about'), [P::ENTERPRISE_VIEW_COMMERCE], ['D04.02', 'D04.12', 'S7.1.4'], ['orders', 'payouts'], [Filter::CHANNEL],
        );
    }

    public function answer(Ask $ask): Answer
    {
        return ReadOnce::during(static function () use ($ask): Answer {
            $kinds = DB::table('connect_sources')->whereIn('legal_entity_id', $ask->companies)->where('kind', 'marketplace')->pluck('id')->map(intval(...))->all();

            return Building::for($ask)
                ->add(self::say('blocks.at_a_glance'), static fn (): ?Figures => self::figures($ask, $kinds))
                ->add(self::say('blocks.marketplaces'), static fn (): ?Table => self::table($ask, $kinds))
                ->add(self::say('blocks.fee_kinds'), static fn (): ?Table => self::fees($ask, $kinds))
                ->add(self::say('blocks.ways'), static fn (): Leads => new Leads('ways', self::say('blocks.ways'), [
                    ['key' => 'audit', 'title' => self::say('audit.kinds.fee_rose'), 'says' => self::say('marketplaces.fee_rose'), 'link' => self::to(AuditOfSelling::KEY, null, ['state' => 'fee_rose'])],
                    ['key' => 'cases', 'title' => self::say('audit.kinds.records_apart'), 'says' => self::say('marketplaces.cases'), 'link' => '/enterprise/cases'],
                ]))
                ->answer(self::coverage($ask, ['orders', 'payouts']), method: self::say('marketplaces.method'));
        });
    }

    /** @param  list<int>  $which */
    private static function only(Ask $ask, array $which): array
    {
        $chosen = self::stores($ask);

        return ['source' => array_map(strval(...), $chosen === null ? $which : array_values(array_intersect($which, $chosen)))];
    }

    /** @param  list<int>  $which */
    private static function figures(Ask $ask, array $which): ?Figures
    {
        $only = self::only($ask, $which);

        if ($only['source'] === []) {
            return null;
        }

        $shown = ['store_sales', 'store_marketplace_fees', 'settled', 'payouts_coming', 'payouts_held'];
        [$now, $before] = [self::ask($ask, $shown, ['filters' => $only]), $ask->against === null ? null : self::ask($ask, $shown, ['filters' => $only], $ask->against)];
        $taken = FeesTaken::in(self::context($ask), array_map(intval(...), $only['source']));

        return new Figures('at_a_glance', self::say('blocks.at_a_glance'), [
            ...array_map(static fn (string $one): Tile => self::tile($one, $now, $before), $shown),
            new Tile('fee_share', self::say('tiles.fee_share'), self::percent(FeesTaken::together($taken, self::context($ask), CurrencyConverter::make())), isMoreBetter: false, says: self::say('tiles.fee_share_how')),
        ]);
    }

    /** @param  list<int>  $which */
    private static function table(Ask $ask, array $which): ?Table
    {
        $only = self::only($ask, $which);

        if ($only['source'] === []) {
            return null;
        }

        $rows = self::by($ask, 'source', ['store_sales', 'store_order_count', 'store_marketplace_fees', 'store_cancel_rate', 'store_return_rate', 'settled', 'payouts_coming', 'payouts_held'], ['filters' => $only]);
        $taken = FeesTaken::in(self::context($ask), array_map(intval(...), $only['source']));
        $named = OrdersInPayouts::of(self::context($ask), array_map(intval(...), $only['source']));

        return new Table('marketplaces', self::say('blocks.marketplaces'), [
            new Column('store', self::say('columns.marketplace'), Column::WORDS, true), new Column('sales', self::say('tiles.store_sales'), Column::FIGURE, true), new Column('fees', self::say('tiles.store_marketplace_fees'), Column::FIGURE), new Column('share', self::say('tiles.fee_share'), Column::FIGURE, true),
            new Column('named', self::say('columns.in_a_payout'), Column::FIGURE), new Column('paid', self::say('tiles.settled'), Column::FIGURE), new Column('coming', self::say('tiles.payouts_coming'), Column::FIGURE), new Column('held', self::say('tiles.payouts_held'), Column::FIGURE), new Column('cancelled', self::say('tiles.store_cancel_rate'), Column::FIGURE), new Column('returned', self::say('tiles.store_return_rate'), Column::FIGURE),
        ], array_map(static fn (int|string $key, ResultRow $one): array => ['key' => 'store-'.$key, 'link' => self::to(OrdersLeft::KEY, $ask->isAboutOne() ? $ask->companies[0] : null, ['channel' => (string) $key]), 'tone' => null, 'cells' => [
            'store' => (string) $one->labels['source'], 'sales' => $one->metrics['store_sales'], 'fees' => $one->metrics['store_marketplace_fees'], 'share' => isset($taken[$key]) ? $taken[$key]->under(self::percent(Metric::ok(BigDecimal::of($taken[$key]->percent())))) : Metric::unavailable(Unavailable::NOBODY_RECORDED_IT),
            'named' => isset($named[$key]) ? self::share(self::whole($named[$key]['named']), self::whole($named[$key]['orders'])) : Metric::unavailable(Unavailable::NO_ACTIVITY), 'paid' => $one->metrics['settled'], 'coming' => $one->metrics['payouts_coming'], 'held' => $one->metrics['payouts_held'], 'cancelled' => self::percent($one->metrics['store_cancel_rate']), 'returned' => self::percent($one->metrics['store_return_rate']),
        ]], array_keys($rows), $rows), all: count($rows), says: self::say('marketplaces.how'));
    }

    /**
     * What stands in their payouts, by its kind, beside the days before.
     *
     * @param  list<int>  $which
     */
    private static function fees(Ask $ask, array $which): ?Table
    {
        $only = self::only($ask, $which);
        $rows = $only['source'] === [] ? [] : self::by($ask, 'told_kind', ['payout_parts'], ['filters' => $only]);

        if ($rows === []) {
            return null;
        }

        $before = $ask->against === null ? [] : self::by($ask, 'told_kind', ['payout_parts'], ['filters' => $only], $ask->against);

        return new Table('fee_kinds', self::say('blocks.fee_kinds'), [
            new Column('kind', self::say('columns.kind'), Column::WORDS, true), new Column('amount', self::say('columns.amount'), Column::FIGURE, true), new Column('before', self::say('columns.before'), Column::FIGURE), new Column('moved', self::say('columns.moved'), Column::FIGURE),
        ], array_map(static fn (int|string $kind, ResultRow $one): array => ['key' => (string) $kind ?: 'unknown', 'link' => null, 'tone' => null, 'cells' => array_filter([
            'kind' => WordOf::of('payout_items', 'kind', (string) $kind ?: 'other'), 'amount' => $one->metrics['payout_parts'], 'before' => $before[$kind]->metrics['payout_parts'] ?? null,
            'moved' => isset($before[$kind]) ? self::moved($one->metrics['payout_parts'], $before[$kind]->metrics['payout_parts'], 'payout_parts') : null,
        ], static fn (mixed $cell): bool => $cell !== null)], array_keys($rows), $rows), all: count($rows), says: self::say('marketplaces.kinds_how'));
    }
}
