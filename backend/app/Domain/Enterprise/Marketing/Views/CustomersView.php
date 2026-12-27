<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Marketing\Views;

use App\Domain\Access\Permissions as P;
use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Enterprise\Marketing\AdAccounts;
use App\Domain\Enterprise\Marketing\AdFigures;
use App\Domain\Enterprise\Marketing\CustomersBegan;
use App\Domain\Enterprise\Marketing\Leftover;
use App\Domain\Enterprise\Marketing\PaidElsewhere;
use App\Domain\Enterprise\Marketing\Pooled;
use App\Domain\Enterprise\Views\Answer;
use App\Domain\Enterprise\Views\Ask;
use App\Domain\Enterprise\Views\Blocks\Bars;
use App\Domain\Enterprise\Views\Blocks\Block;
use App\Domain\Enterprise\Views\Blocks\Cohorts;
use App\Domain\Enterprise\Views\Blocks\Column;
use App\Domain\Enterprise\Views\Blocks\Figures;
use App\Domain\Enterprise\Views\Blocks\Table;
use App\Domain\Enterprise\Views\Blocks\Tile;
use App\Domain\Enterprise\Views\Building;
use App\Domain\Enterprise\Views\Unit;
use App\Domain\Enterprise\Views\View;
use App\Domain\Enterprise\Views\ViewDefinition;
use App\Domain\Intelligence\Economics\UnitEconomics;
use App\Domain\Intelligence\ResultRow;
use Brick\Math\BigDecimal;

