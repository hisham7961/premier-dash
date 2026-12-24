<?php

declare(strict_types=1);

namespace App\Http\Support;

use App\Domain\Access\Permissions;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Analytics\Support\ExpenseBasis;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Intelligence\FactSource;
use App\Domain\Intelligence\HistoricalCoverage;
use App\Domain\Intelligence\WhatIf\Assumption;
use App\Domain\Intelligence\WhatIf\Lever;
use App\Domain\Intelligence\WhatIf\ScenarioDefinition;
use App\Domain\Intelligence\WhatIf\SimulationEngine;
use App\Domain\Legal\ActivityNames;
use App\Domain\Legal\Derived\DealingFigure;
use App\Domain\Legal\Derived\DerivedFigure;
use App\Domain\Legal\Derived\OwnBooks;
use App\Domain\Legal\EntityBooks;
use App\Domain\Legal\Rules\LawOfAPlace;
use App\Domain\Legal\Simulation\BooksInHand;
use App\Domain\Legal\Simulation\GoverningRules;
use App\Domain\Legal\Simulation\LawfulPlanning;
use App\Domain\Legal\Simulation\LegalScenarioDefinition;
use App\Domain\Legal\Simulation\LegalScenarioType;
use App\Domain\Legal\Simulation\ProfitTax;
use App\Domain\Legal\Simulation\RuleSource;
use App\Domain\Legal\Simulation\ScenarioEffect;
use App\Domain\Legal\Simulation\ScenarioOutcome;
use App\Domain\Legal\Simulation\ScenarioOutflows;
use App\Domain\Legal\Simulation\ScenarioRecord;
use App\Domain\Legal\Simulation\ScenarioRun;
use App\Domain\Legal\Simulation\ScenarioSensitivity;
use App\Domain\Legal\Simulation\ScenarioThresholds;
use App\Domain\Legal\Simulation\SimulatedBasis;
use App\Domain\Legal\Simulation\SimulationDisclosure;
use App\Domain\Legal\Simulation\StatedRate;
use App\Domain\Legal\Simulation\SupposedAmount;
use App\Domain\Support\PeriodName;
use App\Models\LegalEntity;
use App\Models\LegalRuleVersion;
use App\Models\User;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Closure;

/**
 * One reader's answer to one legal scenario, put together from the two modules that each know half.
 *
 * The what-if engine works out figures and knows no law; the legal module reads approved rules and
 * may not reach the engine. They meet here, above both, and what passes between them is a figure and
 * a sentence about it: a simulated revenue going one way, a tax on a profit going the other.
 *
 * ## Whose books
 *
 * A scenario about a legal entity is answered from that entity's own companies and from no others,
 * all of them or none: a limit tested against half of an entity's sales is tested against nothing
 * the law recognises. A scenario about no entity is answered from the companies the reader is
 * looking at, and says which period its figures cover. Either way they are one Odoo account's books:
 * what two of them come to together is not worked out, here or anywhere else.
 *
 * What a scenario does to the companies in view together stands beside what it does to its own, for a
 * reader who may see companies as one figure, and nowhere in place of it.
 */
final class LegalSimulation
{
    /**
     * The six figures a simulation starts from, in the order the finance screen shows them. Expenses of
     * a kind not known are among them only where a company has any.
     */
    private const FIGURES = ['revenue', 'cost_of_sales', 'gross_profit', 'gross_margin_percent', 'operating_expenses', ExpenseBasis::AMOUNT, 'net_profit'];

    public function __construct(
        private readonly SimulationEngine $engine,
        private readonly ScenarioOutcome $outcomes = new ScenarioOutcome,
        private readonly LawfulPlanning $planning = new LawfulPlanning,
        private readonly ScenarioSensitivity $sensitivity = new ScenarioSensitivity,
        private readonly ProfitTax $profitTax = new ProfitTax,
        private readonly ScenarioEffect $effects = new ScenarioEffect,
        private readonly LawOfAPlace $rules = new LawOfAPlace,
        private readonly ActivityNames $activities = new ActivityNames,
    ) {}

