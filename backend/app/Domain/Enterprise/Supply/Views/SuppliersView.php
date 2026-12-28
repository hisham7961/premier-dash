<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Supply\Views;

use App\Domain\Access\Permissions as P;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Enterprise\Supply\Purchase;
use App\Domain\Enterprise\Supply\Purchases;
use App\Domain\Enterprise\Supply\Supplier;
use App\Domain\Enterprise\Supply\Suppliers;
use App\Domain\Enterprise\Supply\SupplyCoverage;
use App\Domain\Enterprise\Views\Answer;
use App\Domain\Enterprise\Views\Ask;
use App\Domain\Enterprise\Views\Blocks\Bars;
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
use App\Domain\Intelligence\Supply\Concentration;
use App\Domain\Intelligence\Supply\SupplierScore;
use App\Domain\Money\Money;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/** Whom the company buys from: a score that says what it is made of, days as a spread, prices, and how much hangs on one. */
final readonly class SuppliersView implements View
{
    use OfSupply;

    public const KEY = 'supply.suppliers';

    public function __construct(private Suppliers $suppliers, private SupplyCoverage $coverage) {}

    public function definition(): ViewDefinition
    {
        return new ViewDefinition(self::KEY, 'supply', self::say('suppliers.title'), self::say('suppliers.about'), [P::ENTERPRISE_VIEW_SUPPLY], ['D06.01', 'D06.12', 'D06.13', 'D06.16'], ['supplies', 'defects', 'odoo:purchasing', 'odoo:stock'], [Filter::SUPPLIER], isOfDays: false);
    }

    public function answer(Ask $ask): Answer
    {
        $buys = $ask->has(P::PURCHASES_VIEW);
        [$from, $to] = Suppliers::year();
        $coverage = $this->coverage->of($ask->companies, ['supplies'], $buys);
        $purchases = Purchases::of($ask->companies, $from, $to, $buys);

        if ($purchases === []) {
            return self::nothingYet($ask, 'supplies', $coverage);
        }

        $all = $this->suppliers->of($ask->companies, $purchases, $ask->currency);
        $only = $ask->only(Filter::SUPPLIER);
        $one = $only === null ? null : array_find($all, static fn (Supplier $its): bool => $its->thing === (int) $only);
        $some = $only === null ? $all : array_values(array_filter([$one]));

        return Building::for($ask)
            ->block('glance', self::say('suppliers.glance'), static fn (): Figures => self::glance($some, $all))
            ->block('look', self::say('suppliers.look'), static fn (): ?Sentences => self::look($some, $only === null ? $purchases : []))
            ->block('parts', self::say('suppliers.parts'), static fn (): ?Bars => $one === null ? null : self::parts($one))
            ->block('why', self::say('suppliers.why'), static fn (): ?Sentences => $one === null ? null : self::why($one))
            ->block('suppliers', self::say('suppliers.suppliers'), static fn (): ?Table => $some === [] ? null : self::table($ask, $some))
            ->block('lead', self::say('suppliers.lead'), static fn (): ?Table => self::lead($ask, $some))
            ->block('prices', self::say('suppliers.prices'), static fn (): Table|Sentences => self::prices($ask, $some), P::PURCHASES_VIEW_SUPPLIER_PRICING)
            ->block('hangs_on', self::say('suppliers.hangs_on'), static fn (): ?Leads => $ask->isAboutOne() ? new Leads('hangs_on', self::say('suppliers.hangs_on'), [['key' => 'hangs_on', 'title' => self::say('suppliers.hangs_on_open'), 'says' => self::say('suppliers.hangs_on_how'), 'link' => '/enterprise/excellence/hangs-on?entity='.$ask->companies[0]]]) : null, P::ENTERPRISE_VIEW_OPERATIONS)
            ->answer($coverage, array_values(array_filter([$buys ? null : self::say('without_books'), count($purchases) >= Purchases::MOST ? self::say('suppliers.too_many', ['n' => Purchases::MOST]) : null, $only !== null && $one === null ? self::say('suppliers.none_of_it') : null])), self::say('suppliers.method', ['days' => Suppliers::BACK]));
    }

    /**
     * @param  list<Supplier>  $some
     * @param  list<Supplier>  $all
     */
    private static function glance(array $some, array $all): Figures
    {
        $hangs = self::hangs($all);
        $days = array_merge(...array_map(static fn (Supplier $one): array => $one->days, $some));
        sort($days);
        $timed = array_reduce($some, static fn (array $sum, Supplier $one): array => [$sum[0] + (int) ($one->told['reliability']['good'] ?? 0), $sum[1] + (int) ($one->told['reliability']['all'] ?? 0)], [0, 0]);

        return new Figures('glance', self::say('suppliers.glance'), array_values(array_filter([
            count($some) !== 1 ? new Tile('n', self::say('suppliers.n'), Metric::ok(count($some)), says: self::say('suppliers.n_how')) : new Tile('score', self::say('suppliers.score'), $some[0]->score['score'], says: self::say('suppliers.score_how', ['n' => $some[0]->score['weighs']])),
            new Tile('in_time', self::say('suppliers.in_time'), self::percent((string) $timed[0], (string) $timed[1]), says: self::say('suppliers.in_time_how', ['n' => $timed[1]])),
            new Tile('median', self::say('suppliers.median'), self::days($days === [] ? null : $days[intdiv(count($days) - 1, 2)]), isMoreBetter: false, says: self::say('suppliers.median_how', ['n' => count($days)])),
            new Tile('late', self::say('suppliers.late'), Metric::ok(array_sum(array_map(static fn (Supplier $one): int => $one->late, $some))), isMoreBetter: false, says: self::say('suppliers.late_how')),
            count($all) > 1 && count($some) > 1 ? new Tile('hangs', self::say('suppliers.hangs'), Unit::on($hangs['share'], Unit::PERCENT), isMoreBetter: false, says: $hangs['first'] === null ? null : self::say('suppliers.hangs_how', ['name' => $all[$hangs['first']]->name])) : null,
        ])));
    }

    /** @param  list<Supplier>  $all  @return array{first: int|string|null, share: Metric, makes_most: int, of: int} */
    private static function hangs(array $all): array
    {
        return Concentration::of(array_filter(array_map(static fn (Supplier $one): ?Money => $one->worth->money(), $all)));
    }

    private static function percent(string $good, string $all): Metric
    {
        return BigDecimal::of($all)->isPositive() ? Unit::on(Metric::ok(BigDecimal::of($good)->multipliedBy(100)->dividedBy($all, 1, RoundingMode::HalfUp)), Unit::PERCENT) : Metric::unavailable(Unavailable::NO_ACTIVITY);
    }

    /**
     * @param  list<Supplier>  $some
     * @param  list<Purchase>  $purchases  of all of them
     */
    private static function look(array $some, array $purchases): ?Sentences
    {
        $these = [];
        $hangs = self::hangs($some);

        if (count($some) > 1 && $hangs['first'] !== null && $hangs['share']->isAvailable() && BigDecimal::of((string) $hangs['share']->decimal())->isGreaterThanOrEqualTo(Concentration::MUCH)) {
            $these[] = self::sentence(self::say('suppliers.say.hangs', ['name' => $some[$hangs['first']]->name, 'share' => self::plain((string) $hangs['share']->decimal()), 'n' => $hangs['makes_most'], 'of' => $hangs['of']]), Block::WATCH);
        }

        foreach ($some as $one) {
            $link = self::to($one);

            if ($one->late > 0) {
                $these[] = self::sentence(self::say('suppliers.say.late', ['name' => $one->name, 'n' => $one->late]), Block::ACT, $link);
            }

            // The last third of its orders beside those before it, where both are enough to speak of.
            $n = intdiv(count($one->days), 3);

            if ($n >= 3) {
                [$before, $now] = [array_slice($one->days, 0, -$n), array_slice($one->days, -$n)];
                [$was, $is] = [BigDecimal::of(array_sum($before))->dividedBy(count($before), 1, RoundingMode::HalfUp), BigDecimal::of(array_sum($now))->dividedBy(count($now), 1, RoundingMode::HalfUp)];

                if ($is->minus($was)->isGreaterThanOrEqualTo(3) && $is->multipliedBy(5)->isGreaterThanOrEqualTo($was->multipliedBy(6))) {
                    $these[] = self::sentence(self::say('suppliers.say.slower', ['name' => $one->name, 'was' => self::plain($was->toScale(0, RoundingMode::HalfUp)), 'is' => self::plain($is->toScale(0, RoundingMode::HalfUp)), 'n' => $n]), Block::WATCH, $link);
                }
            }

            $refused = $one->told['quality'] ?? null;

            if ($refused !== null && BigDecimal::of($refused['good'])->multipliedBy(100)->isLessThan(BigDecimal::of($refused['all'])->multipliedBy(97))) {
                $these[] = self::sentence(self::say('suppliers.say.refused', ['name' => $one->name, 'n' => self::plain($one->refused), 'of' => self::plain($refused['all'])]), Block::WATCH, $link);
            }
        }

        // An article that only one supplier ever sent.
        $by = [];

        foreach ($purchases as $its) {
            foreach ($its->lines as $line) {
                $by[$its->company.'|'.$line['article']][$its->supplier] = true;
            }
        }

        $alone = count(array_filter($by, static fn (array $of): bool => count($of) === 1));

        if (count($by) > 1 && $alone > 0) {
            $these[] = self::sentence(self::say('suppliers.say.alone', ['n' => $alone, 'of' => count($by)]));
        }

        return self::sentences('look', self::say('suppliers.look'), array_slice($these, 0, 12));
    }

    private static function to(Supplier $one): ?string
    {
        return $one->thing === null ? null : self::way('suppliers', ['supplier' => $one->thing]);
    }

    private static function parts(Supplier $one): Bars
    {
        return new Bars('parts', self::say('suppliers.parts'), self::say('suppliers.of_a_hundred'), array_map(static fn (string $key): array => [
            'key' => $key, 'title' => self::say('suppliers.part.'.$key), 'value' => ($one->score['parts'][$key] ?? null)?->of ?? Metric::unavailable(isset($one->told[$key]) ? Unavailable::INSUFFICIENT_HISTORY : Unavailable::DATA_NOT_AVAILABLE), 'beside' => null, 'link' => null,
        ], array_keys(SupplierScore::USUAL)), says: self::say($one->version === null ? 'suppliers.usual_weights' : 'suppliers.own_weights', ['n' => (int) $one->version]));
    }

    private static function why(Supplier $one): Sentences
    {
        $these = [];

        foreach (array_keys(SupplierScore::USUAL) as $key) {
            $its = $one->told[$key] ?? null;
            $part = $one->score['parts'][$key] ?? null;
            $these[] = $its === null ? self::sentence(self::say('suppliers.told.no_'.$key), Block::UNKNOWN)
                : self::sentence(self::say('suppliers.told.'.$key, ['good' => self::plain($its['good']), 'all' => self::plain($its['all']), 'cases' => $its['cases'], 'weight' => $part?->weight ?? 0]), $part?->of === null ? Block::UNKNOWN : null);
        }

        return new Sentences('why', self::say('suppliers.why'), $these, self::say('suppliers.why_how', ['n' => SupplierScore::LEAST]));
    }

    /** @param  list<Supplier>  $some */
    private static function table(Ask $ask, array $some): Table
    {
        $part = static fn (Supplier $one, string $key): Metric => ($one->score['parts'][$key] ?? null)?->of ?? Metric::unavailable(isset($one->told[$key]) ? Unavailable::INSUFFICIENT_HISTORY : Unavailable::DATA_NOT_AVAILABLE);
        $seesPrices = $ask->has(P::PURCHASES_VIEW_SUPPLIER_PRICING);

        return self::paged($ask, 'suppliers', self::say('suppliers.suppliers'), self::columns([
            'name' => Column::WORDS.'!', 'score' => Column::FIGURE.'!', 'orders' => Column::FIGURE, ...($seesPrices ? ['worth' => Column::FIGURE] : []), 'quality' => Column::FIGURE, 'price' => Column::FIGURE, 'fulfilment' => Column::FIGURE, 'reliability' => Column::FIGURE,
            'missing' => Column::FIGURE, 'refused' => Column::FIGURE, 'terms' => Column::FIGURE,
        ]), array_map(static fn (Supplier $one): array => self::row('supplier-'.md5($one->company.$one->key), [
            'name' => self::told($one->name), 'score' => $one->score['score'], 'orders' => Metric::ok($one->orders), ...($seesPrices ? ['worth' => $one->worth] : []), 'quality' => $part($one, 'quality'), 'price' => $part($one, 'price'), 'fulfilment' => $part($one, 'fulfilment'),
            'reliability' => $part($one, 'reliability'), 'missing' => isset($one->told['fulfilment']) ? self::pieces($one->missing) : null, 'refused' => isset($one->told['quality']) ? self::pieces($one->refused) : null, 'terms' => $one->termsDays === null ? null : self::days($one->termsDays),
        ], self::to($one)), $some), self::say('suppliers.suppliers_how'));
    }

    /** @param  list<Supplier>  $some */
    private static function lead(Ask $ask, array $some): ?Table
    {
        $some = array_values(array_filter($some, static fn (Supplier $one): bool => $one->lead !== null));

        return $some === [] ? null : self::paged($ask, 'lead', self::say('suppliers.lead'), self::columns(['name' => Column::WORDS.'!', 'median' => Column::FIGURE.'!', 'most_between' => Column::WORDS.'!', 'shortest' => Column::FIGURE, 'longest' => Column::FIGURE, 'cases' => Column::FIGURE]), array_map(static function (Supplier $one): array {
            $days = $one->days;
            sort($days);
            $at = static fn (int $tenths): int => $days[intdiv((count($days) - 1) * $tenths, 10)];

            return self::row('lead-'.md5($one->company.$one->key), [
                'name' => self::told($one->name), 'median' => self::days((string) $one->lead?->median), 'most_between' => count($days) < 5 ? self::say('suppliers.few', ['n' => count($days)]) : self::say('suppliers.between', ['from' => $at(1), 'to' => $at(9)]),
                'shortest' => self::days($one->lead?->shortest), 'longest' => self::days($one->lead?->longest), 'cases' => Metric::ok(count($days)),
            ], self::to($one));
        }, $some), self::say('suppliers.lead_how'));
    }

    /** @param  list<Supplier>  $some */
    private static function prices(Ask $ask, array $some): Table|Sentences
    {
        $rows = [];

        foreach ($some as $one) {
            foreach ($one->prices as $its) {
                $rows[] = [BigDecimal::of($its['percent'])->abs(), self::row('price-'.md5($one->company.$one->key.$its['article'].$its['currency']), [
                    'name' => self::told($its['name']), 'supplier' => self::told($one->name), 'was' => Metric::ok(Money::of($its['was'], $its['currency'])), 'is' => Metric::ok(Money::of($its['is'], $its['currency'])),
                    'change' => Unit::on(Metric::ok(BigDecimal::of($its['percent'])), Unit::PERCENT), 'day' => $its['on'],
                ], self::to($one), BigDecimal::of($its['percent'])->isGreaterThanOrEqualTo(10) ? Block::WATCH : null)];
            }
        }

        usort($rows, static fn (array $one, array $other): int => $other[0]->compareTo($one[0]));

        return $rows === [] ? new Sentences('prices', self::say('suppliers.prices'), [self::sentence(self::say('suppliers.no_change'))], self::say('suppliers.prices_how')) : self::paged($ask, 'prices', self::say('suppliers.prices'), self::columns(['name' => Column::WORDS.'!', 'supplier' => Column::WORDS, 'was' => Column::FIGURE, 'is' => Column::FIGURE.'!', 'change' => Column::FIGURE.'!', 'day' => Column::DAY]), array_column($rows, 1), self::say('suppliers.prices_how'));
    }
}
