<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Commerce\Views;

use App\Domain\Access\Permissions as P;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Enterprise\Commerce\Countries;
use App\Domain\Enterprise\Views\Answer;
use App\Domain\Enterprise\Views\Ask;
use App\Domain\Enterprise\Views\Asked\OffersItsOwn;
use App\Domain\Enterprise\Views\Blocks\Cohorts;
use App\Domain\Enterprise\Views\Blocks\Column;
use App\Domain\Enterprise\Views\Blocks\Figures;
use App\Domain\Enterprise\Views\Blocks\Table;
use App\Domain\Enterprise\Views\Blocks\Tile;
use App\Domain\Enterprise\Views\Building;
use App\Domain\Enterprise\Views\Filter;
use App\Domain\Enterprise\Views\Unit;
use App\Domain\Enterprise\Views\View;
use App\Domain\Enterprise\Views\ViewDefinition;
use App\Domain\Intelligence\Commerce\ReturningCustomers;
use App\Domain\Strategy\Said;
use App\Domain\Support\ReadOnce;
use App\Models\User;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/** Who buys again and what groups of customers come to. Nobody is named, for a store tells a digest and no more. */
final readonly class Customers implements OffersItsOwn, View
{
    use OfCommerce;

    public const string KEY = 'commerce.customers';

    public function __construct(private ReturningCustomers $customers) {}

    public function definition(): ViewDefinition
    {
        return new ViewDefinition(
            self::KEY, 'commerce', self::say('customers.title'), self::say('customers.about'), [P::ENTERPRISE_VIEW_COMMERCE, P::ENTERPRISE_VIEW_CUSTOMERS], ['D04.09'], ['orders'], [Filter::CHANNEL, Filter::COUNTRY],
        );
    }

    public function choices(User $reader, array $companies): array
    {
        return [Filter::COUNTRY => Countries::choices($companies)];
    }

    public function answer(Ask $ask): Answer
    {
        return ReadOnce::during(fn (): Answer => Building::for($ask)
            ->add(self::say('blocks.at_a_glance'), fn (): Figures => $this->figures($ask))
            ->add(self::say('blocks.cohorts'), fn (): ?Cohorts => $this->cohorts($ask))
            ->add(self::say('blocks.worth'), fn (): ?Table => $this->worth($ask))
            ->add(self::say('blocks.groups'), fn (): ?Table => $this->groups($ask))
            ->answer(self::coverage($ask), method: self::say('customers.method')));
    }

    private function figures(Ask $ask): Figures
    {
        $shown = ['store_customers', 'store_new_customers', 'average_store_order'];
        [$now, $before] = [self::ask($ask, $shown), $ask->against === null ? null : self::ask($ask, $shown, days: $ask->against)];
        $again = $this->customers->again(self::context($ask), self::stores($ask), $ask->only(Filter::COUNTRY));

        return new Figures('at_a_glance', self::say('blocks.at_a_glance'), [
            ...array_map(static fn (string $one): Tile => self::tile($one, $now, $before), $shown),
            new Tile('again', self::say('tiles.again'), $again['customers'] === 0 ? Metric::unavailable(Unavailable::NO_ACTIVITY) : self::unlessBefore(self::share(self::whole($again['again']), self::whole($again['customers'])), $again['unsure'], $again['customers']), isMoreBetter: true, says: self::say('tiles.again_how')),
            new Tile('until_again', self::say('tiles.until_again'), $again['days'] === null ? Metric::unavailable(Unavailable::NO_ACTIVITY) : Unit::on(self::whole($again['days']), Unit::DAYS), says: self::say('tiles.until_again_how')),
            new Tile('unnamed', self::say('tiles.unnamed'), self::whole($again['unnamed']), says: self::say('tiles.unnamed_how')),
        ]);
    }

    private function cohorts(Ask $ask): ?Cohorts
    {
        $rows = $this->customers->byMonth(self::context($ask), self::stores($ask), $ask->only(Filter::COUNTRY));

        return $rows === [] ? null : new Cohorts('cohorts', self::say('blocks.cohorts'), 'month', array_map(strval(...), range(1, ReturningCustomers::MONTHS - 1)), array_map(static fn (array $one): array => [
            'began' => $one['began'], 'number' => $one['number'], 'values' => array_map(static fn (?string $part): ?Metric => $part === null ? null : self::unlessBefore(self::percent(self::number($part)), $one['unsure'], $one['number']), $one['again']),
        ], $rows), self::say(array_sum(array_column($rows, 'unsure')) === 0 ? 'customers.cohorts_how' : 'customers.cohorts_seen', ['n' => ReturningCustomers::LEAST]));
    }

    /** What a customer had ordered so many months after the first order. Seen of those who had that long, and no forecast. */
    private function worth(Ask $ask): ?Table
    {
        $rows = $this->customers->worth(self::context($ask), self::stores($ask), $ask->only(Filter::COUNTRY));

        return array_sum(array_column($rows, 'customers')) === 0 ? null : new Table('worth', self::say('blocks.worth'), [
            new Column('after', self::say('columns.after'), Column::WORDS, true), new Column('each', self::say('columns.for_each_customer'), Column::FIGURE, true), new Column('orders', self::say('columns.orders_of_each'), Column::FIGURE), new Column('again', self::say('tiles.again'), Column::FIGURE), new Column('customers', self::say('columns.seen_of'), Column::FIGURE, true),
        ], array_map(static function (array $one): array {
            $few = Metric::unavailable(Unavailable::INSUFFICIENT_HISTORY);
            $isTold = $one['each'] !== null;
            $sure = static fn (Metric $figure): Metric => self::unlessBefore($figure, $one['unsure'], $one['customers']);

            return ['key' => 'after-'.$one['months'], 'link' => null, 'tone' => null, 'cells' => [
                'after' => self::say('customers.after_'.$one['months']), 'each' => $isTold ? $sure(Metric::ok($one['each'])) : $few, 'orders' => $isTold ? $sure(self::number((string) BigDecimal::of($one['orders'])->dividedBy($one['customers'], 2, RoundingMode::HalfUp))) : $few,
                'again' => $isTold ? $sure(self::share(self::whole($one['again']), self::whole($one['customers']))) : $few, 'customers' => self::whole($one['customers']),
            ]];
        }, $rows), all: count($rows), says: self::say(array_sum(array_column($rows, 'untold')) === 0 ? 'customers.worth_how' : 'customers.worth_untold', ['n' => ReturningCustomers::LEAST]));
    }

    private function groups(Ask $ask): ?Table
    {
        $told = $this->customers->groups(self::context($ask), self::stores($ask), $ask->only(Filter::COUNTRY));
        $all = array_sum(array_column($told['groups'], 'customers'));

        return $told['groups'] === [] ? null : new Table('groups', self::say('blocks.groups'), [
            new Column('group', self::say('columns.group'), Column::WORDS, true), new Column('customers', self::say('tiles.store_customers'), Column::FIGURE, true), new Column('share', self::say('columns.share'), Column::FIGURE), new Column('orders', self::say('tiles.store_order_count'), Column::FIGURE), new Column('amount', self::say('columns.ordered_with_tax'), Column::FIGURE, true),
            new Column('each', self::say('columns.for_each_customer'), Column::FIGURE), new Column('about', self::say('columns.who_they_are')),
        ], array_map(static fn (array $one): array => ['key' => 'group-'.$one['id'], 'link' => null, 'tone' => null, 'cells' => [
            'group' => self::named2($one['en'], $one['ar']), 'customers' => self::whole($one['customers']), 'share' => self::share(self::whole($one['customers']), self::whole($all)), 'orders' => self::whole($one['orders']), 'amount' => Metric::ok($one['amount']), 'each' => Metric::ok($one['each']), 'about' => self::named2($one['about_en'], $one['about_ar']),
        ]], $told['groups']), all: count($told['groups']), says: $told['untold'] === 0 ? self::say('customers.groups_how', ['days' => $told['days']]) : self::say('customers.groups_untold', ['days' => $told['days'], 'n' => $told['untold']]));
    }

    /** A figure of customers of whom some may have bought before anything was read, for no store says whether it was the first time. */
    private static function unlessBefore(Metric $figure, int $unsure, int $of): Metric
    {
        $with = ['n' => $unsure, 'of' => $of];

        return $unsure === 0 ? $figure : $figure->doubted((string) __('enterprise_commerce.customers.maybe_before', $with, 'en'), (string) __('enterprise_commerce.customers.maybe_before', $with, 'ar'));
    }

    private static function named2(string $en, string $ar): Said
    {
        return self::say('as_told', ['words' => ['en' => $en, 'ar' => $ar]]);
    }
}