    /**
     * @param  RuleSource|null  $rules  the rules a past run recorded, to work it out again
     * @param  ScenarioRecord|null  $record  what a past run read, to work it out again
     * @return array{answer: array<string, mixed>, versions: list<LegalRuleVersion>, rules: RuleSource, record: ScenarioRecord}
     */
    public function answer(
        LegalScenarioDefinition $legal,
        ScenarioDefinition $financial,
        ?LegalEntity $entity,
        User $reader,
        MetricContext $context,
        ?RuleSource $rules = null,
        ?ScenarioRecord $record = null,
    ): array {
        $rules ??= new GoverningRules($this->rules);
        $record ??= ScenarioRecord::live();
        $disclosure = SimulationDisclosure::visibleTo($reader);

        $ask = fn (LegalScenarioDefinition $at): array => $this->ask($at, $financial, $entity, $disclosure, $context, $rules, $record);

        [$outcome, $figures] = $ask($legal);
        $planning = $this->planning->for($legal, $rules, $outcome['reliefs']);
        $versions = [];

        // Both, because a relief withdrawn is as much a change to the answer as a limit withdrawn.
        foreach ([...$outcome['rule_versions'], ...$planning['rule_versions']] as $version) {
            $versions[(int) $version->id] = $version;
        }

        $outflows = ScenarioOutflows::from($legal, $outcome);
        $sensitivity = $this->sensitivity->around($legal, $outcome, static fn (LegalScenarioDefinition $at): array => $ask($at)[0]);

        unset($outcome['rule_versions'], $outcome['reliefs'], $planning['rule_versions']);

        return [
            'answer' => [
                ...$outcome,
                'assumptions' => [...self::supposedOfTheBooks($legal, $financial, self::setting($legal, $financial, $context, $record)), ...$outcome['assumptions']],
                'optimization' => $planning,
                'financial' => $figures,
                'sensitivity' => $sensitivity,
                'outflows' => $outflows,
            ],
            'versions' => array_values($versions),
            'rules' => $rules,
            'record' => $record,
        ];
    }

    /**
     * What is supposed of a company's own books: what changes, and the days it is changed over.
     *
     * Whoever may read the question may read these. What they come to is another matter.
     *
     * @param  array{companies: list<int>, currency: string, from: string, to: string}  $setting
     * @return list<array{input: string, label: string, label_ar: string, kind: string, value: mixed, says: null, says_ar: null}>
     */
    private static function supposedOfTheBooks(LegalScenarioDefinition $legal, ScenarioDefinition $financial, array $setting): array
    {
        if (! self::startsFromTheBooks($legal)) {
            return [];
        }

        $line = static fn (string $input, string $en, string $ar, string $kind, mixed $value): array => [
            'input' => $input, 'label' => $en, 'label_ar' => $ar, 'kind' => $kind, 'value' => $value, 'says' => null, 'says_ar' => null,
        ];
        $changes = $legal->type === LegalScenarioType::SALES_GROWTH ? $financial->assumptions : [];
        $levers = Lever::catalogue();

        return [
            ...array_map(static fn (Assumption $one): array => $line(
                $one->lever, $levers[$one->lever]['en'], $levers[$one->lever]['ar'], 'change', $one->changePercent,
            ), array_values($changes)),
            $line('period', 'From the figures of', 'من أرقام المدة', 'period', ['from' => $setting['from'], 'to' => $setting['to']]),
        ];
    }

    /** More sales, and sales moved from one company to another. Every other kind supposes its own figures. */
    private static function startsFromTheBooks(LegalScenarioDefinition $legal): bool
    {
        return in_array($legal->type, [LegalScenarioType::SALES_GROWTH, LegalScenarioType::RELOCATION], true);
    }

