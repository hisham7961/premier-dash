<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Supply\Views;

use App\Domain\Access\Permissions as P;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Enterprise\Supply\Bought;
use App\Domain\Enterprise\Supply\Purchase;
use App\Domain\Enterprise\Supply\Purchases;
use App\Domain\Enterprise\Supply\Rates;
use App\Domain\Enterprise\Supply\Suppliers;
use App\Domain\Enterprise\Supply\SupplyCoverage;
use App\Domain\Enterprise\Views\Answer;
use App\Domain\Enterprise\Views\Ask;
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
use App\Domain\Money\Money;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/** What was bought and at which price: by quantity, by supplier, beside the last time, and what can be asked for because of it. */
final readonly class Buying implements View
{
    use OfSupply;

    public const KEY = 'supply.buying';

    public function __construct(private SupplyCoverage $coverage, private Rates $rates) {}

    public function definition(): ViewDefinition
    {
        return new ViewDefinition(self::KEY, 'supply', self::say('buying.title'), self::say('buying.about'), [P::ENTERPRISE_VIEW_SUPPLY, P::PURCHASES_VIEW_SUPPLIER_PRICING], ['D06.02'], ['supplies', 'odoo:purchasing', 'odoo:stock'], [Filter::SEARCH], isOfDays: false);
    }

    public function answer(Ask $ask): Answer
    {
        $buys = $ask->has(P::PURCHASES_VIEW);
        $coverage = $this->coverage->of($ask->companies, ['supplies'], $buys);
        $purchases = Purchases::of($ask->companies, ...[...Suppliers::year(), $buys]);

        if ($purchases === []) {
            return self::nothingYet($ask, 'supplies', $coverage);
        }

        $search = mb_strtolower((string) $ask->only(Filter::SEARCH));
        $all = array_values(array_filter(Bought::of($purchases), static fn (array $one): bool => $search === '' || str_contains(mb_strtolower($one['name']), $search)));
        $currency = $ask->currency ?? $this->rates->ownOf($ask->companies[0]);

        return Building::for($ask)
            ->block('glance', self::say('buying.glance'), fn (): Figures => $this->glance($purchases, $all, $currency))
            ->block('ask', self::say('buying.ask'), static fn (): ?Sentences => self::ask($all))
            ->block('articles', self::say('buying.articles'), static fn (): ?Table => self::articles($ask, $all))
            ->block('steps', self::say('buying.steps'), static fn (): ?Table => self::steps($ask, $all))
            ->block('open', self::say('buying.open'), static fn (): ?Table => self::open($ask, $purchases))
            ->block('leads', self::say('buying.leads'), static fn (): Leads => new Leads('leads', self::say('buying.leads'), [['key' => 'reorder', 'title' => self::say('buying.reorder'), 'says' => self::say('buying.reorder_how'), 'link' => '/reorder']]), P::PURCHASES_VIEW)
            ->answer($coverage, $buys ? [] : [self::say('without_books')], self::say('buying.method', ['days' => Suppliers::BACK]));
    }

    /**
     * @param  list<Purchase>  $purchases
     * @param  list<array<string, mixed>>  $all
     */
    private function glance(array $purchases, array $all, string $currency): Figures
    {
        $counted = array_values(array_filter($purchases, static fn (Purchase $one): bool => $one->state !== 'cancelled' && $one->state !== 'asked'));
        $worth = self::sum(array_map(function (Purchase $one) use ($currency): Metric {
            $paid = $one->worth();
            $money = $paid === null ? null : $this->rates->turned($one->company, (string) $paid, $one->currency, $currency, $one->orderedOn);

            return $money === null ? self::pieces(null) : Metric::ok($money);
        }, $counted), $currency);

        return new Figures('glance', self::say('buying.glance'), [
            new Tile('worth', self::say('buying.worth'), $worth, says: self::say('buying.worth_how', ['n' => count($counted)])),
            new Tile('dearer', self::say('buying.dearer'), Metric::ok(count(array_filter($all, static fn (array $one): bool => self::moved($one)?->isGreaterThan(1) ?? false))), isMoreBetter: false, says: self::say('buying.dearer_how')),
            new Tile('cheaper', self::say('buying.cheaper'), Metric::ok(count(array_filter($all, static fn (array $one): bool => self::moved($one)?->isLessThan(-1) ?? false))), isMoreBetter: true, says: self::say('buying.dearer_how')),
            new Tile('askable', self::say('buying.askable'), Metric::ok(count(array_filter($all, static fn (array $one): bool => $one['ask'] !== null))), says: self::say('buying.askable_how')),
        ]);
    }

    /** @param  array<string, mixed>  $one */
    private static function moved(array $one): ?BigDecimal
    {
        return $one['before'] === null ? null : BigDecimal::of($one['last']['price'])->minus($one['before']['price'])->multipliedBy(100)->dividedBy($one['before']['price'], 1, RoundingMode::HalfUp);
    }

    /** @param  list<array<string, mixed>>  $all */
    private static function ask(array $all): ?Sentences
    {
        $these = array_values(array_filter($all, static fn (array $one): bool => $one['ask'] !== null));
        usort($these, static fn (array $one, array $other): int => $one['currency'] <=> $other['currency'] ?: BigDecimal::of($other['ask']['saves'])->compareTo($one['ask']['saves']));

        return self::sentences('ask', self::say('buying.ask'), array_map(static fn (array $one): array => self::sentence(self::say('buying.'.$one['ask']['kind'], [
            'name' => $one['name'], 'supplier' => $one['ask']['supplier'], 'price' => self::price($one['ask']['price'], $one['currency']), 'last' => self::price($one['last']['price'], $one['currency']), 'n' => self::plain($one['ask']['pieces']), 'day' => $one['ask']['on'],
            'saves' => self::price($one['ask']['saves'], $one['currency']),
        ]), Block::WATCH, self::way('buying', ['search' => $one['name']])), array_slice($these, 0, 10)), self::say('buying.ask_how'));
    }

    private static function price(string $amount, string $currency): string
    {
        return self::amount(Metric::ok(Money::of($amount, $currency)));
    }

    /** @param  list<array<string, mixed>>  $all */
    private static function articles(Ask $ask, array $all): ?Table
    {
        usort($all, static fn (array $one, array $other): int => (self::moved($other) ?? BigDecimal::zero())->abs()->compareTo((self::moved($one) ?? BigDecimal::zero())->abs()));
        $money = static fn (array $one, string $which): ?Metric => $one[$which] === null ? null : Metric::ok(Money::of($one[$which]['price'], $one['currency']));

        return $all === [] ? null : self::paged($ask, 'articles', self::say('buying.articles'), self::columns(['name' => Column::WORDS.'!', 'last_price' => Column::FIGURE.'!', 'price_before' => Column::FIGURE, 'change' => Column::FIGURE.'!', 'least_price' => Column::FIGURE, 'supplier' => Column::WORDS, 'pieces' => Column::FIGURE, 'day' => Column::DAY, 'times' => Column::FIGURE]),
            array_map(static fn (array $one): array => self::row('bought-'.md5($one['article'].$one['currency']), [
                'name' => self::told($one['name']), 'last_price' => $money($one, 'last'), 'price_before' => $money($one, 'before'), 'least_price' => $money($one, 'least'), 'supplier' => self::told($one['last']['supplier']), 'pieces' => self::pieces($one['last']['pieces']), 'day' => $one['last']['on'],
                'change' => $one['before'] === null ? null : Unit::on(Metric::ok(self::moved($one) ?? 0), Unit::PERCENT), 'times' => Metric::ok($one['times']),
            ], null, self::moved($one)?->isGreaterThanOrEqualTo(10) ? Block::WATCH : null), $all), self::say('buying.articles_how'));
    }

    /** @param  list<array<string, mixed>>  $all */
    private static function steps(Ask $ask, array $all): ?Table
    {
        $rows = [];

        foreach ($all as $one) {
            foreach (count($one['steps']) > 1 ? $one['steps'] : [] as $at => $step) {
                $rows[] = self::row('step-'.md5($one['article'].$one['currency']).'-'.$at, ['name' => self::told($one['name']), 'from_pieces' => self::pieces($step['from']), 'price_then' => Metric::ok(Money::of($step['price'], $one['currency'])), 'times' => Metric::ok($step['times'])]);
            }
        }

        return $rows === [] ? null : self::paged($ask, 'steps', self::say('buying.steps'), self::columns(['name' => Column::WORDS.'!', 'from_pieces' => Column::FIGURE.'!', 'price_then' => Column::FIGURE.'!', 'times' => Column::FIGURE]), $rows, self::say('buying.steps_how'));
    }

    /** @param  list<Purchase>  $purchases */
    private static function open(Ask $ask, array $purchases): ?Table
    {
        $open = array_values(array_filter($purchases, static fn (Purchase $one): bool => $one->isOpen()));

        return $open === [] ? null : self::paged($ask, 'open', self::say('buying.open'), self::columns(['number' => Column::WORDS.'!', 'supplier' => Column::WORDS.'!', 'state' => Column::STATE, 'ordered_on' => Column::DAY, 'promised_on' => Column::DAY.'!', 'ordered' => Column::FIGURE, 'came' => Column::FIGURE]),
            array_map(static fn (Purchase $one): array => self::row('open-'.md5($one->origin.$one->key), [
                'number' => self::told($one->number), 'supplier' => self::told($one->supplierName), 'state' => Column::state(self::word($one->state)), 'ordered_on' => $one->orderedOn, 'promised_on' => $one->promisedOn, 'ordered' => self::pieces($one->pieces('ordered')), 'came' => self::pieces($one->pieces('received')),
            ], $one->link), $open));
    }
}
