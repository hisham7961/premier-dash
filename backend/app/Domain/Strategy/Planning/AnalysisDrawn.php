<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Planning;

use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\CompanyContext;
use App\Domain\Access\EntityClock;
use App\Domain\Access\Permissions;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Intelligence\Goals\GoalProgress;
use App\Domain\Intelligence\Goals\GoalSpan;
use App\Domain\Intelligence\WhatIf\Assumption;
use App\Domain\Intelligence\WhatIf\SimulationEngine;
use App\Domain\Strategy\Figures\CompanyFigures;
use App\Domain\Strategy\Ports\BooksOfACompany;
use App\Domain\Strategy\Ports\LegalStanding;
use App\Domain\Strategy\Ports\ReadsTheLaw;
use App\Domain\Strategy\Profile\Knowledge;
use App\Domain\Strategy\Profile\Statement;
use App\Domain\Strategy\Said;
use App\Models\StrategyAnalysis;
use App\Models\StrategyAnalysisItem;
use App\Models\StrategyInitiative;
use App\Models\StrategyParty;
use App\Models\StrategyPlan;
use App\Models\User;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * What an analysis comes to with the points that are kept in it: the places and what each lacks, the matrix or why
 * it cannot be drawn, the map, the cases side by side, the uses of money. It is worked out when it is read.
 */
