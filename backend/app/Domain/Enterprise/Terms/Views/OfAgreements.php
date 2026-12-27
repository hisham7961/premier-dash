<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Terms\Views;

use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\CompanyContext;
use App\Domain\Access\EntityClock;
use App\Domain\Access\Permissions as P;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Enterprise\Supply\SupplyCoverage;
use App\Domain\Enterprise\Supply\Views\OfSupply;
use App\Domain\Enterprise\Terms\Agreed;
use App\Domain\Enterprise\Terms\Aside;
use App\Domain\Enterprise\Terms\Comparison;
use App\Domain\Enterprise\Terms\Reckoning;
use App\Domain\Enterprise\Terms\TermDates;
use App\Domain\Enterprise\Terms\Terms;
use App\Domain\Enterprise\Terms\WhatStandsOut;
use App\Domain\Enterprise\Terms\Worked;
use App\Domain\Enterprise\Trust\FigureNow;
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
use App\Domain\Fabric\Contracts\Span;
use App\Domain\Intelligence\Agreements\Bargain;
use App\Domain\Money\Money;
use App\Domain\Strategy\Said;
use App\Models\EnterpriseTerm;
use App\Models\LegalEntity;
use Carbon\CarbonImmutable;

/**
 * What was agreed with whom, what it came to and what happened beside it. The page of supply and the page of selling tell it
 * alike, each of its own terms. What was worked out and what was credited never stand in one column.
 */
trait OfAgreements
{
    use OfSupply;

    public function __construct(private readonly Reckoning $reckoning, private readonly WhatStandsOut $beside, private readonly TermDates $dates, private readonly SupplyCoverage $coverage, private readonly EntityClock $clock) {}

    public function answer(Ask $ask): Answer
    {
        $coverage = $this->coverage->of($ask->companies, self::RESTS_ON, self::OF_SUPPLY && $ask->has(P::PURCHASES_VIEW));
        $terms = array_values(array_filter(Terms::speaking($ask->companies, $ask->reader, $ask->days->startDate(), $ask->days->endDate()), static fn (EnterpriseTerm $one): bool => $one->isOfSupply() === self::OF_SUPPLY));

        if ($terms === []) {
            return Building::for($ask)->block('due', self::say('view.due'), fn (): ?Table => $this->due($ask, []))->block('ways', self::say('view.ways'), static fn (): Leads => self::leads($ask))->answer($coverage, [self::say('view.nothing')], self::say('view.method'));
        }

        $worked = $this->worked($ask, $terms);
        [$found, $gaps] = $this->compared($ask);

        return Building::for($ask)
            ->block('glance', self::say('view.glance'), static fn (): Figures => self::glance($ask, $terms, $worked, $found))
            ->block('beside', self::say('view.beside'), static fn (): ?Table => $found === [] ? null : self::happened($ask, $found))
            ->block('agreements', self::say('view.agreements'), static fn (): Table => self::agreements($ask, $terms, $worked))
            ->block('due', self::say('view.due'), fn (): ?Table => $this->due($ask, $found))
            ->block('gaps', self::say('view.gaps'), static fn (): ?Sentences => self::sentences('gaps', self::say('view.gaps'), array_map(static fn (array $one): array => self::sentence(self::say('view.gap', ['where' => Agreed::where($one['term']), 'why' => Comparison::gap($one)]), Block::UNKNOWN, TermDates::page($one['term'])), array_slice($gaps, 0, 20))))
            ->block('ways', self::say('view.ways'), static fn (): Leads => self::leads($ask))
            ->answer($coverage, [], self::say('view.method'));
    }

    /** @param  array<string, mixed>  $with */
    private static function say(string $what, array $with = []): Said
    {
        return Said::of('enterprise_terms.'.$what, $with);
    }

    /**
     * @param  list<EnterpriseTerm>  $terms
     * @return array<int, Worked>
     */
    private function worked(Ask $ask, array $terms): array
    {
        $days = new Span(CarbonImmutable::parse($ask->days->startDate()), CarbonImmutable::parse($ask->days->endDate()));
        $its = [];

        foreach ($terms as $one) {
            if (in_array($one->kind, EnterpriseTerm::COUNTED, true)) {
                $its[(int) $one->id] = $this->reckoning->of($one, $days, $ask->reader);
            }
        }

        return $its;
    }

    /** @return array{0: list<Aside>, 1: list<array{term: EnterpriseTerm, why: string, number: ?int}>} */
    private function compared(Ask $ask): array
    {
        [$found, $gaps] = [[], []];

        foreach (LegalEntity::query()->whereKey($ask->companies)->orderBy('id')->get() as $company) {
            $its = $this->beside->in($company, MetricContext::from(app(CompanyContext::class), $ask->days, $ask->currency), $ask->reader);
            $isOurs = static fn (EnterpriseTerm $one): bool => $one->isOfSupply() === self::OF_SUPPLY;
            array_push($found, ...array_filter($its->found, static fn (Aside $one): bool => $isOurs($one->term)));
            array_push($gaps, ...array_filter($its->gaps, static fn (array $one): bool => $isOurs($one['term'])));
        }

        return [$found, $gaps];
    }