    /**
     * What a scenario is set against: the companies in view, what they are shown in together, and the
     * days their figures cover.
     *
     * Kept with the run. "Last month" is another month when the run is worked out again, and its
     * reader may be looking at other companies by then.
     *
     * @return array{companies: list<int>, currency: string, from: string, to: string}
     */
    private static function setting(LegalScenarioDefinition $legal, ScenarioDefinition $financial, MetricContext $context, ScenarioRecord $record): array
    {
        /** @var array{companies: list<int>, currency: string, from: string, to: string} */
        return $record->remember('setting', static function () use ($legal, $financial, $context): array {
            $companies = $context->companyIds;
            sort($companies);
            $over = self::startsFromTheBooks($legal) ? $financial->dateRange() : self::yearBefore($legal->day());

            return [
                'companies' => $companies,
                'currency' => $context->reportingCurrency,
                'from' => $over->startDate(),
                'to' => $over->endDate(),
            ];
        });
    }

    /**
     * The last whole year before a day, because a year is what a profit is taxed on. A day that has
     * not come yet has no figures behind it, so the year then ends yesterday.
     */
    private static function yearBefore(CarbonImmutable $day): DateRange
    {
        $first = CarbonImmutable::parse(min($day->toDateString(), BusinessTime::today()->toDateString()))->subYearNoOverflow();

        return DateRange::of($first, $first->addYearNoOverflow()->subDay());
    }

    /**
     * @return array{0: array<string, mixed>, 1: array<string, mixed>|null}
     */
    private function ask(
        LegalScenarioDefinition $legal,
        ScenarioDefinition $financial,
        ?LegalEntity $entity,
        SimulationDisclosure $disclosure,
        MetricContext $context,
        RuleSource $rules,
        ScenarioRecord $record,
    ): array {
        $setting = self::setting($legal, $financial, $context, $record);
        $context = $context->withRange(DateRange::of($setting['from'], $setting['to']));
        $run = new ScenarioRun($legal, $disclosure, $rules, $entity, $record, $this->restated($legal, $financial, $disclosure, $setting, $record), $this->activities);

        [$outcome, $figures] = match ($legal->type) {
            LegalScenarioType::SALES_GROWTH => $this->growth($run, $financial, $context, $setting),
            LegalScenarioType::RELOCATION => [$this->outcomes->for($legal, run: $run), $this->moved($run, $financial, $context, $setting)],
            default => [$this->outcomes->for($legal, run: $run), null],
        };

        $effect = $this->effects->of($run, $outcome, $figures, $this->booksInHand($run, $context, $setting));

        return [$this->outcomes->withEffect($run, $outcome, $effect), $figures];
    }

    /**
     * The books, as ways to ask for them: a scenario that states nothing to set against them opens
     * none.
     *
     * @param  array{companies: list<int>, currency: string, from: string, to: string}  $setting
     */
    private function booksInHand(ScenarioRun $run, MetricContext $context, array $setting): BooksInHand
    {
        // Whatever a finance simulation costs to be shown, this costs as well.
        $behind = fn (Closure $figures): array|Metric => $run->disclosure->figures && $run->disclosure->simulations
            ? $figures()
            : $run->disclosure->simulated(static fn (): Metric => self::outOfReach());

        return new BooksInHand(
            $context->range->start,
            $context->range->end,
            $setting['companies'],
            $setting['currency'],
            $context->can(Permissions::REPORTS_VIEW_COMBINED),
            fn (LegalEntity $entity): array|Metric => $behind(fn (): array|Metric => $this->baseline($run, $entity, null, $context, $setting)),
            fn (): array|Metric => $behind(fn (): array|Metric => $this->baseline($run, null, $setting['currency'], $context, $setting)),
            $run->definition->type === LegalScenarioType::RELOCATION ? $this->betweenTheTwo($run->definition, $setting, $run->record) : null,
        );
    }