final readonly class AnalysisDrawn
{
    /** Where the matrix is cut where nobody said otherwise: a market that grows by a tenth, and as much as the largest rival. */
    public const LINES = ['growth' => '10', 'share' => '1'];

    /** What our own offers can be told apart by. */
    public const BY = ['category', 'brand', 'product'];

    private const MOST_ROWS = 30;

    /** A share of a market older than this many years is said to be old. */
    private const YEARS_A_SHARE_HOLDS = 3;

    public function __construct(
        private CompanyFigures $figures, private ReadsTheLaw $law, private SimulationEngine $simulation, private BooksOfACompany $books, private CompanyContext $companies, private EntityClock $clock,
    ) {}

    /**
     * @param  Collection<int, StrategyAnalysisItem>  $items  the kept ones its reader may see
     * @return array<string, mixed>
     */
    public function of(Knowledge $who, StrategyAnalysis $analysis, Collection $items, User $reader): array
    {
        return match ($analysis->kind) {
            StrategyAnalysis::BCG => $this->matrix($who, $analysis, $items),
            StrategyAnalysis::POSITIONING => self::map($analysis, $items),
            StrategyAnalysis::SCENARIOS => $this->cases($who, $items, $reader),
            StrategyAnalysis::CAPITAL => $this->money($who, $analysis, $items),
            default => $this->places($who, $analysis, $items),
        };
    }

    /**
     * Each place with how many points it holds and, where it holds none, what is missing. What the law says is read
     * in the compliance center and stands beside the points, with where to open it there.
     *
     * @param  Collection<int, StrategyAnalysisItem>  $items
     * @return array<string, mixed>
     */
    private function places(Knowledge $who, StrategyAnalysis $analysis, Collection $items): array
    {
        $law = in_array($analysis->kind, [StrategyAnalysis::SWOT, StrategyAnalysis::PESTLE], true) ? $this->lawIn($who, $analysis) : null;
        $spoken = $law === null ? 0 : count(array_filter($law, static fn (array $one): bool => $one['standing']->references !== [] || $one['standing']->blockers !== [] || $one['standing']->conditions !== []));

        return [
            'places' => array_map(static fn (string $place): array => [
                'key' => $place, 'name' => Said::of("strategy_plans.places.{$place}"), 'count' => $items->where('place', $place)->count(),
                'missing' => $items->contains('place', $place) || ($place === 'legal' && $spoken > 0) ? null : Said::of('strategy_plans.missing.'.$place),
            ], AnalysisDesk::PLACES[$analysis->kind]),
            // Under the threats of one analysis and the legal place of the other.
            'law' => $law, 'law_place' => $law === null ? null : ($analysis->kind === StrategyAnalysis::PESTLE ? 'legal' : 'threat'),
        ];
    }

    /** @return list<array{country: string, standing: LegalStanding}> */
    private function lawIn(Knowledge $who, StrategyAnalysis $analysis): array
    {
        $places = $analysis->frame['countries'] ?? array_filter(array_map(static fn (Statement $one): ?string => $one->market, $who->markets()));
        $places = array_slice(array_values(array_unique($places)), 0, 8);

        return array_map(fn (string $country): array => ['country' => $country, 'standing' => $this->law->standing($who->company, $country)], $places);
    }

    /**
     * Growth of the market against our share beside that of the largest rival. An offer without both is not drawn.
     * Where none can be, what can be is given instead: our own growth, margin and share of our own sales.
     *
     * @param  Collection<int, StrategyAnalysisItem>  $items
     * @return array<string, mixed>
     */
    private function matrix(Knowledge $who, StrategyAnalysis $analysis, Collection $items): array
    {
        $lines = [...self::LINES, ...array_intersect_key($analysis->frame['lines'] ?? [], self::LINES)];
        $placed = $items->map(static function (StrategyAnalysisItem $one) use ($lines): array {
            $says = $one->says;
            $relative = BigDecimal::of($says['our_share'])->dividedBy($says['largest_rival_share'], 2, RoundingMode::HalfUp);
            $isGrowing = BigDecimal::of($says['growth'])->isGreaterThanOrEqualTo($lines['growth']);
            $leads = $relative->isGreaterThanOrEqualTo($lines['share']);

            return [
                'item_id' => (int) $one->id, 'name' => $one->text, 'growth' => $says['growth'], 'relative_share' => (string) $relative, 'is_a_proxy' => $says['basis'] === AnalysisDesk::PROXY, 'standing' => $one->standing, 'words_of_the_source' => $says['quote'] ?? null, 'year' => (int) $says['year'],
                'field' => ['value' => $field = match (true) {
                    $isGrowing && $leads => 'star',
                    $leads => 'cash_cow',
                    $isGrowing => 'question_mark',
                    default => 'dog',
                }, 'label' => Said::of('strategy_plans.matrix.'.$field)],
            ];
        })->values()->all();
        $bases = array_unique(array_column($placed, 'is_a_proxy'));

        return [
            'lines' => $lines, 'lines_are_usual' => $lines === self::LINES, 'drawn' => $placed,
            'refusal' => $placed === [] ? Said::of('strategy_plans.matrix.cannot_be_drawn') : null,
            'missing' => $placed === [] ? [Said::of('strategy_plans.matrix.needs_growth'), Said::of('strategy_plans.matrix.needs_share'), Said::of('strategy_plans.matrix.or_a_proxy')] : [],
            'notes' => array_values(array_filter([
                in_array(true, $bases, true) ? Said::of('strategy_plans.matrix.some_are_proxies') : null,
                count($bases) > 1 ? Said::of('strategy_plans.matrix.not_the_same_basis') : null,
                $placed !== [] && min(array_column($placed, 'year')) < $this->clock->today($who->company)->year - self::YEARS_A_SHARE_HOLDS ? Said::of('strategy_plans.matrix.old_year', ['year' => min(array_column($placed, 'year'))]) : null,
                count(array_unique(array_column($placed, 'year'))) > 1 ? Said::of('strategy_plans.matrix.not_the_same_year') : null,
            ])),
            'instead' => $this->ourOffers($who, $analysis->frame['by'] ?? 'category'),
        ];
    }

    /** @return array<string, mixed> our own sales by what they are of: growth, margin and share. It says nothing about any market */
    private function ourOffers(Knowledge $who, string $by): array
    {
        $now = GoalSpan::endingBy(GoalSpan::TWELVE_MONTHS, CarbonImmutable::parse($this->clock->today($who->company)->toDateString())->subDay());
        $ask = fn (DateRange $days, array $metrics) => $this->figures->ask($who->company, ['metrics' => $metrics, 'dimensions' => [$by], 'sort' => 'revenue', 'limit' => self::MOST_ROWS], $days);
        $here = $ask($now, ['revenue', 'margin_percent']);
        $before = $ask(GoalSpan::before(GoalSpan::TWELVE_MONTHS, $now), ['revenue']);
        $was = [];

        foreach ($before->rows as $row) {
            $was[json_encode($row['keys'])] = $row['metrics']['revenue']->decimal();
        }

        $whole = $here->totals['revenue'] ?? null;

        return [
            'said' => Said::of('strategy_plans.matrix.instead'), 'by' => $by, 'from' => $now->startDate(), 'to' => $now->endDate(),
            'why_none' => $here->rows !== [] ? null : ($whole instanceof Metric && ! $whole->isAvailable() ? $whole->explained() : Said::of('strategy_plans.matrix.no_sales')),
            'rows' => array_map(static fn (array $row): array => [
                'labels' => $row['labels'] ?? [], 'sales' => $row['metrics']['revenue'], 'margin' => $row['metrics']['margin_percent'],
                'growth' => GoalProgress::changePercent($was[json_encode($row['keys'])] ?? null, $row['metrics']['revenue']->decimal()),
                'share_of_our_sales' => $whole instanceof Metric ? GoalProgress::share($row['metrics']['revenue']->decimal(), $whole->decimal()) : null,
            ], $here->rows),
        ];
    }

    /**
     * @param  Collection<int, StrategyAnalysisItem>  $items
     * @return array<string, mixed>
     */
    private static function map(StrategyAnalysis $analysis, Collection $items): array
    {
        $parties = StrategyParty::query()->whereKey($items->map(static fn (StrategyAnalysisItem $one): mixed => $one->says['party_id'] ?? null)->filter()->all())->pluck('name', 'id');
        $axes = $analysis->frame['axes'] ?? [];
        $isWhole = static fn (StrategyAnalysisItem $one): bool => isset($one->says['x'], $one->says['y']);
        $point = static fn (StrategyAnalysisItem $one): array => ['item_id' => (int) $one->id, 'is_us' => $one->place === 'us', 'standing' => $one->standing, 'name' => $parties[$one->says['party_id'] ?? 0] ?? $one->text, 'x' => $one->says['x'] ?? null, 'y' => $one->says['y'] ?? null];

        return [
            'axes' => $axes, 'drawn' => $items->filter($isWhole)->map($point)->values()->all(), 'not_drawn' => $items->reject($isWhole)->map($point)->values()->all(),
            'missing' => array_values(array_filter([
                count($axes) === 2 ? null : Said::of('strategy_plans.map.no_axes'),
                $items->contains('place', 'us') ? null : Said::of('strategy_plans.map.we_are_missing'),
                $items->contains('place', 'party') ? null : Said::of('strategy_plans.map.nobody_beside_us'),
            ])),
        ];
    }

    /**
     * What each case would have made of the last twelve months, by the one engine that works out what if. It moves a
     * year that was measured, and says nothing of a year to come.
     *
     * @param  Collection<int, StrategyAnalysisItem>  $items
     * @return array<string, mixed>
     */
    private function cases(Knowledge $who, Collection $items, User $reader): array
    {
        $books = $this->books->of($who->company);
        $needs = [Permissions::STRATEGY_VIEW_FINANCE, Permissions::FINANCE_VIEW, Permissions::FINANCE_VIEW_SIMULATIONS];
        $why = match (true) {
            array_any($needs, static fn (string $one): bool => ! CompanyAuthority::holdsForEntity($reader, $one, (int) $who->company->id)) => Said::of('strategy_plans.problems.figure_not_shown'),
            $books->whyNotRead !== null => $books->whyNotRead,
            $books->whyNotAdded !== null => $books->whyNotAdded,
            $books->keptHere || $books->inOdoo === [] => Said::of('strategy_plans.cases.own_books'),
            $items->isEmpty() => Said::of('strategy_plans.missing.case'),
            default => null,
        };

        if ($why !== null) {
            return ['why_none' => $why, 'days' => null, 'baseline' => null, 'cases' => []];
        }

        $days = GoalSpan::endingBy(GoalSpan::TWELVE_MONTHS, CarbonImmutable::parse($this->clock->today($who->company)->toDateString())->subDay());
        $baseline = $this->simulation->baseline(MetricContext::from($this->companies, $days, $books->currency));

        return [
            'why_none' => null, 'days' => $days, 'note' => ['text' => SimulationEngine::BASIS, 'text_ar' => SimulationEngine::BASIS_AR], 'baseline' => $baseline,
            'cases' => $items->map(function (StrategyAnalysisItem $one) use ($baseline): array {
                $told = $this->simulation->under($baseline, array_map(static fn (array $lever): Assumption => Assumption::of($lever['lever'], (string) $lever['percent']), $one->says['levers']));

                return ['item_id' => (int) $one->id, 'name' => $one->text, 'scenario' => $told['scenario'], 'impact' => $told['impact'], 'break_even' => $told['break_even'], 'sensitivity' => $told['sensitivity'], 'warnings' => $told['warnings'] ?? []];
            })->values()->all(),
        ];
    }

    /**
     * The plan in force that holds the work an option names, where what was approved covers what is asked, and what is
     * to be said of it. An amount beyond it, in another currency or beside no amount is not approved with it.
     *
     * @param  Collection<int, StrategyPlan>  $inForce
     * @param  array<string, mixed>  $says
     * @return array{0: StrategyPlan|null, 1: Said}
     */
    private static function approval(Collection $inForce, array $says, int $of): array
    {
        $plan = isset($says['initiative_key']) ? $inForce->first(static fn (StrategyPlan $one): bool => (int) $one->id === $of) : null;
        $work = $plan?->inForce?->initiatives->first(static fn (StrategyInitiative $its): bool => $its->key === $says['initiative_key']);

        if ($work === null) {
            return [null, Said::of('strategy_plans.capital.not_approved')];
        }

        $with = ['plan' => $plan->name, 'version' => $plan->inForce->version];

        return match (true) {
            $work->budget_amount === null => [null, Said::of('strategy_plans.capital.approved_without_an_amount', $with)],
            $work->budget_currency !== $says['currency'] || BigDecimal::of($says['amount'])->isGreaterThan($work->budget_amount) => [null, Said::of('strategy_plans.capital.approved_another_amount', [...$with, 'amount' => InSentence::amount(BigDecimal::of($work->budget_amount)->strippedOfTrailingZeros().' '.$work->budget_currency)])],
            default => [$plan, Said::of('strategy_plans.capital.approved_with', $with)],
        };
    }

    /**
     * What money could be put to, side by side. Nothing here is decided and nothing is paid: an option is approved
     * with the plan its work stands in.
     *
     * @param  Collection<int, StrategyAnalysisItem>  $items
     * @return array<string, mixed>
     */
    private function money(Knowledge $who, StrategyAnalysis $analysis, Collection $items): array
    {
        $today = $this->clock->today($who->company)->toDateString();
        $cash = $this->figures->metric($who->company, 'cash', DateRange::of($today, $today));
        $limits = array_values(array_filter(array_map(static fn (Statement $one): ?array => is_array($one->value) && in_array($one->value['kind'] ?? null, ['budget', 'working_capital'], true) && isset($one->value['amount'], $one->value['currency']) ? $one->value : null, $who->limits())));
        $inForce = StrategyPlan::query()->with('inForce.initiatives')->where('state', StrategyPlan::IN_FORCE)->get();

        return [
            'cash' => $cash, 'limits' => $limits, 'note' => Said::of('strategy_plans.capital.nothing_is_paid'),
            'missing' => $items->isEmpty() ? [Said::of('strategy_plans.missing.option')] : [],
            'options' => $items->map(static function (StrategyAnalysisItem $one) use ($cash, $limits, $inForce, $analysis): array {
                $says = $one->says;
                $most = array_values(array_filter($limits, static fn (array $limit): bool => $limit['currency'] === $says['currency'] && BigDecimal::of($says['amount'])->isGreaterThan((string) $limit['amount'])));
                // A ceiling in another currency is not laid beside it either, so whether it is kept is not known.
                $notCompared = array_any($limits, static fn (array $limit): bool => $limit['currency'] !== $says['currency']);
                $base = $says['figures']['cases']['base']['figures'] ?? null;
                [$plan, $approval] = self::approval($inForce, $says, (int) ($says['plan_id'] ?? $analysis->strategy_plan_id));

                return [
                    'item_id' => (int) $one->id, 'name' => $one->text, 'use' => ['value' => $says['use'], 'label' => Said::of('strategy_plans.capital.uses.'.$says['use'])],
                    'amount' => $says['amount'], 'currency' => $says['currency'], 'basis' => ['value' => $says['basis'], 'label' => Said::of('strategy_plans.basis.'.$says['basis'])], 'source' => $says['source'] ?? null,
                    // An amount in another currency is not laid beside the cash, and nothing is concluded.
                    'is_more_than_the_cash' => $cash->metric->money()?->currency === $says['currency'] ? BigDecimal::of($says['amount'])->isGreaterThan((string) $cash->metric->decimal()) : null,
                    'is_more_than_a_limit' => $most !== [] ? true : ($notCompared ? null : false), 'figures' => $base === null ? null : array_intersect_key($base, array_flip(['net_cash', 'lowest_cash', 'payback_months', 'npv', 'irr', 'roi', 'profit'])),
                    'worst' => isset($says['figures']['cases']['worst']['figures']) ? array_intersect_key($says['figures']['cases']['worst']['figures'], array_flip(['net_cash', 'lowest_cash', 'npv'])) : null,
                    'feasibility' => $base === null ? Said::of('strategy_plans.capital.no_calculation') : null,
                    'approved_with' => $plan === null ? null : ['plan_id' => (int) $plan->id, 'plan' => $plan->name, 'version' => $plan->inForce->version],
                    'said' => $approval,
                ];
            })->values()->all(),
        ];
    }
}
