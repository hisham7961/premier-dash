<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Supply\Views;

use App\Domain\Access\Permissions as P;
use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Enterprise\Supply\Consignment;
use App\Domain\Enterprise\Supply\Consignments;
use App\Domain\Enterprise\Supply\Rates;
use App\Domain\Enterprise\Supply\SupplyCoverage;
use App\Domain\Enterprise\Views\Answer;
use App\Domain\Enterprise\Views\Ask;
use App\Domain\Enterprise\Views\Asked\OffersItsOwn;
use App\Domain\Enterprise\Views\Blocks\Bars;
use App\Domain\Enterprise\Views\Blocks\Block;
use App\Domain\Enterprise\Views\Blocks\Column;
use App\Domain\Enterprise\Views\Blocks\Figures;
use App\Domain\Enterprise\Views\Blocks\Sentences;
use App\Domain\Enterprise\Views\Blocks\Table;
use App\Domain\Enterprise\Views\Blocks\Tile;
use App\Domain\Enterprise\Views\Blocks\Timeline;
use App\Domain\Enterprise\Views\Building;
use App\Domain\Enterprise\Views\Filter;
use App\Domain\Enterprise\Views\Unit;
use App\Domain\Enterprise\Views\View;
use App\Domain\Enterprise\Views\ViewDefinition;
use App\Domain\Legal\RecordPage;
use App\Domain\Legal\Rules\RulesInForce;
use App\Domain\Legal\Tax\RatesInForce;
use App\Domain\Legal\Tax\TaxType;
use App\Domain\Money\Money;
use App\Domain\Strategy\Said;
use App\Models\LegalEntity;
use App\Models\LegalRuleVersion;
use App\Models\User;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Closure;