    /**
     * More sales, a different price: the engine's figures, the tax on them, and the limits they reach.
     *
     * @param  array{companies: list<int>, currency: string, from: string, to: string}  $setting
     * @return array{0: array<string, mixed>, 1: array<string, mixed>}
     */
    private function growth(ScenarioRun $run, ScenarioDefinition $financial, MetricContext $context, array $setting): array
    {
        $why = $this->cannotSimulate($run, $financial);

        if ($why !== null) {
            return $this->withoutFigures($run, $why);
        }

        $baseline = $this->baseline($run, $run->entity, $financial->currency, $context, $setting);

        if ($baseline instanceof Metric) {
            return $this->withoutFigures($run, $baseline);
        }

        $simulation = $this->engine->under($baseline, $financial->assumptions, $this->chargedOn($run, $context));
        $money = $simulation['scenario']['revenue']->money();

        return [
            $this->outcomes->for(
                $run->definition,
                // In full, and not as it is shown: rounding a figure before setting it against a
                // statutory limit is how a business is reported over one it is a fraction under.
                $money?->toDecimalString(),
                $money?->currency,
                $run,
                ['from' => $setting['from'], 'to' => $setting['to']],
                $simulation['statutory_tax'],
            ),
            [...$simulation, 'period' => ['from' => $setting['from'], 'to' => $setting['to']]],
        ];
    }

    /**
     * The limits and the duties, with no figure to set against them: the tax is as unknown as the
     * profit it would be charged on, and for the same reason.
     *
     * @return array{0: array<string, mixed>, 1: array<string, mixed>}
     */
    private function withoutFigures(ScenarioRun $run, Metric $why): array
    {
        return [$this->outcomes->for($run->definition, run: $run, statutoryTax: ['scenario' => $why]), ['revenue' => $why]];
    }

    /**
     * Sales moved between two companies: the six figures of each, before and after.
     *
     * @param  array{companies: list<int>, currency: string, from: string, to: string}  $setting
     * @return array<string, mixed>
     */
    private function moved(ScenarioRun $run, ScenarioDefinition $financial, MetricContext $context, array $setting): array
    {
        $why = $this->cannotSimulate($run, $financial);

        if ($why !== null) {
            return ['revenue' => $why];
        }

        $sides = [];

        foreach (['from', 'to'] as $side) {
            $entity = $this->party($run->definition, $side);
            $figures = $entity === null ? self::outOfReach() : $this->baseline($run, $entity, $financial->currency, $context, $setting);

            if ($figures instanceof Metric) {
                return ['revenue' => $figures, 'side' => $side];
            }

            $sides[$side] = $figures;
        }

        return [
            ...$this->engine->transfer(
                $sides['from'],
                $sides['to'],
                (string) $run->definition->decimal('moved_share_percent'),
                $this->areAddable($run->definition),
                $this->inTheOthersMoney($run->definition, $setting, $run->record),
            ),
            'period' => ['from' => $setting['from'], 'to' => $setting['to']],
        ];
    }

    /**
     * The rate between the two companies of a move, where they keep their books in different
     * currencies and one is stated.
     *
     * @param  array{companies: list<int>, currency: string, from: string, to: string}  $setting
     */
    private function betweenTheTwo(LegalScenarioDefinition $legal, array $setting, ScenarioRecord $record): ?StatedRate
    {
        $currencies = [];

        foreach (['from', 'to'] as $side) {
            $entity = $this->party($legal, $side);
            $currencies[] = $entity === null ? null : EntityBooks::currencyFor($entity, EntityBooks::verifiedCompanies($entity));
        }

        [$from, $to] = $currencies;

        return $from === null || $to === null || $from === $to ? null : $this->rateFor($legal, $from, $to, $setting, $record);
    }

    /**
     * What the author typed for it, or else what is kept in Odoo for the last day of the figures.
     *
     * @param  array{companies: list<int>, currency: string, from: string, to: string}  $setting
     */
    private function rateFor(LegalScenarioDefinition $legal, string $from, string $to, array $setting, ScenarioRecord $record): ?StatedRate
    {
        $typed = $legal->decimal('rate_between_the_two');

        if ($typed !== null) {
            return StatedRate::typed($from, $to, $typed);
        }

        $companies = [];

        foreach (['from', 'to'] as $side) {
            $entity = $this->party($legal, $side);
            $companies = [...$companies, ...($entity === null ? [] : EntityBooks::verifiedCompanies($entity))];
        }

        sort($companies);

        return StatedRate::onFile($record, $from, $to, CarbonImmutable::parse($setting['to']), array_values(array_unique($companies)));
    }