    /**
     * @param  list<EnterpriseTerm>  $terms
     * @param  array<int, Worked>  $worked
     * @param  list<Aside>  $found
     */
    private static function glance(Ask $ask, array $terms, array $worked, array $found): Figures
    {
        $currency = $ask->currency ?? FigureNow::currencyOf(LegalEntity::query()->findOrFail($ask->companies[0]));
        $of = static fn (string $what, array $some): array => array_values(array_filter(array_map(static fn (Worked $one): ?Metric => self::figure($one, $what), $some)));
        $brings = array_filter($worked, static fn (Worked $one): bool => $one->term->kind !== EnterpriseTerm::LEAST);
        $unknown = count(array_filter($brings, static fn (Worked $one): bool => $one->told === null));
        $open = array_values(array_filter(array_map(static fn (Aside $one): ?Metric => $one->kind === Aside::NOT_CREDITED ? $one->figure() : null, $found)));
        $waits = CompanyAuthority::holdsForEntity($ask->reader, P::ENTERPRISE_KEEP_TERMS, $ask->companies[0]) ? array_filter(
            EnterpriseTerm::query()->withoutGlobalScopes()->whereIn('legal_entity_id', $ask->companies)->where('state', EnterpriseTerm::DRAFT)->with(Terms::WITH)->get()->all(), static fn (EnterpriseTerm $one): bool => $one->isOfSupply() === self::OF_SUPPLY && Terms::mayRead($one, $ask->reader),
        ) : null;

        return new Figures('glance', self::say('view.glance'), array_values(array_filter([
            new Tile('holds', self::say('view.holds'), Metric::ok(count($terms))),
            $brings === [] ? null : new Tile('worked_out', self::say('view.worked_out'), self::asFarAsKnown(self::sum($of('earned', $brings), $currency), $unknown), says: self::say('view.worked_out_how')),
            $brings === [] ? null : new Tile('open', self::say('view.open'), self::asFarAsKnown($open === [] && $unknown === count($brings) ? Metric::unavailable(Unavailable::DATA_NOT_AVAILABLE) : self::sum($open ?: [Metric::ok(Money::zero($currency))], $currency), $unknown), isMoreBetter: false, says: self::say('view.open_how')),
            new Tile('asked', self::say('view.asked'), Metric::ok(count($found)), isMoreBetter: false),
            $waits === null ? null : new Tile('waits', self::say('view.waits'), Metric::ok(count($waits)), link: '/enterprise/agreements'),
        ])));
    }

    /** A sum that leaves out terms nobody could work out says so. */
    private static function asFarAsKnown(Metric $sum, int $unknown): Metric
    {
        $why = self::say('because.some_terms_unknown', ['n' => $unknown]);

        return $unknown === 0 ? $sum : $sum->doubted($why->in('en'), $why->in('ar'));
    }

    /** What one term came to in the last of its days; null where that says nothing of it. */
    private static function figure(Worked $its, string $what): ?Metric
    {
        $period = $its->now();

        if ($period === null || $period->{$what} === null) {
            return null;
        }

        $because = array_map(static fn (string $one): Said => self::say('because.'.$one), $period->because);
        $figure = Metric::ok($period->{$what}->rounded());

        return $because === [] || $what === 'credited' ? $figure : $figure->doubted(implode(' ', array_map(static fn (Said $one): string => $one->in('en'), $because)), implode(' ', array_map(static fn (Said $one): string => $one->in('ar'), $because)));
    }

    /** @param  list<Aside>  $found */
    private static function happened(Ask $ask, array $found): Table
    {
        return self::paged($ask, 'beside', self::say('view.beside'), self::columns(['said' => Column::WORDS.'!', 'worth' => Column::FIGURE.'!', 'ask_until' => Column::DAY.'!', 'partner' => Column::WORDS, 'where' => Column::WORDS, 'on' => Column::DAY]), array_map(static fn (Aside $one): array => self::row('beside-'.$one->kind.'-'.$one->key, [
            'said' => $one->said(), 'worth' => $one->figure() ?? Metric::unavailable(Unavailable::DATA_NOT_AVAILABLE), 'ask_until' => $one->askUntil(), 'partner' => self::told($one->term->agreedWith()), 'where' => self::told(Agreed::where($one->term)), 'on' => $one->on,
        ], TermDates::page($one->term), Block::WATCH), $found), self::say('not_a_judgement'));
    }

