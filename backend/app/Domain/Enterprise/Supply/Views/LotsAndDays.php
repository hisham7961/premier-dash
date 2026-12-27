<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Supply\Views;

use App\Domain\Access\Permissions as P;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Enterprise\Supply\Lots;
use App\Domain\Enterprise\Supply\Lying;
use App\Domain\Enterprise\Supply\Pace;
use App\Domain\Enterprise\Supply\Rates;
use App\Domain\Enterprise\Supply\Stock;
use App\Domain\Enterprise\Supply\SupplyCoverage;
use App\Domain\Enterprise\Views\Answer;
use App\Domain\Enterprise\Views\Ask;
use App\Domain\Enterprise\Views\Asked\OffersItsOwn;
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
use App\Domain\Enterprise\Views\View;
use App\Domain\Enterprise\Views\ViewDefinition;
use App\Domain\Intelligence\Supply\LotOutlook;
use App\Domain\Strategy\Said;
use App\Models\User;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/** Which lots end when, what of them will not be sold in time, which one is to be taken first, and where one of them went. */
final readonly class LotsAndDays implements OffersItsOwn, View
{
    use OfSupply;

    public const KEY = 'supply.lots';

    private const STATES = [LotOutlook::EXPIRED, LotOutlook::HELD, LotOutlook::LEFT_OVER, LotOutlook::SOON, LotOutlook::NO_DAY, LotOutlook::NO_PACE, LotOutlook::FINE];

    private const TONES = [LotOutlook::EXPIRED => Block::ACT, LotOutlook::HELD => Block::ACT, LotOutlook::LEFT_OVER => Block::WATCH, LotOutlook::SOON => Block::WATCH, LotOutlook::NO_DAY => Block::UNKNOWN, LotOutlook::NO_PACE => Block::UNKNOWN, LotOutlook::FINE => Block::GOOD];

    /** Days a lot is told as ending within, each step after the one before it. */
    private const STEPS = [30, 60, 90, 180];

    public function __construct(private Lots $lots, private Stock $stock, private SupplyCoverage $coverage, private Rates $rates) {}

    public function definition(): ViewDefinition
    {
        return new ViewDefinition(self::KEY, 'supply', self::say('lots.title'), self::say('lots.about'), [P::ENTERPRISE_VIEW_SUPPLY], ['D06.08', 'S9.1.2'], ['stock', 'orders', 'defects', 'odoo:stock'], [Filter::PLACE, Filter::STATE, Filter::SEARCH], isOfDays: false);
    }

    public function choices(User $reader, array $companies): array
    {
        $places = [];

        foreach ($this->stock->of($companies, $reader->hasPermission(P::INVENTORY_VIEW)) as $one) {
            $places[$one->store] = ['value' => $one->store, 'title' => $one->storeName];
        }

        return [Filter::PLACE => array_values($places), Filter::STATE => array_map(static fn (string $one): array => ['value' => $one, 'title' => self::say('lots.states.'.$one)], self::STATES)];
    }

    public function answer(Ask $ask): Answer
    {
        $withBooks = $ask->has(P::INVENTORY_VIEW);
        $all = $this->lots->of($ask->companies, $withBooks);
        $coverage = $this->coverage->of($ask->companies, ['stock'], $withBooks);

        if ($all === []) {
            return self::nothingYet($ask, 'lots', $coverage);
        }

        $some = array_values(array_filter($all, static fn (array $one): bool => self::isAsked($ask, $one)));
        $lot = $ask->only(Filter::SEARCH) === null ? null : array_values(array_filter($some, static fn (array $one): bool => mb_strtolower((string) $one['lying']->lot) === mb_strtolower((string) $ask->only(Filter::SEARCH))));

        $page = Building::for($ask)
            ->block('glance', self::say('lots.glance'), fn (): Figures => $this->glance($ask, $some))
            ->block('look', self::say('lots.look'), static fn (): ?Sentences => self::look($some))
            ->block('days', self::say('lots.days'), static fn (): Bars => self::whenTheyEnd($some))
            ->block('lots', self::say('lots.lots'), static fn (): Table => self::table($ask, $some));

        // Where one of them went, and what to do if it is bad, belongs to a lot that was named.
        if (($lot ?? []) !== []) {
            $page->block('went', self::say('lots.went'), fn (): ?Sentences => $this->went($lot), P::ENTERPRISE_VIEW_COMMERCE)->block('recall', self::say('lots.recall'), static fn (): ?Leads => self::recall($lot), P::LEGAL_VIEW, P::LEGAL_MANAGE_OBLIGATIONS);
        }

        return $page->answer(SupplyCoverage::withCounts($coverage, $this->stock->of($ask->companies, $withBooks)), self::gaps($some, $this->stock->of($ask->companies, $withBooks), $withBooks), self::say('lots.method', ['weeks' => intdiv(Pace::DAYS, 7)]));
    }

    /** @param  array{lying: Lying, outlook: LotOutlook, state: string, by: ?string}  $one */
    private static function isAsked(Ask $ask, array $one): bool
    {
        [$state, $place, $search] = [$ask->only(Filter::STATE), $ask->only(Filter::PLACE), mb_strtolower((string) $ask->only(Filter::SEARCH))];

        return ($state === null || $one['state'] === $state) && ($place === null || $one['lying']->store === $place)
            && ($search === '' || array_any([$one['lying']->lot, $one['lying']->name, $one['lying']->sku], static fn (?string $its): bool => str_contains(mb_strtolower((string) $its), $search)));
    }

    /** @param  list<array{lying: Lying, outlook: LotOutlook, state: string, by: ?string}>  $some */
    private function glance(Ask $ask, array $some): Figures
    {
        $in = static fn (string ...$states): array => array_values(array_filter($some, static fn (array $one): bool => in_array($one['state'], $states, true)));
        $count = static fn (string $key, array $these, ?string $state = null, ?bool $better = false): Tile => new Tile($key, self::say('lots.'.$key), Metric::ok(count($these)), isMoreBetter: $better, link: $state === null ? null : self::way('lots', ['state' => $state]), says: self::say('lots.'.$key.'_how'));
        $tiles = [
            $count('left_over', $in(LotOutlook::LEFT_OVER), LotOutlook::LEFT_OVER), $count('expired', $in(LotOutlook::EXPIRED), LotOutlook::EXPIRED), $count('soon', $in(LotOutlook::SOON), LotOutlook::SOON),
            $count('no_day', $in(LotOutlook::NO_DAY), LotOutlook::NO_DAY),
        ];

        if ($ask->has(P::INVENTORY_VIEW_VALUATION)) {
            $currency = $ask->currency ?? $this->rates->ownOf($ask->companies[0]);
            $tiles[] = new Tile('at_risk', self::say('lots.at_risk'), self::sum(array_map(fn (array $one): Metric => $this->worth($one['lying'], $one['outlook']->left, $currency), $in(LotOutlook::LEFT_OVER, LotOutlook::EXPIRED, LotOutlook::HELD)), $currency), isMoreBetter: false, says: self::say('lots.at_risk_how'));
        }

        $tiles[] = $count('all', $some, better: null);

        return new Figures('glance', self::say('lots.glance'), $tiles);
    }

    private function worth(Lying $one, Metric $pieces, string $currency): Metric
    {
        if (! $pieces->isAvailable()) {
            return $pieces;
        }

        $money = $this->rates->turned($one->company, $one->value, $one->currency, $currency, $one->on);

        return $money === null ? Metric::unavailable(Unavailable::VALUATION_NOT_AVAILABLE) : Metric::ok($money->multipliedBy((string) $pieces->decimal()))->asSureAs($pieces);
    }

    /** @param  list<array{lying: Lying, outlook: LotOutlook, state: string, by: ?string}>  $some */
    private static function look(array $some): ?Sentences
    {
        $these = [];

        foreach ($some as $one) {
            [$lying, $outlook] = [$one['lying'], $one['outlook']];
            $with = ['lot' => $lying->lot ?? '-', 'name' => $lying->name, 'store' => $lying->storeName, 'n' => self::plain($lying->onHand)];
            $link = $lying->lot === null ? null : self::way('lots', ['search' => $lying->lot]);
            $these[] = match ($one['state']) {
                LotOutlook::EXPIRED => self::sentence(self::say('lots.say.expired', [...$with, 'day' => (string) $lying->expiresOn]), Block::ACT, $link),
                LotOutlook::HELD => self::sentence(self::say('lots.say.held', $with), Block::ACT, $link),
                LotOutlook::LEFT_OVER => self::sentence(self::say('lots.say.left_over', [...$with, 'left' => self::plain(BigDecimal::of((string) $outlook->left->decimal())->toScale(0, RoundingMode::Up)), 'day' => (string) $lying->expiresOn, 'days' => (int) $outlook->daysLeft]), Block::WATCH, $link),
                default => null,
            };
        }

        $these = array_values(array_filter($these));

        // The one to take first, where more than one lies there and the days are known.
        $first = [];

        foreach ($some as $one) {
            if ($one['outlook']->turn !== null && $one['outlook']->daysLeft !== null && $one['state'] !== LotOutlook::HELD) {
                $first[$one['lying']->company.'|'.$one['lying']->article][$one['outlook']->turn] = $one;
            }
        }

        foreach (array_filter($first, static fn (array $its): bool => count($its) > 1 && isset($its[1]) && in_array($its[1]['state'], [LotOutlook::LEFT_OVER, LotOutlook::SOON], true)) as $its) {
            $these[] = self::sentence(self::say('lots.say.first', ['name' => $its[1]['lying']->name, 'lot' => $its[1]['lying']->lot ?? '-', 'store' => $its[1]['lying']->storeName, 'day' => (string) $its[1]['lying']->expiresOn]));
        }

        return self::sentences('look', self::say('lots.look'), array_slice($these, 0, 12), count($these) > 12 ? self::say('more_of_them', ['n' => count($these) - 12]) : null);
    }

    /** @param  list<array{lying: Lying, outlook: LotOutlook, state: string, by: ?string}>  $some */
    private static function whenTheyEnd(array $some): Bars
    {
        $steps = ['over' => 0, ...array_fill_keys(array_map(static fn (int $one): string => 'in_'.$one, self::STEPS), 0), 'later' => 0, 'unknown' => 0];

        foreach ($some as $one) {
            $left = $one['outlook']->daysLeft;
            $steps[match (true) {
                $left === null => 'unknown', $left < 0 => 'over', default => ($in = array_find(self::STEPS, static fn (int $step): bool => $left <= $step)) === null ? 'later' : 'in_'.$in
            }]++;
        }

        return new Bars('days', self::say('lots.days'), self::say('lots.all'), array_map(static fn (string $key, int $n): array => ['key' => $key, 'title' => self::say('lots.steps.'.$key), 'value' => Metric::ok($n), 'beside' => null, 'link' => null], array_keys($steps), $steps), says: self::say('lots.days_how'));
    }

    /** @param  list<array{lying: Lying, outlook: LotOutlook, state: string, by: ?string}>  $some */
    private static function table(Ask $ask, array $some): Table
    {
        return self::paged($ask, 'lots', self::say('lots.lots'), self::columns([
            'name' => Column::WORDS.'!', 'lot' => Column::WORDS, 'state' => Column::STATE.'!', 'ends_on' => Column::DAY.'!', 'days_left' => Column::FIGURE, 'on_hand' => Column::FIGURE, 'free' => Column::FIGURE, 'left_over' => Column::FIGURE, 'turn' => Column::FIGURE,
            'store' => Column::WORDS, 'counted_on' => Column::DAY,
        ]), array_map(static fn (array $one): array => self::row('lot-'.md5($one['lying']->store.$one['lying']->article.$one['lying']->lot.$one['lying']->expiresOn), [
            'name' => self::told($one['lying']->name), 'lot' => self::told($one['lying']->lot ?? '-'), 'state' => Column::state(self::say('lots.states.'.$one['state']), self::TONES[$one['state']]), 'ends_on' => $one['lying']->expiresOn,
            'days_left' => self::daysLeft($one['outlook']), 'on_hand' => self::pieces($one['lying']->onHand), 'free' => self::pieces($one['lying']->sellable()),
            // Nothing over its day and nothing under doubt has a turn or is told as sold.
            'left_over' => $one['state'] === LotOutlook::HELD ? null : $one['outlook']->left, 'turn' => $one['outlook']->turn === null || $one['state'] === LotOutlook::HELD ? null : Metric::ok($one['outlook']->turn), 'store' => self::told($one['lying']->storeName), 'counted_on' => $one['lying']->on,
        ], $one['lying']->lot === null ? null : self::way('lots', ['search' => $one['lying']->lot]), self::TONES[$one['state']] === Block::ACT ? Block::ACT : null), $some), self::say('lots.lots_how'));
    }

    private static function daysLeft(LotOutlook $of): Metric
    {
        return $of->daysLeft === null ? $of->left : self::days($of->daysLeft);
    }

    /** @param  list<array{lying: Lying, outlook: LotOutlook, state: string, by: ?string}>  $lots  with exactly the name that was searched */
    private function went(array $lots): ?Sentences
    {
        $these = [];

        foreach (array_slice($lots, 0, 5) as ['lying' => $one]) {
            $its = $this->lots->wentTo($one);

            if ($its === null) {
                $these[] = self::sentence(self::say($one->isOfTheBooks() ? 'lots.trace.books' : 'lots.trace.nothing', ['lot' => (string) $one->lot, 'name' => $one->name]), Block::UNKNOWN);

                continue;
            }

            $these[] = self::sentence(self::say('lots.trace.lay', ['lot' => (string) $one->lot, 'name' => $one->name, 'first' => $its['first'], 'last' => $its['last'], 'most' => self::plain($its['most']), 'now' => self::plain($its['now'])]));
            $these[] = self::sentence(self::say('lots.trace.'.($its['is_gone'] ? 'from_to' : 'from_on'), ['from' => $its['from'], 'to' => $its['to']]));

            if (! $its['is_begun']) {
                $these[] = self::sentence(self::say('lots.trace.not_begun', ['first' => $its['first']]), Block::UNKNOWN);
            }

            if ($one->thing === null) {
                $these[] = self::sentence(self::say('lots.trace.unlinked', ['name' => $one->name]), Block::UNKNOWN, '/enterprise/matches?kind=product');
            } else {
                $these[] = self::sentence(self::say('lots.trace.orders', ['n' => $its['orders'], 'pieces' => self::plain($its['pieces'])]), Block::WATCH);

                foreach (array_slice($its['countries'], 0, 6, true) as $country => $orders) {
                    $these[] = self::sentence(self::say($country === '' ? 'lots.trace.no_country' : 'lots.trace.country', ['country' => (string) $country, 'n' => $orders]));
                }

                if ($its['waited'] > 0) {
                    $these[] = self::sentence(self::say('lots.trace.waited', ['n' => $its['waited'], 'days' => Lots::WAITED, 'from' => $its['from']]), Block::UNKNOWN);
                }
            }

            if ($its['unlinked'] > 0) {
                $these[] = self::sentence(self::say('lots.trace.unlinked_lines', ['n' => $its['unlinked']]), Block::UNKNOWN, '/enterprise/matches?kind=product');
            }
        }

        return self::sentences('went', self::say('lots.went'), $these, self::say('lots.trace.how'));
    }

    /**
     * The case itself is opened where such cases are kept, with what is known here written into it. Nothing is recalled by it.
     *
     * @param  list<array{lying: Lying, outlook: LotOutlook, state: string, by: ?string}>  $lots
     */
    private static function recall(array $lots): ?Leads
    {
        $leads = [];

        foreach (array_slice($lots, 0, 5) as ['lying' => $one]) {
            $leads[$one->article] ??= $one->book === null
                ? ['key' => 'no_book', 'title' => self::say('lots.recall_no_book', ['name' => $one->name]), 'says' => self::say('lots.recall_no_book_how'), 'link' => '/enterprise/matches?kind=product']
                : ['key' => 'open-'.$one->book, 'title' => self::say('lots.recall_open', ['name' => $one->name, 'lot' => (string) $one->lot]), 'says' => self::say('lots.recall_how'), 'link' => '/legal/products/recalls?'.http_build_query(['new' => 1, 'entity' => $one->company, 'product' => $one->book, 'batch' => (string) $one->lot])];
        }

        return $leads === [] ? null : new Leads('recall', self::say('lots.recall'), array_values($leads));
    }

    /** @param  list<array{lying: Lying, outlook: LotOutlook, state: string, by: ?string}>  $some  @param  list<Lying>  $counts  @return list<Said> */
    private static function gaps(array $some, array $counts, bool $withBooks): array
    {
        $byCounts = array_any($some, static fn (array $one): bool => $one['by'] === 'counts');

        return array_values(array_filter([...self::ofTheCounts(array_column($some, 'lying'), $counts), $byCounts ? self::say('lots.by_counts') : null, $withBooks ? null : self::say('without_books')]));
    }
}