    /**
     * What leaves one company, in the money of the other. As it was where no rate is stated, which
     * the engine then says.
     *
     * @param  array{companies: list<int>, currency: string, from: string, to: string}  $setting
     * @return Closure(Metric, string): Metric
     */
    private function inTheOthersMoney(LegalScenarioDefinition $legal, array $setting, ScenarioRecord $record): Closure
    {
        return function (Metric $amount, string $to) use ($legal, $setting, $record): Metric {
            $from = $amount->money()?->currency;
            $rate = $from === null || $from === $to ? null : $this->rateFor($legal, $from, $to, $setting, $record);

            return $rate === null ? $amount : $rate->convert(SupposedAmount::read($amount))->metric();
        };
    }

    /**
     * One of an entity's own figures over the window a rule measures, as the scenario leaves it.
     *
     * Books that put no tax on any sale do not say which of them a limit on taxable sales would
     * count, and a nought there would read as room left below the limit. All of them are counted
     * then, and `untaxed` says so. Where they cannot be added up either, that is the answer.
     *
     * @param  array{companies: list<int>, currency: string, from: string, to: string}  $setting
     * @return (Closure(LegalEntity, string, string, array<string, string|null>=): array{before: Metric, after: Metric, untaxed: bool})|null
     */
    private function restated(
        LegalScenarioDefinition $legal,
        ScenarioDefinition $financial,
        SimulationDisclosure $disclosure,
        array $setting,
        ScenarioRecord $record,
    ): ?Closure {
        if (! self::startsFromTheBooks($legal)) {
            return null;
        }

        $asOf = $legal->day();
        $read = static fn (LegalEntity $entity, string $figure, string $window, array $there = []): Metric => $disclosure->soldBy(
            $entity, $asOf->toDateString(), static fn (): Metric => $record->figure($entity, $figure, $window, $asOf, ...$there),
        );

        /** @var Closure(LegalEntity, string, string): array{0: Metric, 1: bool} $sold */
        $sold = static function (LegalEntity $entity, string $figure, string $window) use ($read): array {
            $own = $read($entity, $figure, $window);

            if ($figure !== DerivedFigure::TAXABLE_TURNOVER || ! ScenarioThresholds::holdsNothing($own)) {
                return [$own, false];
            }

            $all = $read($entity, DerivedFigure::TURNOVER, $window);

            return ScenarioThresholds::holdsNothing($all) ? [$own, false] : [$all, $all->isAvailable()];
        };

        return function (LegalEntity $entity, string $figure, string $window, array $there = []) use ($legal, $financial, $disclosure, $setting, $record, $read, $sold): array {
            if (DealingFigure::exists($figure)) {
                return ['before' => $read($entity, $figure, $window, $there), 'untaxed' => false, 'after' => SimulatedBasis::unavailable(
                    Unavailable::DATA_NOT_AVAILABLE,
                    'This limit is measured on what is sold in one place or on how many sales there are, and this scenario does not say how either would change.',
                    'يُقاس هذا الحدّ على ما يُباع في مكان واحد أو على عدد المبيعات، ولا يذكر هذا السيناريو كيف يتغير أيٌّ منهما.',
                )];
            }

            [$before, $untaxed] = $sold($entity, $figure, $window);

            if (! in_array($figure, ScenarioRun::SOLD, true)) {
                return ['before' => $before, 'untaxed' => false, 'after' => SimulatedBasis::unavailable(
                    Unavailable::DATA_NOT_AVAILABLE,
                    'This limit is measured on what the business buys, and this scenario supposes only what it sells.',
                    'يُقاس هذا الحدّ على ما تشتريه المنشأة، ولا يفترض هذا السيناريو إلا ما تبيعه.',
                )];
            }

            $simulated = static fn (Closure $figure, bool $untaxed): array => ['before' => $before, 'after' => $disclosure->simulated($figure), 'untaxed' => $untaxed];

            if ($legal->type === LegalScenarioType::SALES_GROWTH) {
                return $simulated(fn (): Metric => $this->engine->revenueUnder($before, $financial->assumptions), $untaxed);
            }

            $share = (string) $legal->decimal('moved_share_percent');
            $from = $this->party($legal, 'from');

            if ($from instanceof LegalEntity && $from->is($entity)) {
                return $simulated(fn (): Metric => $this->engine->revenueUnder($before, [
                    Assumption::of(Lever::SALES_VOLUME, (string) BigDecimal::of($share)->negated()),
                ]), $untaxed);
            }

            [$moving, $movesUntaxed] = $from === null ? [self::outOfReach(), false] : $sold($from, $figure, $window);

            return $simulated(fn (): Metric => $from === null
                ? $moving
                : $this->engine->joined(
                    $before,
                    $this->engine->partOf($moving, $share),
                    $this->areAddable($legal),
                    $this->inTheOthersMoney($legal, $setting, $record),
                ), $untaxed || $movesUntaxed);
        };
    }