    /**
     * @param  list<EnterpriseTerm>  $terms
     * @param  array<int, Worked>  $worked
     */
    private static function agreements(Ask $ask, array $terms, array $worked): Table
    {
        usort($terms, static fn (EnterpriseTerm $a, EnterpriseTerm $b): int => [mb_strtolower($a->agreedWith()), $a->kind, $a->id] <=> [mb_strtolower($b->agreedWith()), $b->kind, $b->id]);
        $isCounted = $worked !== [];
        $rows = array_map(static function (EnterpriseTerm $one) use ($worked, $isCounted): array {
            $its = $worked[(int) $one->id] ?? null;
            $reached = $its?->now()?->reached;
            $silent = static fn (): Metric => Metric::unavailable($its !== null ? Unavailable::DATA_NOT_AVAILABLE : Unavailable::NO_ACTIVITY);
            $money = static fn (mixed $much): Metric => Metric::ok(Money::of($much, $one->body['currency'])->rounded());
            // To a step of amounts an amount is missing, and to one of pieces pieces are.
            $missing = $its?->now()?->short ?? $reached?->missing;

            return self::row('term-'.$one->id, [
                'partner' => self::told($one->agreedWith()), 'kind' => self::say('kinds.'.$one->kind), 'where' => self::told(Agreed::where($one)), 'until' => Terms::lastDay($one),
                // Where nothing on the page is counted these have no columns.
                ...(! $isCounted ? [] : ['worked_out' => $its === null ? $silent() : self::figure($its, 'earned') ?? $silent(), 'credited' => $its === null ? $silent() : self::figure($its, 'credited') ?? $silent(), 'open' => $its === null ? $silent() : self::figure($its, 'open') ?? $silent(),
                    'missing' => $missing === null ? $silent() : ($one->body['measure'] === Bargain::AMOUNT ? $money($missing) : self::pieces($missing)), 'then' => $reached?->thenEarned === null ? $silent() : $money($reached->thenEarned)]),
            ], TermDates::page($one));
        }, $terms);

        return self::paged($ask, 'agreements', self::say('view.agreements'), self::columns(['partner' => Column::WORDS.'!', 'kind' => Column::WORDS.'!', ...($isCounted ? ['worked_out' => Column::FIGURE.'!', 'credited' => Column::FIGURE, 'open' => Column::FIGURE, 'missing' => Column::FIGURE, 'then' => Column::FIGURE] : []), 'where' => Column::WORDS, 'until' => Column::DAY]), $rows, $isCounted ? self::say('view.agreements_how') : null);
    }

    /**
     * Whatever days were asked about: what a term brought before it ended can be asked for after it.
     *
     * @param  list<Aside>  $found
     */
    private function due(Ask $ask, array $found): ?Table
    {
        $rows = [];

        foreach (array_filter(Terms::speaking($ask->companies, $ask->reader, '0001-01-01', '9999-12-31'), static fn (EnterpriseTerm $one): bool => $one->isOfSupply() === self::OF_SUPPLY) as $one) {
            $today = $this->clock->today($one->legalEntity);

            foreach ($this->dates->ahead($one, $today->toDateString(), $today->addDays(TermDates::AHEAD)->toDateString()) as [$moment, $day]) {
                $rows[] = self::row("day-{$one->id}-{$moment}-{$day}", ['day' => $day, 'what' => self::say('view.'.$moment), 'partner' => self::told($one->agreedWith()), 'kind' => self::say('kinds.'.$one->kind)], TermDates::page($one));
            }
        }

        foreach ($found as $one) {
            $until = $one->kind === Aside::NOT_CREDITED ? null : $one->askUntil();

            if ($until !== null && $until >= $this->clock->today($one->term->legalEntity)->toDateString()) {
                $rows[] = self::row("ask-{$one->kind}-{$one->key}", ['day' => $until, 'what' => self::say('beside.'.$one->kind), 'partner' => self::told($one->term->agreedWith()), 'kind' => self::say('kinds.'.$one->term->kind)], TermDates::page($one->term));
            }
        }

        usort($rows, static fn (array $a, array $b): int => [$a['cells']['day'], $a['key']] <=> [$b['cells']['day'], $b['key']]);

        return $rows === [] ? null : self::paged($ask, 'due', self::say('view.due'), self::columns(['day' => Column::DAY.'!', 'what' => Column::WORDS.'!', 'partner' => Column::WORDS.'!', 'kind' => Column::WORDS]), $rows);
    }

    private static function leads(Ask $ask): Leads
    {
        return new Leads('ways', self::say('view.ways'), [['key' => 'desk', 'title' => self::say('view.desk'), 'says' => self::say('view.desk_how'), 'link' => '/enterprise/agreements']]);
    }
}
