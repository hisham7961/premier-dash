<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Supply\Views;

use App\Domain\Access\Permissions as P;
use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Enterprise\Supply\Consignment;
use App\Domain\Enterprise\Supply\Consignments;
use App\Domain\Enterprise\Supply\Lots;
use App\Domain\Enterprise\Supply\Lying;
use App\Domain\Enterprise\Supply\Pace;
use App\Domain\Enterprise\Supply\Purchase;
use App\Domain\Enterprise\Supply\Purchases;
use App\Domain\Enterprise\Supply\RunningOut;
use App\Domain\Enterprise\Supply\Stock;
use App\Domain\Enterprise\Supply\SupplyCoverage;
use App\Domain\Enterprise\Views\Answer;
use App\Domain\Enterprise\Views\Ask;
use App\Domain\Enterprise\Views\Blocks\Block;
use App\Domain\Enterprise\Views\Blocks\Column;
use App\Domain\Enterprise\Views\Blocks\Figures;
use App\Domain\Enterprise\Views\Blocks\Sentences;
use App\Domain\Enterprise\Views\Blocks\Table;
use App\Domain\Enterprise\Views\Blocks\Tile;
use App\Domain\Enterprise\Views\Building;
use App\Domain\Enterprise\Views\View;
use App\Domain\Enterprise\Views\ViewDefinition;
use App\Domain\Intelligence\Supply\LotOutlook;
use App\Domain\Strategy\Said;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;