    /**
     * What the law would take from a profit, asked in the one place the scenario is taxed in.
     *
     * @return Closure(Metric): array{tax: Metric, trace: list<array<string, mixed>>}
     */
    private function chargedOn(ScenarioRun $run, MetricContext $context): Closure
    {
        $entity = $run->entity;

        if ($entity === null) {
            return static fn (Metric $profit): array => ['tax' => SimulatedBasis::unavailable(
                Unavailable::NO_COMPANY_IN_SCOPE,
                'Tax on profits is charged on one legal entity, and this scenario names none.',
                'تُفرض ضريبة الأرباح على كيان قانوني واحد، ولا يذكر هذا السيناريو كياناً.',
            ), 'trace' => []];
        }

        $places = $run->places();
        $place = in_array((int) $entity->jurisdiction_id, $places, true) ? (int) $entity->jurisdiction_id : null;

        if ($place === null) {
            return static fn (Metric $profit): array => ['tax' => SimulatedBasis::unavailable(
                Unavailable::NO_LEGAL_COVERAGE,
                'The place this entity is taxed in is not one of the places this scenario asks about.',
                'المكان الذي يخضع فيه هذا الكيان للضريبة ليس ضمن الأماكن التي يسأل عنها هذا السيناريو.',
            ), 'trace' => []];
        }

        return fn (Metric $profit): array => $this->profitTax->on($run, $place, $profit, $context->range->start, $context->range->end);
    }

    /**
     * The six figures of an entity, or of the companies in view, or why they cannot be used.
     *
     * @param  string|null  $currency  what to state them in, where it is not the books' own
     * @param  array{companies: list<int>, currency: string, from: string, to: string}  $setting
     * @return array<string, Metric>|Metric
     */
    private function baseline(ScenarioRun $run, ?LegalEntity $entity, ?string $currency, MetricContext $context, array $setting): array|Metric
    {
        $companies = $setting['companies'];

        if ($entity !== null) {
            $companies = EntityBooks::verifiedCompanies($entity);
            $currency ??= EntityBooks::currencyFor($entity, $companies);

            if ($companies === []) {
                // A scenario moves customers, stock and cash, and an entry of its own books names none of them.
                $why = EntityBooks::whyNotOnOdoo($entity, OwnBooks::DEALINGS);

                return SimulatedBasis::unavailable((string) $why->reason, (string) $why->detail, (string) $why->detailAr);
            }

            if (array_diff($companies, $setting['companies']) !== []) {
                return SimulatedBasis::unavailable(
                    Unavailable::NO_COMPANY_IN_SCOPE,
                    'Some of this entity\'s companies are not among the ones you are viewing, and part of its figures would not be its figures.',
                    'بعض شركات هذا الكيان ليست ضمن ما تعرضه الآن، وجزء من أرقامه ليس أرقامه.',
                );
            }
        }

        $apart = EntityBooks::whyKeptApart($companies, $entity === null ? EntityBooks::CHOOSE_ONE : EntityBooks::READ_APART);

        if ($apart !== null) {
            return $apart;
        }

        $currency ??= $setting['currency'];
        $context = $context->withCompanies($companies)->withCurrency($currency);
        sort($companies);

        /** @var array<string, array<string, mixed>> $kept */
        $kept = $run->record->remember(
            implode('|', ['baseline', implode(',', $companies), $setting['from'], $setting['to'], $currency]),
            fn (): array => array_map(
                ScenarioRecord::fromMetric(...),
                self::notReadBackTo($context) ?? $this->engine->baseline($context),
            ),
        );

        // In the finance screen's own order, which a stored run does not keep.
        $held = array_values(array_intersect(self::FIGURES, array_keys($kept)));

        return array_combine($held, array_map(static fn (string $figure): Metric => ScenarioRecord::toMetric($kept[$figure]), $held));
    }