/** Who bought for the first time and who came back, in groups that are too large to make anybody out. */
final readonly class CustomersView implements View
{
    use OfMarketing;

    public const KEY = 'marketing.customers';

    public function __construct(private AdAccounts $accounts, private CustomersBegan $began) {}

    public function definition(): ViewDefinition
    {
        return new ViewDefinition(self::KEY, 'marketing', self::say('customers.title'), self::say('customers.about'), [P::ENTERPRISE_VIEW_MARKETING, P::ENTERPRISE_VIEW_COMMERCE, P::ENTERPRISE_VIEW_CUSTOMERS], ['D03.08', 'S6.1.1'], ['orders', 'ad_days']);
    }

    public function answer(Ask $ask): Answer
    {
        $figures = AdFigures::for($ask);
        $began = $this->began->of($figures, BusinessTime::today()->toDateString());
        $who = $began['who'];
        $people = $who['new'] + $who['again'] + $who['unknown'];
        $coverage = $this->accounts->coverage($ask->companies, 'orders', 'ad_days');

        if ($people === 0) {
            return Building::for($ask)->answer($coverage, [self::say($who['unnamed'] === 0 && $began['since'] !== null ? 'customers.nobody' : 'customers.none')], self::say('customers.method'));
        }

        $months = $began['rows'];
        $widest = max([0, ...array_map(static fn (array $one): int => count($one['value']), $months)]);

        return Building::for($ask)
            ->block('who', self::say('customers.who'), static fn (): Figures => self::who($who, $figures))
            ->block('pays_back', self::say('customers.pays_back'), static fn (): Figures => self::paysBack($ask, $figures, $began), P::FINANCE_VIEW_PROFIT)
            ->block('worth', self::say('customers.worth'), static fn (): ?Cohorts => $widest === 0 ? null : new Cohorts('worth', self::say('customers.worth'), 'month', array_map(strval(...), range(0, $widest - 1)), array_map(static fn (array $one): array => [
                'began' => $one['began'], 'number' => $one['number'], 'values' => array_pad($one['value'], $widest, null),
            ], $months), self::say('customers.worth_how')))
            ->block('came_back', self::say('customers.came_back'), static fn (): ?Bars => $months === [] ? null : new Bars('came_back', self::say('customers.came_back'), self::say('customers.came_back'), array_map(static fn (array $one): array => [
                'key' => 'month-'.$one['began'], 'title' => substr($one['began'], 0, 7), 'value' => Unit::on($one['again'], Unit::PERCENT), 'beside' => null, 'link' => null,
            ], $months), says: self::say('customers.came_back_how')))
            ->block('countries', self::say('customers.countries'), static fn (): ?Table => $people < CustomersBegan::LEAST ? null : self::byCountry($figures))
            ->answer($coverage, $began['few'] > 0 || $months === [] ? [self::say('customers.few', ['n' => CustomersBegan::LEAST])] : [], self::say('customers.method'));
    }

    /** @param  array{new: int, again: int, unknown: int, unnamed: int}  $who */
    private static function who(array $who, AdFigures $figures): Figures
    {
        $told = CustomersBegan::inGroups($who);
        $all = $figures->totals(['store_new_customers', 'ad_cost_per_new_customer']);
        $isWhole = $who['unknown'] + $who['unnamed'] === 0 && $all['store_new_customers']->isAvailable() && ! $all['store_new_customers']->isEstimated();
        $new = $told['new'];

        return new Figures('who', self::say('customers.who'), [
            new Tile('new', self::say('customers.new'), $isWhole || ! $new->isAvailable() ? $new : $new->doubted(self::say('customers.new_at_least')->in('en'), self::say('customers.new_at_least')->in('ar'))),
            new Tile('again', self::say('customers.again'), $told['again']),
            ...($who['unknown'] === 0 ? [] : [new Tile('unknown', self::say('customers.unknown'), $told['unknown'], says: self::say('customers.unknown_how'))]),
            new Tile('cost', self::say('customers.cost'), self::cost($told['new'], $all, $figures), says: self::say('customers.cost_how')),
        ]);
    }

    /** @param  array<string, Metric>  $all */
    private static function cost(Metric $new, array $all, AdFigures $figures): Metric
    {
        return $new->isAvailable() ? PaidElsewhere::told(CustomersBegan::costOfOne($all), PaidElsewhere::in($figures)['elsewhere'], false) : $new;
    }

    /**
     * What was spent on a customer, less what the month of the beginning leaves, over what each month since leaves.
     *
     * @param  array{monthly: Metric, first: Metric, who: array{new: int, again: int, unknown: int, unnamed: int}}  $began
     */
    private static function paysBack(Ask $ask, AdFigures $figures, array $began): Figures
    {
        [,, $before] = Leftover::of($ask, $figures);
        $cost = self::cost(CustomersBegan::inGroups($began['who'])['new'], $figures->totals(['store_new_customers', 'ad_cost_per_new_customer']), $figures);
        $margin = $before->share;
        $left = static fn (Metric $ordered): Metric => UnitEconomics::mostForAnOrder($ordered, $margin);
        [$first, $monthly] = [$left($began['first']), $left($began['monthly'])];
        $open = $cost->isAvailable() && $first->isAvailable() ? Metric::ok($cost->money()->minus($first->money()))->asSureAs($cost, $first) : ($cost->isAvailable() ? Metric::missingAs($first) : Metric::missingAs($cost));
        $months = $open->isAvailable() && ! $open->money()->isPositive() ? Metric::ok(BigDecimal::zero())->asSureAs($open) : UnitEconomics::monthsToPayBack($open, $monthly);

        return new Figures('pays_back', self::say('customers.pays_back'), [
            new Tile('cost', self::say('customers.cost'), $cost), new Tile('first', self::say('customers.first_leaves'), $first, says: self::say('customers.first_leaves_how')),
            new Tile('monthly', self::say('customers.month_leaves'), $monthly, says: self::say('customers.month_leaves_how')), new Tile('months', self::say('customers.pays_back'), $months, says: self::say('customers.pays_back_how')),
        ]);
    }

    /** @param  list<ResultRow>  $rows */
    private static function people(array $rows): int
    {
        return (int) array_sum(array_map(static fn (ResultRow $one): int => (int) ($one->metrics['store_customers']->decimal() ?? 0), $rows));
    }

    private static function byCountry(AdFigures $figures): ?Table
    {
        $names = ['store_customers', 'store_order_count', 'store_sales'];
        $rows = $figures->rows($names, ['country']);
        $isMany = static fn (ResultRow $one): bool => (int) ($one->metrics['store_customers']->decimal() ?? 0) >= CustomersBegan::LEAST;
        $many = array_values(array_filter($rows, $isMany));
        $few = array_values(array_filter($rows, static fn (ResultRow $one): bool => ! $isMany($one)));

        // One country alone, or a few people in several, could be made out by taking the others from the whole. So the next
        // larger one stands with them.
        while ($many !== [] && $few !== [] && (count($few) === 1 || self::people($few) < CustomersBegan::LEAST)) {
            $few[] = array_pop($many);
        }

        if ($many === []) {
            return null;
        }

        $told = array_map(static fn (ResultRow $one): array => self::row('country-'.($one->keys['country'] ?? 'none'), ['name' => $one->keys['country'] === null ? self::say('customers.no_country') : (string) $one->labels['country'], ...self::cells($one->metrics, $names)]), $many);

        if ($few !== []) {
            $told[] = self::row('others', ['name' => self::say('customers.others'), 'store_customers' => null, 'store_order_count' => Pooled::sum(array_map(static fn (ResultRow $one): Metric => $one->metrics['store_order_count'], $few)), 'store_sales' => Pooled::sum(array_map(static fn (ResultRow $one): Metric => $one->metrics['store_sales'], $few))], tone: Block::UNKNOWN);
        }

        return new Table('countries', self::say('customers.countries'), [new Column('name', self::say('columns.country'), Column::WORDS, true), ...self::columns($names, 'store_customers', 'store_sales')], $told, all: count($told), says: self::say('customers.countries_how', ['n' => CustomersBegan::LEAST]));
    }
}
