<?php

declare(strict_types=1);

namespace App\Http\Support;

use App\Domain\Access\Permissions;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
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
use App\Domain\Legal\Simulation\GoverningRules;
use App\Domain\Legal\Simulation\LawfulPlanning;
use App\Domain\Legal\Simulation\LegalScenarioDefinition;
use App\Domain\Legal\Simulation\LegalScenarioType;
use App\Domain\Legal\Simulation\ProfitTax;
use App\Domain\Legal\Simulation\RuleSource;
use App\Domain\Legal\Simulation\ScenarioOutcome;
use App\Domain\Legal\Simulation\ScenarioOutflows;
use App\Domain\Legal\Simulation\ScenarioRecord;
use App\Domain\Legal\Simulation\ScenarioRun;
use App\Domain\Legal\Simulation\ScenarioSensitivity;
use App\Domain\Legal\Simulation\ScenarioThresholds;
use App\Domain\Legal\Simulation\SimulatedBasis;
use App\Domain\Legal\Simulation\SimulationDisclosure;
use App\Models\LegalEntity;
use App\Models\LegalRuleVersion;
use App\Models\User;
use Brick\Math\BigDecimal;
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
 */
final class LegalSimulation
{
    /** The six figures a simulation starts from, in the order the finance screen shows them. */
    private const FIGURES = ['revenue', 'cost_of_sales', 'gross_profit', 'gross_margin_percent', 'operating_expenses', 'net_profit'];

    public function __construct(
        private readonly SimulationEngine $engine,
        private readonly ScenarioOutcome $outcomes = new ScenarioOutcome,
        private readonly LawfulPlanning $planning = new LawfulPlanning,
        private readonly ScenarioSensitivity $sensitivity = new ScenarioSensitivity,
        private readonly ProfitTax $profitTax = new ProfitTax,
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
                'assumptions' => [...self::supposedOfTheBooks($legal, $financial), ...$outcome['assumptions']],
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
     * @return list<array{input: string, label: string, label_ar: string, kind: string, value: mixed, says: null, says_ar: null}>
     */
    private static function supposedOfTheBooks(LegalScenarioDefinition $legal, ScenarioDefinition $financial): array
    {
        if (! in_array($legal->type, [LegalScenarioType::SALES_GROWTH, LegalScenarioType::RELOCATION], true)) {
            return [];
        }

        $line = static fn (string $input, string $en, string $ar, string $kind, mixed $value): array => [
            'input' => $input, 'label' => $en, 'label_ar' => $ar, 'kind' => $kind, 'value' => $value, 'says' => null, 'says_ar' => null,
        ];
        $changes = $legal->type === LegalScenarioType::SALES_GROWTH ? $financial->assumptions : [];
        $levers = Lever::catalogue();
        $over = $financial->dateRange();

        return [
            ...array_map(static fn (Assumption $one): array => $line(
                $one->lever, $levers[$one->lever]['en'], $levers[$one->lever]['ar'], 'change', $one->changePercent,
            ), array_values($changes)),
            $line('period', 'From the figures of', 'من أرقام المدة', 'period', [
                'from' => $over->start->toDateString(), 'to' => $over->end->toDateString(),
            ]),
        ];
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
        $run = new ScenarioRun($legal, $disclosure, $rules, $entity, $record, $this->restated($legal, $financial, $disclosure, $record), $this->activities);

        return match ($legal->type) {
            LegalScenarioType::SALES_GROWTH => $this->growth($run, $financial, $context),
            LegalScenarioType::RELOCATION => [$this->outcomes->for($legal, run: $run), $this->moved($run, $financial, $context)],
            default => [$this->outcomes->for($legal, run: $run), null],
        };
    }

    /**
     * More sales, a different price: the engine's figures, the tax on them, and the limits they reach.
     *
     * @return array{0: array<string, mixed>, 1: array<string, mixed>}
     */
    private function growth(ScenarioRun $run, ScenarioDefinition $financial, MetricContext $context): array
    {
        $why = $this->cannotSimulate($run, $financial);

        if ($why !== null) {
            return $this->withoutFigures($run, $why);
        }

        $context = $context->withRange($financial->dateRange());
        $baseline = $this->baseline($run, $run->entity, $financial, $context);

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
                ['from' => $context->range->start->toDateString(), 'to' => $context->range->end->toDateString()],
                $simulation['statutory_tax'],
            ),
            [...$simulation, 'period' => ['from' => $context->range->start->toDateString(), 'to' => $context->range->end->toDateString()]],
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
     * @return array<string, mixed>
     */
    private function moved(ScenarioRun $run, ScenarioDefinition $financial, MetricContext $context): array
    {
        $why = $this->cannotSimulate($run, $financial);

        if ($why !== null) {
            return ['revenue' => $why];
        }

        $context = $context->withRange($financial->dateRange());
        $sides = [];

        foreach (['from', 'to'] as $side) {
            $entity = $this->party($run->definition, $side);
            $figures = $entity === null ? self::outOfReach() : $this->baseline($run, $entity, $financial, $context);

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
            ),
            'period' => ['from' => $context->range->start->toDateString(), 'to' => $context->range->end->toDateString()],
        ];
    }