/** The way of goods as it stands today: what is ordered, on the way, in customs and in store, and what of it needs somebody. */
final readonly class WayOfGoods implements View
{
    use OfSupply;

    public const KEY = 'supply.overview';

    /** Days back an order is looked for; one that is still open is told however old it is. */
    private const BACK = 180;

    public function __construct(private Consignments $consignments, private Lots $lots, private RunningOut $out, private Stock $stock, private SupplyCoverage $coverage) {}

    public function definition(): ViewDefinition
    {
        return new ViewDefinition(self::KEY, 'supply', self::say('overview.title'), self::say('overview.about'), [P::ENTERPRISE_VIEW_SUPPLY], ['D06.01', 'S9.1.1', 'X9.1'], ['supplies', 'freights', 'stock', 'orders', 'odoo:purchasing', 'odoo:stock'], isOfDays: false);
    }

    public function answer(Ask $ask): Answer
    {
        [$buys, $books] = [$ask->has(P::PURCHASES_VIEW), $ask->has(P::INVENTORY_VIEW)];
        $coverage = $this->coverage->of($ask->companies, ['supplies', 'freights', 'stock'], $buys || $books);
        $today = BusinessTime::today();
        $orders = array_values(array_filter(Purchases::of($ask->companies, $today->subDays(self::BACK)->toDateString(), $today->toDateString(), $buys), static fn (Purchase $one): bool => $one->isOpen()));
        $way = array_values(array_filter($this->consignments->once($this->consignments->of($ask->companies, $ask->currency, static fn (object $rows): object => $rows->whereNotIn('f.state', ['received', 'cancelled'])), $ask->currency), static fn (Consignment $one): bool => ! $one->isOver()));
        $lots = $this->lots->of($ask->companies, $books);
        $out = $this->out->of($ask->companies, $books, $orders);

        if ($orders === [] && $way === [] && $lots === [] && $out === [] && ! SupplyCoverage::tellsAny($ask->companies, 'supplies', 'freights', 'stock') && array_all($ask->companies, static fn (int $one): bool => Stock::booksOf($one) === [])) {
            return self::nothingYet($ask, 'supply', $coverage);
        }

        $counts = $this->stock->of($ask->companies, $books);
        $untold = SupplyCoverage::untold($coverage, $ask->companies, 'supplies', 'freights', 'stock');
        // Without knowing how fast anything goes, and by a count that is old, nobody can say that nothing runs out.
        $unsure = [...$untold, ...(Pace::of($ask->companies, $books) === [] ? ['orders'] : [])];
        $isOld = array_any($counts, static fn (Lying $one): bool => $one->isOld() && $one->isSold());

        return Building::for($ask)
            ->block('glance', self::say('overview.glance'), static fn (): Figures => self::glance($orders, $way, $lots, $out, $unsure))
            ->block('look', self::say('overview.look'), static fn (): ?Sentences => self::look($orders, $way, $lots, $out, $unsure, $isOld))
            ->block('late', self::say('overview.late'), static fn (): ?Table => self::late($ask, $orders))
            ->block('way', self::say('overview.way'), static fn (): ?Table => self::onTheWay($ask, $way))
            ->block('out', self::say('overview.out'), static fn (): ?Table => self::runsOut($ask, $out))
            ->answer(SupplyCoverage::withCounts($coverage, $counts), [...self::ofTheCounts($counts, $counts), ...($buys && $books ? [] : [self::say('without_books')])], self::say('overview.method', ['days' => RunningOut::SOON]));
    }

    /**
     * @param  list<Purchase>  $orders
     * @param  list<Consignment>  $way
     * @param  list<array<string, mixed>>  $lots
     * @param  list<array<string, mixed>>  $out
     * @param  list<string>  $untold  of what nobody tells anything
     */
    private static function glance(array $orders, array $way, array $lots, array $out, array $untold): Figures
    {
        $stage = static fn (string $of): int => count(array_filter($way, static fn (Consignment $one): bool => $one->stage() === $of));
        $lot = static fn (string $of): int => count(array_filter($lots, static fn (array $one): bool => $one['state'] === $of));
        $late = count(self::lateOnes($orders));
        // Nothing found where nobody tells anything is no nought.
        $known = static fn (int $n, string ...$of): Metric => $n === 0 && array_intersect($of, $untold) !== [] ? Metric::unavailable(Unavailable::DATA_NOT_AVAILABLE) : Metric::ok($n);
        $tile = static fn (string $key, int $n, ?bool $better, ?string $link, string ...$of): Tile => new Tile($key, self::say('overview.'.$key), $known($n, ...$of), isMoreBetter: $better, link: $link, says: self::say('overview.'.$key.'_how'));

        return new Figures('glance', self::say('overview.glance'), [
            $tile('ordered', count($orders), null, self::way('buying'), 'supplies'), new Tile('late', self::say('overview.late_tile'), $known($late, 'supplies'), isMoreBetter: false, says: self::say('overview.late_how_tile')), $tile('on_the_way', $stage('on_the_way'), null, self::way('consignments', ['state' => 'on_the_way']), 'freights'),
            $tile('in_customs', $stage('in_customs'), null, self::way('consignments', ['state' => 'in_customs']), 'freights'), $tile('runs_out', count($out), false, null, 'stock', 'orders'), $tile('left_over', $lot(LotOutlook::LEFT_OVER), false, self::way('lots', ['state' => LotOutlook::LEFT_OVER]), 'stock'),
        ]);
    }

    /** @param  list<Purchase>  $orders  @return list<Purchase> */
    private static function lateOnes(array $orders): array
    {
        $today = BusinessTime::today()->toDateString();

        return array_values(array_filter($orders, static fn (Purchase $one): bool => $one->cameInTime($today) === false));
    }

    /**
     * @param  list<Purchase>  $orders
     * @param  list<Consignment>  $way
     * @param  list<array<string, mixed>>  $lots
     * @param  list<array<string, mixed>>  $out
     * @param  list<string>  $untold  of what nobody tells anything
     * @param  bool  $isOld  a store was not counted for long
     */
    private static function look(array $orders, array $way, array $lots, array $out, array $untold, bool $isOld): ?Sentences
    {
        $today = BusinessTime::today()->toDateString();
        $these = [];

        foreach (array_slice(array_filter($out, static fn (array $one): bool => $one['is_too_late'] !== false), 0, 4) as $one) {
            $how = $one['next_on'] === null ? (BigDecimal::of($one['coming'])->isPositive() ? 'no_day' : 'nothing') : 'before';
            $these[] = self::sentence(self::say(($one['days'] === 0 ? 'overview.say.gone_' : 'overview.say.out_').$how, ['name' => self::called($one), 'day' => $one['gone_on'], 'days' => $one['days'], 'on' => (string) $one['next_on'], 'n' => self::plain($one['coming'])]), Block::ACT, '/reorder');
        }

        foreach (array_slice(self::lateOnes($orders), 0, 4) as $one) {
            $these[] = self::sentence(self::say('overview.say.late', ['number' => $one->number, 'name' => $one->supplierName, 'day' => (string) $one->promisedOn, 'n' => self::daysSince((string) $one->promisedOn)]), Block::WATCH, $one->link);
        }

        foreach (array_filter($way, static fn (Consignment $one): bool => $one->told['expected_in'] !== null && $one->told['expected_in'] < $today && in_array($one->stage(), ['planned', 'on_the_way'], true)) as $one) {
            $these[] = self::sentence(self::say('overview.say.freight_late', ['name' => $one->key, 'day' => $one->told['expected_in'], 'n' => self::daysSince($one->told['expected_in'])]), Block::WATCH, self::way('consignments', ['search' => $one->key]));
        }

        foreach (array_filter($way, static fn (Consignment $one): bool => $one->stage() === 'in_customs' && $one->told['arrived_on'] !== null && self::daysSince($one->told['arrived_on']) >= 5) as $one) {
            $these[] = self::sentence(self::say('overview.say.in_customs', ['name' => $one->key, 'n' => self::daysSince($one->told['arrived_on'])]), Block::WATCH, self::way('consignments', ['search' => $one->key]));
        }

        foreach ([LotOutlook::EXPIRED => 'overview.say.expired', LotOutlook::HELD => 'overview.say.held', LotOutlook::LEFT_OVER => 'overview.say.left_over'] as $state => $said) {
            $n = count(array_filter($lots, static fn (array $one): bool => $one['state'] === $state));

            if ($n > 0) {
                $these[] = self::sentence(self::say($said, ['n' => $n]), $state === LotOutlook::LEFT_OVER ? Block::WATCH : Block::ACT, self::way('lots', ['state' => $state]));
            }
        }

        if ($these === []) {
            $named = static fn (string $locale, string $and): string => implode($and, array_map(static fn (string $one): string => mb_strtolower(self::say('datasets.'.$one)->in($locale)), $untold));
            $these[] = match (true) {
                $untold !== [] => self::sentence(self::say('overview.say.nothing_told', ['what' => ['en' => $named('en', ', '), 'ar' => $named('ar', '، ')]]), Block::UNKNOWN),
                $isOld => self::sentence(self::say('overview.say.nothing_new'), Block::UNKNOWN), default => self::sentence(self::say('overview.say.nothing'), Block::GOOD),
            };
        }

        return self::sentences('look', self::say('overview.look'), array_slice($these, 0, 12));
    }

    /** @param  array<string, mixed>  $one  what runs out, with a word where the last count does not have it any more */
    private static function called(array $one): Said
    {
        return $one['is_counted'] ? self::told($one['name']) : self::say('overview.not_counted', ['name' => $one['name'], 'day' => $one['counted_on']]);
    }

    private static function daysSince(string $day): int
    {
        return (int) CarbonImmutable::parse($day)->diffInDays(CarbonImmutable::parse(BusinessTime::today()->toDateString()));
    }

    /** @param  list<Purchase>  $orders */
    private static function late(Ask $ask, array $orders): ?Table
    {
        $these = self::lateOnes($orders);
        usort($these, static fn (Purchase $one, Purchase $other): int => $one->promisedOn <=> $other->promisedOn);

        return $these === [] ? null : self::paged($ask, 'late', self::say('overview.late'), self::columns(['number' => Column::WORDS.'!', 'supplier' => Column::WORDS.'!', 'promised_on' => Column::DAY, 'days_late' => Column::FIGURE.'!', 'ordered' => Column::FIGURE, 'came' => Column::FIGURE]),
            array_map(static fn (Purchase $one): array => self::row('order-'.md5($one->origin.$one->key), [
                'number' => self::told($one->number), 'supplier' => self::told($one->supplierName), 'promised_on' => $one->promisedOn, 'days_late' => self::days(self::daysSince((string) $one->promisedOn)), 'ordered' => self::pieces($one->pieces('ordered')), 'came' => self::pieces($one->pieces('received')),
            ], $one->link), $these), self::say('overview.late_how'));
    }

    /** @param  list<Consignment>  $way */
    private static function onTheWay(Ask $ask, array $way): ?Table
    {
        return $way === [] ? null : self::paged($ask, 'way', self::say('overview.way'), self::columns(['name' => Column::WORDS.'!', 'stage' => Column::STATE.'!', 'mode' => Column::WORDS, 'from_to' => Column::WORDS, 'left_on' => Column::DAY, 'expected_in' => Column::DAY.'!', 'arrived_on' => Column::DAY, 'pieces' => Column::FIGURE]),
            array_map(static fn (Consignment $one): array => self::row('way-'.$one->source.'-'.md5($one->key), [
                'name' => self::told($one->key), 'stage' => Column::state(self::say('stages.'.$one->stage())), 'mode' => self::word((string) ($one->told['mode'] ?? 'unknown')), 'from_to' => self::told(($one->told['origin'] ?? '-').' / '.($one->told['destination'] ?? '-')),
                'left_on' => $one->told['left_on'], 'expected_in' => $one->told['expected_in'], 'arrived_on' => $one->told['arrived_on'], 'pieces' => self::pieces(array_reduce($one->lines, static fn (BigDecimal $sum, array $line): BigDecimal => $sum->plus((string) $line['quantity']), BigDecimal::zero())),
            ], self::way('consignments', ['search' => $one->key])), $way));
    }

    /** @param  list<array<string, mixed>>  $out */
    private static function runsOut(Ask $ask, array $out): ?Table
    {
        return $out === [] ? null : self::paged($ask, 'out', self::say('overview.out'), self::columns(['name' => Column::WORDS.'!', 'gone_on' => Column::DAY.'!', 'days_left' => Column::FIGURE, 'free' => Column::FIGURE, 'a_day' => Column::FIGURE, 'coming' => Column::FIGURE, 'next_on' => Column::DAY]),
            array_map(static fn (array $one): array => self::row('out-'.md5($one['company'].$one['article']), [
                'name' => self::called($one), 'gone_on' => $one['gone_on'], 'days_left' => self::days($one['days'])->doubted(self::say('at_this_pace')->in('en'), self::say('at_this_pace')->in('ar')), 'free' => self::pieces($one['free']),
                'a_day' => self::pieces((string) BigDecimal::of($one['a_day'])->toScale(2, RoundingMode::HalfUp)), 'coming' => self::pieces($one['coming']), 'next_on' => $one['next_on'],
            ], null, $one['is_too_late'] === true ? Block::ACT : null), $out), self::say('overview.out_how'));
    }
}