/** Consignments from abroad: where each stands, how long each part of its way took, and what it cost by kind, route and carrier. */
final readonly class ConsignmentsView implements OffersItsOwn, View
{
    use OfSupply;

    public const KEY = 'supply.consignments';

    private const STAGES = ['planned', 'on_the_way', 'in_customs', 'cleared', 'received', 'cancelled', 'unknown'];

    /** Each part of the way, from which day to which. */
    private const PARTS = ['to_leave' => ['booked_on', 'left_on'], 'at_sea' => ['left_on', 'arrived_on'], 'customs' => ['arrived_on', 'cleared_on'], 'to_store' => ['cleared_on', 'received_on'], 'whole_way' => ['booked_on', 'received_on']];

    private const MILESTONES = ['booked_on', 'expected_out', 'left_on', 'expected_in', 'arrived_on', 'cleared_on', 'received_on'];

    public function __construct(private Consignments $consignments, private SupplyCoverage $coverage, private Rates $rates, private RulesInForce $rules) {}

    public function definition(): ViewDefinition
    {
        return new ViewDefinition(self::KEY, 'supply', self::say('consignments.title'), self::say('consignments.about'), [P::ENTERPRISE_VIEW_SUPPLY], ['D06.03', 'D06.04'], ['freights'], [Filter::STATE, Filter::SEARCH]);
    }

    public function choices(User $reader, array $companies): array
    {
        return [Filter::STATE => array_map(static fn (string $one): array => ['value' => $one, 'title' => self::say('stages.'.$one)], self::STAGES)];
    }

    public function answer(Ask $ask): Answer
    {
        $coverage = $this->coverage->of($ask->companies, ['freights']);

        if (! SupplyCoverage::tellsAny($ask->companies, 'freights')) {
            return self::nothingYet($ask, 'freights', $coverage);
        }

        $all = $this->consignments->of($ask->companies, $ask->currency, self::booked($ask));
        $stage = $ask->only(Filter::STATE);
        $some = array_values(array_filter($this->consignments->once($all, $ask->currency), static fn (Consignment $one): bool => $stage === null || $one->stage() === $stage));
        $counted = Consignments::counted($some);
        $only = count($some) === 1 ? $some[0] : null;
        $currency = $ask->currency ?? $this->rates->ownOf($ask->companies[0]);
        // What was paid on the way beside its share of the goods gives away what the supplier was paid.
        $sees = $ask->has(P::PURCHASES_VIEW_SUPPLIER_PRICING) || $ask->has(P::INVENTORY_VIEW_VALUATION);

        return Building::for($ask)
            ->block('glance', self::say('consignments.glance'), static fn (): Figures => self::glance($counted, $currency, $sees))
            ->block('look', self::say('consignments.look'), static fn (): ?Sentences => self::look($some))
            ->block('milestones', self::say('consignments.milestones'), static fn (): ?Timeline => $only === null ? null : self::milestones($only))
            ->block('consignments', self::say('consignments.consignments'), static fn (): ?Table => self::table($ask, $some, $sees))
            ->block('parts', self::say('consignments.parts'), static fn (): ?Table => self::parts($counted))
            ->block('routes', self::say('consignments.routes'), static fn (): ?Table => self::by($ask, 'routes', $counted, static fn (Consignment $one): string => ($one->told['mode'] ?? 'unknown').'|'.(self::fromTo($one) ?? '?'), $currency, $sees))
            ->block('carriers', self::say('consignments.carriers'), static fn (): ?Table => self::by($ask, 'carriers', $counted, static fn (Consignment $one): string => ($one->told['mode'] ?? 'unknown').'|'.($one->told['carrier'] ?? '?'), $currency, $sees))
            ->block('costs', self::say('consignments.costs'), static fn (): ?Bars => $sees ? self::costs($counted, $currency) : null)
            ->block('customs', self::say('consignments.customs'), fn (): Sentences => $this->customs($ask, $counted), P::LEGAL_VIEW)
            ->answer($coverage, [...(count($all) === Consignments::MOST ? [self::say('landed.too_many', ['n' => Consignments::MOST])] : []), ...($sees ? [] : [self::say('without_prices')])], self::say('consignments.method'));
    }

    /** Those booked, on their way or received in these days. */
    private static function booked(Ask $ask): Closure
    {
        return static function (object $rows) use ($ask): void {
            $search = $ask->only(Filter::SEARCH);
            $like = '%'.addcslashes((string) $search, '\\%_').'%';
            $search !== null
                ? $rows->where(static fn (object $any): object => $any->where('f.key', 'ilike', $like)->orWhere('f.carrier', 'ilike', $like)->orWhere('f.origin', 'ilike', $like)->orWhere('f.destination', 'ilike', $like))
                : $rows->where('f.booked_on', '<=', $ask->days->endDate())->where(static fn (object $any): object => $any->where('f.booked_on', '>=', $ask->days->startDate())->orWhere('f.received_on', '>=', $ask->days->startDate())
                    ->orWhere(static fn (object $open): object => $open->whereNull('f.received_on')->whereNotIn('f.state', ['received', 'cancelled'])));
        };
    }

    private static function between(Consignment $one, string $from, string $to): ?int
    {
        [$from, $to] = [$one->told[$from], $one->told[$to]];

        return $from === null || $to === null || $to < $from ? null : (int) CarbonImmutable::parse($from)->diffInDays(CarbonImmutable::parse($to));
    }

    /** @param  list<?int>  $days  the middle one, and never one that was made up between two */
    private static function middle(array $days): ?int
    {
        $days = array_values(array_filter($days, static fn (?int $one): bool => $one !== null));
        sort($days);

        return $days === [] ? null : $days[intdiv(count($days) - 1, 2)];
    }

    /** @param  list<Consignment>  $some  @return array{0: int, 1: int} here by the day it was expected, of those that say both days */
    private static function inTime(array $some): array
    {
        $both = array_filter($some, static fn (Consignment $one): bool => $one->told['expected_in'] !== null && $one->told['arrived_on'] !== null);

        return [count(array_filter($both, static fn (Consignment $one): bool => $one->told['arrived_on'] <= $one->told['expected_in'])), count($both)];
    }

    private static function share(int $of, int $all): Metric
    {
        return $all === 0 ? Metric::unavailable(Unavailable::NO_ACTIVITY) : Unit::on(Metric::ok(BigDecimal::of($of * 100)->dividedBy($all, 1, RoundingMode::HalfUp)), Unit::PERCENT);
    }

    /** @param  list<Consignment>  $some */
    private static function glance(array $some, string $currency, bool $sees): Figures
    {
        $stage = static fn (string $of): int => count(array_filter($some, static fn (Consignment $one): bool => $one->stage() === $of));
        [$good, $both] = self::inTime($some);
        $costs = array_map(static fn (Consignment $one): Metric => $one->cost->added, $some);

        return new Figures('glance', self::say('consignments.glance'), [
            new Tile('on_the_way', self::say('overview.on_the_way'), Metric::ok($stage('on_the_way')), link: self::way('consignments', ['state' => 'on_the_way'])), new Tile('in_customs', self::say('overview.in_customs'), Metric::ok($stage('in_customs')), link: self::way('consignments', ['state' => 'in_customs'])),
            new Tile('whole_way', self::say('consignments.whole_way'), self::days(self::middle(array_map(static fn (Consignment $one): ?int => self::between($one, 'booked_on', 'received_on'), $some))), isMoreBetter: false, says: self::say('consignments.whole_way_how')),
            new Tile('in_time', self::say('consignments.in_time'), self::share($good, $both), says: self::say('consignments.in_time_how', ['n' => $both])), ...($sees ? [new Tile('added', self::say('landed.added'), self::sum($costs, $currency), isMoreBetter: false, link: self::way('landed'))] : []),
        ]);
    }

    /** @param  list<Consignment>  $some */
    private static function look(array $some): ?Sentences
    {
        $today = BusinessTime::today()->toDateString();
        $since = static fn (string $day): int => (int) CarbonImmutable::parse($day)->diffInDays(CarbonImmutable::parse($today));
        $usual = self::middle(array_map(static fn (Consignment $one): ?int => self::between($one, 'arrived_on', 'cleared_on'), $some));
        $these = [];

        foreach ($some as $one) {
            $link = self::way('consignments', ['search' => $one->key]);
            [$expected, $arrived] = [$one->told['expected_in'], $one->told['arrived_on']];

            if (in_array($one->stage(), ['planned', 'on_the_way'], true) && $expected !== null && $expected < $today) {
                $these[] = self::sentence(self::say('overview.say.freight_late', ['name' => $one->key, 'day' => $expected, 'n' => $since($expected)]), Block::WATCH, $link);
            }

            if ($one->stage() === 'in_customs' && $arrived !== null && $since($arrived) > max(4, (int) $usual)) {
                $these[] = self::sentence($usual === null ? self::say('overview.say.in_customs', ['name' => $one->key, 'n' => $since($arrived)]) : self::say('consignments.longer', ['name' => $one->key, 'n' => $since($arrived), 'usual' => $usual]), Block::ACT, $link);
            }

            if ($one->stage() === 'on_the_way' && $expected === null) {
                $these[] = self::sentence(self::say('consignments.no_day', ['name' => $one->key]), Block::UNKNOWN, $link);
            }
        }

        return self::sentences('look', self::say('consignments.look'), array_slice($these, 0, 12));
    }

    private static function milestones(Consignment $one): Timeline
    {
        $today = BusinessTime::today()->toDateString();
        $entries = [];

        foreach (self::MILESTONES as $key) {
            $day = $one->told[$key];

            if ($day !== null && ! ($key === 'expected_out' && $one->told['left_on'] !== null)) {
                $isLate = $key === 'expected_in' && ($one->told['arrived_on'] ?? $today) > $day;
                $entries[] = ['at' => $day, 'title' => self::say('consignments.days.'.$key), 'says' => $isLate ? self::say('consignments.was_late', ['n' => (int) CarbonImmutable::parse($day)->diffInDays(CarbonImmutable::parse($one->told['arrived_on'] ?? $today))]) : null,
                    'tone' => $isLate ? Block::WATCH : null, 'source' => self::told($one->sourceName), 'link' => null];
            }
        }

        usort($entries, static fn (array $a, array $b): int => $a['at'] <=> $b['at']);

        return new Timeline('milestones', self::say('consignments.milestones'), $entries, says: self::say('consignments.milestones_how', ['name' => $one->key]));
    }

    /** @param  list<Consignment>  $some */
    private static function table(Ask $ask, array $some, bool $sees): ?Table
    {
        return $some === [] ? null : self::paged($ask, 'consignments', self::say('consignments.consignments'), self::columns(['name' => Column::WORDS.'!', 'stage' => Column::STATE.'!', 'mode' => Column::WORDS, 'from_to' => Column::WORDS, 'carrier' => Column::WORDS, 'day' => Column::DAY, 'expected_in' => Column::DAY, 'arrived_on' => Column::DAY.'!', 'whole_way' => Column::FIGURE, ...($sees ? ['added' => Column::FIGURE] : [])]),
            array_map(static fn (Consignment $one): array => self::row('consignment-'.$one->source.'-'.md5($one->key), [
                'name' => self::told($one->key), 'stage' => Column::state(self::say('stages.'.$one->stage())), 'mode' => self::word((string) ($one->told['mode'] ?? 'unknown')), 'from_to' => self::toldOrNot(self::fromTo($one)), 'carrier' => self::toldOrNot($one->told['carrier'] ?? null),
                'day' => $one->told['booked_on'], 'expected_in' => $one->told['expected_in'], 'arrived_on' => $one->told['arrived_on'], 'whole_way' => self::days(self::between($one, 'booked_on', 'received_on')), ...($sees ? ['added' => $one->cost->added] : []),
            ], self::way('consignments', ['search' => $one->key])), $some));
    }

    /** @param  list<Consignment>  $some */
    private static function parts(array $some): ?Table
    {
        $rows = [];

        foreach (self::PARTS as $key => [$from, $to]) {
            $days = array_values(array_filter(array_map(static fn (Consignment $one): ?int => self::between($one, $from, $to), $some), static fn (?int $one): bool => $one !== null));
            $rows[] = $days === [] ? null : self::row($key, ['part' => self::say('consignments.part.'.$key), 'median' => self::days(self::middle($days)), 'shortest' => self::days(min($days)), 'longest' => self::days(max($days)), 'cases' => Metric::ok(count($days))]);
        }

        $rows = array_values(array_filter($rows));

        return $rows === [] ? null : new Table('parts', self::say('consignments.parts'), self::columns(['part' => Column::WORDS.'!', 'median' => Column::FIGURE.'!', 'shortest' => Column::FIGURE, 'longest' => Column::FIGURE, 'cases' => Column::FIGURE]), $rows, 1, 1, count($rows), says: self::say('consignments.parts_how'));
    }

    /**
     * @param  list<Consignment>  $some
     * @param  Closure(Consignment): string  $by  `<mode>|<name>`: a way by air is never laid beside one by sea
     */
    /** Both ends, or the one somebody told. */
    private static function fromTo(Consignment $one): ?string
    {
        $ends = [$one->told['origin'] ?? null, $one->told['destination'] ?? null];

        return array_filter($ends) === [] ? null : ($ends[0] ?? '?').' / '.($ends[1] ?? '?');
    }

    /** What the consignment says it weighs, else its articles together where every one of them says it. */
    private static function kilos(Consignment $one): BigDecimal
    {
        if (isset($one->told['weight_kg'])) {
            return BigDecimal::of((string) $one->told['weight_kg']);
        }

        $of = array_map(static fn (array $line): ?string => $line['weight_kg'] === null ? null : (string) $line['weight_kg'], $one->lines);

        return in_array(null, $of, true) ? BigDecimal::zero() : array_reduce($of, static fn (BigDecimal $sum, string $kilos): BigDecimal => $sum->plus($kilos), BigDecimal::zero());
    }

    private static function toldOrNot(?string $name): Said
    {
        return $name === null ? self::say('consignments.not_named') : self::told($name);
    }

    private static function by(Ask $ask, string $key, array $some, Closure $by, string $currency, bool $sees): ?Table
    {
        $groups = [];

        foreach ($some as $one) {
            $groups[$by($one)][] = $one;
        }

        uasort($groups, static fn (array $one, array $other): int => count($other) <=> count($one));
        $rows = [];

        foreach ($groups as $name => $its) {
            [$mode, $title] = explode('|', (string) $name, 2);
            [$good, $both] = self::inTime($its);
            // A freight by the kilo only over those that say both the weight and the bill.
            $weighed = array_values(array_filter($its, static fn (Consignment $one): bool => self::kilos($one)->isPositive() && self::freight($one) !== null));
            $kilos = array_reduce($weighed, static fn (BigDecimal $sum, Consignment $one): BigDecimal => $sum->plus(self::kilos($one)), BigDecimal::zero());
            $freight = $weighed === [] ? null : self::sum(array_map(static fn (Consignment $one): Metric => Metric::ok(self::freight($one) ?? Money::zero($currency)), $weighed), $currency);
            $rows[] = self::row($key.'-'.md5((string) $name), [
                'name' => $title === '?' ? self::say('consignments.not_named') : self::told($title), 'mode' => self::word($mode), 'consignments' => Metric::ok(count($its)), 'at_sea' => self::days(self::middle(array_map(static fn (Consignment $one): ?int => self::between($one, 'left_on', 'arrived_on'), $its))),
                'customs' => self::days(self::middle(array_map(static fn (Consignment $one): ?int => self::between($one, 'arrived_on', 'cleared_on'), $its))), 'in_time' => self::share($good, $both),
                ...($sees ? ['a_kilo' => $freight?->money() === null ? null : Metric::ok($freight->money()->dividedBy($kilos)), 'share' => Unit::on(Consignments::share($its, $currency), Unit::PERCENT)] : []),
            ]);
        }

        return $rows === [] ? null : self::paged($ask, $key, self::say('consignments.'.$key), self::columns(['name' => Column::WORDS.'!', 'mode' => Column::WORDS, 'consignments' => Column::FIGURE.'!', 'at_sea' => Column::FIGURE.'!', 'customs' => Column::FIGURE, 'in_time' => Column::FIGURE, ...($sees ? ['a_kilo' => Column::FIGURE, 'share' => Column::FIGURE] : [])]), $rows, self::say('consignments.by_how'));
    }

    private static function freight(Consignment $one): ?Money
    {
        $bills = array_filter(array_map(static fn (string $key): ?Money => $one->costs[$key]['kind'] === 'freight' ? $one->cost->bills[$key] ?? null : null, array_keys($one->costs)));

        return $bills === [] ? null : array_reduce(array_slice($bills, 1), static fn (Money $sum, Money $bill): Money => $sum->plus($bill), array_values($bills)[0]);
    }

    /** @param  list<Consignment>  $some */
    private static function costs(array $some, string $currency): ?Bars
    {
        $by = [];

        foreach ($some as $one) {
            foreach ($one->costs as $key => $cost) {
                if (isset($one->cost->bills[$key]) && $one->cost->bills[$key]->currency === $currency) {
                    $by[$cost['kind']] = isset($by[$cost['kind']]) ? $by[$cost['kind']]->plus($one->cost->bills[$key]) : $one->cost->bills[$key];
                }
            }
        }

        uasort($by, static fn (Money $one, Money $other): int => BigDecimal::of($other->toDecimalString())->compareTo($one->toDecimalString()));

        return $by === [] ? null : new Bars('costs', self::say('consignments.costs'), self::say('columns.added'), array_map(static fn (string $kind, Money $of): array => ['key' => $kind, 'title' => self::say('costs.'.$kind), 'value' => Metric::ok($of), 'beside' => null, 'link' => null], array_keys($by), $by), says: self::say('consignments.costs_how'));
    }

    /**
     * What the approved rules of the country say of customs today, beside what was billed. A rate that nobody approved is
     * none, and is never worked out from what was billed before.
     *
     * @param  list<Consignment>  $some
     */
    private function customs(Ask $ask, array $some): Sentences
    {
        $today = BusinessTime::today()->toDateString();
        $these = [];

        foreach ($ask->companies as $company) {
            $entity = LegalEntity::query()->findOrFail($company);
            $rates = RatesInForce::over($this->rules, $entity, TaxType::CUSTOMS, $today, $today);

            foreach (array_slice($rates->listed(), 0, 6) as $rate) {
                $these[] = self::sentence(self::say('consignments.law.rate', ['title' => ['en' => $rate['title'], 'ar' => $rate['title_ar']], 'rate' => self::plain($rate['rate']), 'company' => $entity->name]), null, RecordPage::PAGES[LegalRuleVersion::class].$rate['rule_version_id']);
            }

            if ($rates->ambiguous() !== []) {
                $these[] = self::sentence(self::say('consignments.law.two_answers', ['company' => $entity->name]), Block::WATCH, '/legal/rules');
            } elseif ($rates->listed() === []) {
                $these[] = self::sentence(self::say('consignments.law.none', ['company' => $entity->name]), Block::UNKNOWN, '/legal/rules');
            }
        }

        $billed = array_values(array_filter($some, static fn (Consignment $one): bool => array_any(array_column($one->costs, 'kind'), static fn (string $kind): bool => $kind === 'duty')));
        $silent = count(array_filter($some, static fn (Consignment $one): bool => in_array($one->stage(), ['cleared', 'received'], true) && $one->told['declaration'] === null));
        $these[] = self::sentence(self::say('consignments.law.billed', ['n' => count($billed), 'of' => count($some)]), null, self::way('landed'));

        if ($silent > 0) {
            $these[] = self::sentence(self::say('consignments.law.no_paper', ['n' => $silent]), Block::WATCH);
        }

        return new Sentences('customs', self::say('consignments.customs'), $these, self::say('consignments.law.how'));
    }
}