    /**
     * One of an entity's own figures over the window a rule measures, as the scenario leaves it.
     *
     * Books that put no tax on any sale do not say which of them a limit on taxable sales would
     * count, and a nought there would read as room left below the limit. All of them are counted
     * then, and `untaxed` says so. Where they cannot be added up either, that is the answer.
     *
     * @return (Closure(LegalEntity, string, string, array<string, string|null>=): array{before: Metric, after: Metric, untaxed: bool})|null
     */
    private function restated(
        LegalScenarioDefinition $legal,
        ScenarioDefinition $financial,
        SimulationDisclosure $disclosure,
        ScenarioRecord $record,
    ): ?Closure {
        if (! in_array($legal->type, [LegalScenarioType::SALES_GROWTH, LegalScenarioType::RELOCATION], true)) {
            return null;
        }

        $asOf = $legal->day();
        $read = static fn (LegalEntity $entity, string $figure, string $window, array $there = []): Metric => $disclosure->measured(
            static fn (): Metric => $record->figure($entity, $figure, $window, $asOf, ...$there),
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

        return function (LegalEntity $entity, string $figure, string $window, array $there = []) use ($legal, $financial, $disclosure, $read, $sold): array {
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
                : $this->engine->joined($before, $this->engine->partOf($moving, $share), $this->areAddable($legal)), $untaxed || $movesUntaxed);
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
     * @return array<string, Metric>|Metric
     */
    private function baseline(ScenarioRun $run, ?LegalEntity $entity, ScenarioDefinition $financial, MetricContext $context): array|Metric
    {
        $companies = $context->companyIds;
        $currency = $financial->currency ?? $context->reportingCurrency;

        if ($entity !== null) {
            $companies = EntityBooks::verifiedCompanies($entity);
            $currency = $financial->currency ?? EntityBooks::currencyFor($entity, $companies) ?? $context->reportingCurrency;

            if ($companies === []) {
                // A scenario moves customers, stock and cash, and an entry of its own books names none of them.
                $why = EntityBooks::whyNotOnOdoo($entity, OwnBooks::DEALINGS);

                return SimulatedBasis::unavailable((string) $why->reason, (string) $why->detail, (string) $why->detailAr);
            }

            if (array_diff($companies, $context->companyIds) !== []) {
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

        $context = $context->withCompanies($companies)->withCurrency($currency);
        sort($companies);

        /** @var array<string, array<string, mixed>> $kept */
        $kept = $run->record->remember(
            implode('|', ['baseline', implode(',', $companies), $context->range->start->toDateString(), $context->range->end->toDateString(), $currency]),
            fn (): array => array_map(ScenarioRecord::fromMetric(...), $this->engine->baseline($context)),
        );

        // In the finance screen's own order, which a stored run does not keep.
        return array_combine(self::FIGURES, array_map(
            static fn (string $figure): Metric => ScenarioRecord::toMetric($kept[$figure]),
            self::FIGURES,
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