    /**
     * Why these days have no figures, where the ledger has not been read back to the first of them. A
     * year with a month missing is a lower profit, and nothing in it would say so.
     *
     * @return array<string, Metric>|null
     */
    private static function notReadBackTo(MetricContext $context): ?array
    {
        $heldFrom = HistoricalCoverage::importedFrom([FactSource::INCOME_LINES], $context);

        if ($heldFrom === null || ! $context->range->start->lessThan($heldFrom)) {
            return null;
        }

        $day = $heldFrom->toDateString();

        return array_fill_keys(array_values(array_diff(self::FIGURES, [ExpenseBasis::AMOUNT])), SimulatedBasis::unavailable(
            Unavailable::BEFORE_COVERAGE,
            'The ledger has only been read back to '.PeriodName::day($day, 'en').', so part of these days is missing.',
            'لم يُقرأ دفتر الأستاذ إلا رجوعاً إلى '.PeriodName::day($day, 'ar').'، فجزء من هذه الأيام ناقص.',
            ['held_from' => $day],
        ));
    }

    /** Why no figure is simulated at all, or null. */
    private function cannotSimulate(ScenarioRun $run, ScenarioDefinition $financial): ?Metric
    {
        if (! $run->disclosure->figures) {
            return SimulatedBasis::unavailable(
                Unavailable::NOT_PERMITTED,
                'This scenario starts from the books, and your role does not show you their figures.',
                'ينطلق هذا السيناريو من الدفاتر، ودورك لا يعرض لك أرقامها.',
                ['permission' => Permissions::FINANCE_VIEW],
            );
        }

        if (! $run->disclosure->simulations) {
            return $run->disclosure->simulated(static fn (): Metric => self::outOfReach());
        }

        if (! $financial->isRunnable()) {
            return SimulatedBasis::unavailable(
                Unavailable::DATA_NOT_AVAILABLE,
                'The financial half of this scenario was saved in a shape this platform no longer '
                    .'runs, so nothing is simulated from it.',
                'حُفظ الشق المالي لهذا السيناريو بصيغة لم تعد المنصّة تشغّلها، فلا يُحاكى منه شيء.',
                ['problems' => array_column($financial->problems, 'code')],
            );
        }

        return null;
    }

    /** One side of a move, through the reader's own scope. */
    private function party(LegalScenarioDefinition $legal, string $side): ?LegalEntity
    {
        return LegalEntity::query()->find((int) $legal->integer($side.'_legal_entity_id'));
    }

    /** Whether both companies are kept in one Odoo database, which is the only case their figures add. */
    private function areAddable(LegalScenarioDefinition $legal): bool
    {
        $companies = [];

        foreach (['from', 'to'] as $side) {
            $entity = $this->party($legal, $side);
            $companies = [...$companies, ...($entity === null ? [] : EntityBooks::verifiedCompanies($entity))];
        }

        return count(EntityBooks::connectionsOf($companies)) <= 1;
    }

    private static function outOfReach(): Metric
    {
        return SimulatedBasis::unavailable(
            Unavailable::NO_COMPANY_IN_SCOPE,
            'One of the two companies is not among the ones you are viewing, so its figures are not shown.',
            'إحدى الشركتين ليست ضمن ما تعرضه الآن، فلا تُعرض أرقامها.',
        );
    }
}
