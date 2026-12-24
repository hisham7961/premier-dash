<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Planning;

use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\EntityClock;
use App\Domain\Access\Permissions;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Intelligence\Feasibility\ProjectEngine;
use App\Domain\Intelligence\Feasibility\ProjectPlan;
use App\Domain\Intelligence\Goals\GoalSpan;
use App\Domain\Money\Money;
use App\Domain\Strategy\Center\CompaniesInReach;
use App\Domain\Strategy\Evidence\EvidenceDesk;
use App\Domain\Strategy\Evidence\EvidenceDraft;
use App\Domain\Strategy\Evidence\EvidenceKind;
use App\Domain\Strategy\Figures\CompanyFigures;
use App\Domain\Strategy\Figures\Figure;
use App\Domain\Strategy\Figures\WhoseRates;
use App\Domain\Strategy\Profile\Knowledge;
use App\Domain\Strategy\Profile\Statement;
use App\Models\Budget;
use App\Models\StrategyEvidence;
use App\Models\StrategyInitiative;
use App\Models\StrategyKeyResult;
use App\Models\StrategyObjective;
use App\Models\StrategyPlanVersion;
use App\Models\User;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Writes the parts of a draft. A part that was sent takes the place of what stood there, line by line by its key;
 * a part that was not sent stays. What the writer may not see stays as well, and is not taken away unseen.
 *
 * It runs inside the transaction of {@see PlanDesk}, which holds the draft.
 */
final readonly class PlanWriting
{
    public const FRAME = ['name', 'language', 'summary', 'starts_on', 'ends_on', 'owner_id', 'countries', 'segment_keys', 'offer_keys', 'because', 'trade_off'];

    /** A line that rests on one of these says where it comes from. */
    public const NAMES_ITS_SOURCE = ['verified', 'quoted', 'observed'];

    private const PARTS = ['themes', 'assumptions', 'risks', 'objectives', 'initiatives'];

    public function __construct(private CompanyFigures $figures, private EvidenceDesk $evidence, private ProjectEngine $engine, private EntityClock $clock) {}

    /**
     * @param  array<string, mixed>  $says
     * @return list<string> what stands in the way. Nothing may be kept of it then
     */
    public function write(Knowledge $who, StrategyPlanVersion $draft, array $says, User $by): array
    {
        // Before a line of it is kept: nobody can be named who does not reach the company, or who was never there.
        $named = array_filter(Arr::dot($says), static fn (mixed $given, string|int $at): bool => $given !== null && preg_match('/(?:^|\.)(?:owner|person)_id$/', (string) $at) === 1, ARRAY_FILTER_USE_BOTH);

        if ($named !== [] && array_diff(array_map(intval(...), $named), CompaniesInReach::people((int) $who->company->id)) !== []) {
            return ['person_may_not_see_it'];
        }

        $draft->fill(Arr::only($says, self::FRAME));
        $problems = [];

        foreach (self::PARTS as $part) {
            if (array_key_exists($part, $says)) {
                $problems = [...$problems, ...match ($part) {
                    'themes' => $this->themes($draft, $says[$part]),
                    'assumptions' => $this->assumptions($who, $draft, $says[$part], $by),
                    'risks' => $this->risks($draft, $says[$part]),
                    'objectives' => $this->objectives($who, $draft, $says[$part], $by),
                    'initiatives' => $this->initiatives($who, $draft, $says[$part], $by),
                }];
            }
        }

        return $problems !== [] ? array_values(array_unique($problems)) : [...$this->hangsTogether($who, $draft)];
    }

    /** A copy of everything another version says, whoever may read it. */
    public static function copy(StrategyPlanVersion $from, StrategyPlanVersion $to): void
    {
        foreach (['objectives', 'keyResults', 'initiatives'] as $part) {
            foreach ($from->{$part}()->whateverItNeeds()->orderBy('position')->get() as $row) {
                $row->replicate()->fill(['strategy_plan_version_id' => $to->id])->save();
            }
        }
    }

    /**
     * @param  list<array<string, mixed>>  $given
     * @return list<string>
     */
    private function themes(StrategyPlanVersion $draft, array $given): array
    {
        $draft->themes = array_map(static fn (array $one): array => [
            'key' => self::key($one), 'name' => $one['name'], 'why' => $one['why'] ?? null, 'priority' => (int) ($one['priority'] ?? 2),
        ], $given);

        return [];
    }

    /**
     * What the plan takes for granted. One that is a figure is read again by every review.
     *
     * @param  list<array<string, mixed>>  $given
     * @return list<string>
     */
    private function assumptions(Knowledge $who, StrategyPlanVersion $draft, array $given, User $by): array
    {
        $company = (int) $who->company->id;
        $stood = array_column($draft->assumptions ?? [], null, 'key');
        $unseen = array_filter($stood, static fn (array $one): bool => ! Needed::holds($by, $one['needs'] ?? [], $company));
        $kept = $problems = [];

        foreach ($given as $one) {
            $key = self::key($one);
            $metric = $one['metric'] ?? null;
            $says = ['key' => $key, 'text' => $one['text'], 'basis' => $one['basis'] ?? 'assumed', 'source' => $one['source'] ?? null, 'evidence_ids' => array_values(array_map(intval(...), $one['evidence_ids'] ?? [])), 'needs' => []];

            if (isset($unseen[$key]) || ($metric !== null && ! in_array($one['over'] ?? null, MeasuredBy::exists($metric) ? MeasuredBy::spans($metric) : [], true))) {
                $problems[] = isset($unseen[$key]) ? 'part_not_shown' : 'span_does_not_fit';

                continue;
            }

            $problems[] = in_array($says['basis'], self::NAMES_ITS_SOURCE, true) && blank($says['source']) && $says['evidence_ids'] === [] && $metric === null ? 'needs_a_source' : null;
            $problems[] = $says['evidence_ids'] !== [] && StrategyEvidence::query()->whereKey($says['evidence_ids'])->count() !== count(array_unique($says['evidence_ids'])) ? 'evidence_not_found' : null;

            // A figure nobody said what to expect of cannot be watched.
            if ($metric !== null && (blank($one['expected'] ?? null) || blank($one['tolerance'] ?? null))) {
                $problems[] = 'expected_is_missing';

                continue;
            }

            if ($metric !== null) {
                $figure = $this->read($who, $metric, $one['over'], $this->clock->today($who->company));
                $was = $stood[$key] ?? null;
                $isTheSame = $was !== null && [$was['metric'] ?? null, $was['over'] ?? null] === [$metric, $one['over']];
                $problems[] = Needed::holds($by, $figure->needs, $company) ? null : 'figure_not_shown';
                $says = [...$says, 'metric' => $metric, 'over' => $one['over'], 'expected' => (string) $one['expected'], 'tolerance' => (string) $one['tolerance'],
                    // What it was when it was written down is part of the assumption, and is not read again with every save.
                    'was' => $isTheSame ? $was['was'] : $figure->metric->toKept(), 'was_on' => $isTheSame ? $was['was_on'] : $figure->days->endDate(), 'needs' => $figure->needs];
            }

            $kept[$key] = $says;
        }

        $draft->assumptions = array_values($unseen + $kept);

        return array_values(array_filter($problems));
    }

    /**
     * @param  list<array<string, mixed>>  $given
     * @return list<string>
     */
    private function risks(StrategyPlanVersion $draft, array $given): array
    {
        $draft->risks = array_map(static fn (array $one): array => [
            'key' => self::key($one), 'text' => $one['text'], 'likelihood' => $one['likelihood'] ?? null, 'effect' => $one['effect'] ?? null, 'answer' => $one['answer'] ?? null, 'person_id' => $one['person_id'] ?? null,
        ], $given);

        return [];
    }

    /**
     * @param  list<array<string, mixed>>  $given
     * @return list<string>
     */
    private function objectives(Knowledge $who, StrategyPlanVersion $draft, array $given, User $by): array
    {
        $its = ['legal_entity_id' => $draft->legal_entity_id, 'strategy_plan_version_id' => $draft->id];
        $stood = $draft->keyResults()->whateverItNeeds()->get()->keyBy('key');
        $open = $draft->keyResults()->pluck('key')->flip();
        $unseen = $stood->reject(static fn (StrategyKeyResult $one): bool => $open->has($one->key));
        $problems = [];
        $keys = [];

        foreach ($given as $at => $one) {
            $keys[] = $key = self::key($one);
            StrategyObjective::query()->updateOrCreate([...$its, 'key' => $key], [
                'name' => $one['name'], 'position' => $at, 'theme_key' => $one['theme_key'] ?? null, 'why' => $one['why'] ?? null, 'due_on' => $one['due_on'] ?? null, 'person_id' => $one['person_id'] ?? null,
            ]);

            foreach ($one['key_results'] ?? [] as $place => $result) {
                $resultKey = self::key($result);

                if ($unseen->has($resultKey)) {
                    return ['part_not_shown'];
                }

                [$columns, $wrong] = $this->keyResult($who, $result, $stood->get($resultKey), $by);
                $problems = [...$problems, ...$wrong];

                if ($wrong === []) {
                    StrategyKeyResult::query()->updateOrCreate([...$its, 'key' => $resultKey], [...$columns, 'objective_key' => $key, 'position' => $place]);
                    $stood->forget($resultKey);
                }
            }
        }

        // Whoever takes an objective away has to see all that hangs on it.
        if ($unseen->contains(static fn (StrategyKeyResult $one): bool => ! in_array($one->objective_key, $keys, true))) {
            return ['part_not_shown'];
        }

        StrategyKeyResult::query()->whereKey($stood->diffKeys($unseen)->modelKeys())->delete();
        $draft->objectives()->whereNotIn('key', $keys)->delete();

        return $problems;
    }

    /**
     * @param  array<string, mixed>  $says
     * @return array{0: array<string, mixed>, 1: list<string>}
     */
    private function keyResult(Knowledge $who, array $says, ?StrategyKeyResult $stood, User $by): array
    {
        $today = $this->clock->today($who->company);
        $on = CarbonImmutable::parse($says['baseline_on'] ?? $stood?->baseline_on?->toDateString() ?? $today->toDateString());
        $both = ['name' => $says['name'], 'target' => $says['target'], 'target_on' => $says['target_on'], 'person_id' => $says['person_id'] ?? null, 'note' => $says['note'] ?? null, 'measure' => $says['measure']];
        $problems = array_values(array_filter([
            $on->isAfter(CarbonImmutable::parse($today->toDateString())) ? 'baseline_is_to_come' : null,
            CarbonImmutable::parse($says['target_on'])->isBefore($on) ? 'target_before_baseline' : null,
        ]));

        if ($says['measure'] === StrategyKeyResult::COUNTED) {
            $value = $says['baseline'] ?? null;
            $currency = $says['currency'] ?? null;

            return [[...$both, 'metric' => null, 'over' => GoalSpan::DAY, 'better' => $says['better'] ?? StrategyKeyResult::UP, 'unit' => $says['unit'], 'currency' => $currency,
                'baseline' => $value === null ? null : self::counted((string) $value, $currency)->toKept(), 'baseline_on' => $on->toDateString(), 'strategy_evidence_id' => null, 'needs' => $currency === null ? [] : [Permissions::STRATEGY_VIEW_FINANCE]], $problems];
        }

        $metric = (string) $says['metric'];

        if (! MeasuredBy::exists($metric)) {
            return [[], ['no_such_figure']];
        }

        if (! in_array($says['over'] ?? null, MeasuredBy::spans($metric), true)) {
            return [[], ['span_does_not_fit']];
        }

        $needs = $this->figures->needs($who->company, [$metric]);

        if (! Needed::holds($by, $needs, (int) $who->company->id)) {
            return [[], ['figure_not_shown']];
        }

        // Where it began is not read afresh with every save, or it would move with the books.
        $isTheSame = $stood !== null && [$stood->metric, $stood->over] === [$metric, $says['over']]
            && (! isset($says['baseline_on']) || $stood->baseline_on?->toDateString() === $says['baseline_on']);

        if ($isTheSame) {
            $began = Arr::only($stood->getAttributes(), ['baseline_on', 'strategy_evidence_id', 'unit', 'currency']) + ['baseline' => $stood->baseline];
        } else {
            $figure = $this->read($who, $metric, $says['over'], $on);
            $began = [
                'baseline' => $figure->metric->toKept(), 'baseline_on' => $figure->days->endDate(), 'unit' => MeasuredBy::unit($metric), 'currency' => $figure->metric->money()?->currency,
                'strategy_evidence_id' => $figure->metric->isAvailable() ? $this->evidence->keep($who->company, EvidenceDraft::ofFigure($figure))->id : null,
            ];
        }

        return [[...$both, ...$began, 'metric' => $metric, 'over' => $says['over'], 'better' => $says['better'] ?? (MeasuredBy::moreIsBetter($metric) ? StrategyKeyResult::UP : StrategyKeyResult::DOWN), 'needs' => $needs], $problems];
    }

    /**
     * @param  list<array<string, mixed>>  $given
     * @return list<string>
     */
    private function initiatives(Knowledge $who, StrategyPlanVersion $draft, array $given, User $by): array
    {
        $its = ['legal_entity_id' => $draft->legal_entity_id, 'strategy_plan_version_id' => $draft->id];
        $problems = [];
        $keys = [];

        // What the work costs would be lost with a save by somebody who was not shown it.
        if (PlanStanding::statesMoney($draft) && ! PlanStanding::showsMoney($by, (int) $draft->legal_entity_id)) {
            return ['part_not_shown'];
        }

        foreach ($given as $at => $one) {
            $keys[] = $key = self::key($one);
            $budget = $one['budget'] ?? null;
            $project = isset($one['project']) ? $this->engine->work(ProjectPlan::of($one['project']), WhoseRates::of((int) $draft->legal_entity_id)) : null;
            $problems[] = $budget !== null && in_array($budget['basis'], self::NAMES_ITS_SOURCE, true) && blank($budget['source'] ?? null) ? 'needs_a_source' : null;
            $problems[] = array_any($one['project']['lines'] ?? [], static fn (array $line): bool => in_array($line['basis'] ?? null, self::NAMES_ITS_SOURCE, true) && blank($line['source'] ?? null)) ? 'needs_a_source' : null;
            $problems[] = isset($one['budget_id']) && ! self::budgetsFor($who, $by)->whereKey((int) $one['budget_id'])->exists() ? 'budget_not_found' : null;

            if (array_filter($problems) !== []) {
                continue;
            }

            StrategyInitiative::query()->updateOrCreate([...$its, 'key' => $key], [
                'name' => $one['name'], 'position' => $at, 'person_id' => $one['person_id'] ?? null, 'theme_key' => $one['theme_key'] ?? null, 'objective_keys' => array_values($one['objective_keys'] ?? []),
                'what' => $one['what'] ?? null, 'starts_on' => $one['starts_on'] ?? null, 'due_on' => $one['due_on'] ?? null, 'country' => $one['country'] ?? null,
                'budget_amount' => $budget['amount'] ?? null, 'budget_currency' => $budget['currency'] ?? null, 'budget_basis' => $budget['basis'] ?? null, 'budget_source' => $budget['source'] ?? null, 'budget_id' => $one['budget_id'] ?? null,
                'means' => array_values($one['means'] ?? []), 'waits_for' => array_values($one['waits_for'] ?? []),
                'milestones' => array_map(static fn (array $stone): array => ['key' => self::key($stone), 'name' => $stone['name'], 'on' => $stone['on']], $one['milestones'] ?? []),
                'project' => $project?->plan, 'figures' => $project, 'engine_version' => $project?->engineVersion,
            ]);
        }

        $draft->initiatives()->whereNotIn('key', $keys)->delete();

        return array_values(array_filter($problems));
    }

    /**
     * Everything that names something else names something that is there.
     *
     * @return list<string>
     */
    private function hangsTogether(Knowledge $who, StrategyPlanVersion $draft): array
    {
        $company = (int) $draft->legal_entity_id;
        $themes = array_column($draft->themes ?? [], 'key');
        /** @var Collection<string, StrategyObjective> $objectives */
        $objectives = $draft->objectives()->whateverItNeeds()->get()->keyBy('key');
        $results = $draft->keyResults()->whateverItNeeds()->get();
        /** @var Collection<string, StrategyInitiative> $initiatives */
        $initiatives = $draft->initiatives()->whateverItNeeds()->get()->keyBy('key');
        $people = $objectives->pluck('person_id')->merge($results->pluck('person_id'))->merge($initiatives->pluck('person_id'))->merge(array_column($draft->risks ?? [], 'person_id'))->push($draft->owner_id)->filter()->unique();
        [$from, $to] = [$draft->starts_on?->toDateString(), $draft->ends_on?->toDateString()];
        $isOutside = static fn (?string $day): bool => $day !== null && ($from !== null && $day < $from || $to !== null && $day > $to);
        $known = static fn (array $statements): array => array_map(static fn (Statement $one): string => $one->key, $statements);
        $all = [...$themes, ...$objectives->keys(), ...$results->pluck('key'), ...$initiatives->keys(), ...array_column($draft->risks ?? [], 'key'), ...array_column($draft->assumptions ?? [], 'key')];

        return array_values(array_filter([
            $from !== null && $to !== null && $from >= $to ? 'days_not_in_order' : null,
            count($all) !== count(array_unique($all)) ? 'key_stands_twice' : null,
            $objectives->contains(static fn (StrategyObjective $one): bool => $one->theme_key !== null && ! in_array($one->theme_key, $themes, true))
                || $initiatives->contains(static fn (StrategyInitiative $one): bool => $one->theme_key !== null && ! in_array($one->theme_key, $themes, true)) ? 'theme_not_there' : null,
            $initiatives->contains(static fn (StrategyInitiative $one): bool => array_diff($one->objective_keys, $objectives->keys()->all()) !== []) ? 'objective_not_there' : null,
            $initiatives->contains(static fn (StrategyInitiative $one): bool => array_diff($one->waits_for, $initiatives->keys()->all()) !== []) ? 'initiative_not_there' : null,
            Roadmap::goesInCircles($initiatives) ? 'waits_for_itself' : null,
            $objectives->contains(static fn (StrategyObjective $one): bool => $isOutside($one->due_on?->toDateString()))
                || $results->contains(static fn (StrategyKeyResult $one): bool => $isOutside($one->target_on->toDateString()))
                || $initiatives->contains(static fn (StrategyInitiative $one): bool => $isOutside($one->starts_on?->toDateString()) || $isOutside($one->due_on?->toDateString()) || array_any($one->milestones, static fn (array $stone): bool => $isOutside($stone['on']))) ? 'day_outside_the_plan' : null,
            array_diff($draft->segment_keys ?? [], $known($who->segments())) !== [] || array_diff($draft->offer_keys ?? [], $known($who->offers())) !== [] ? 'not_in_the_profile' : null,
            User::query()->with(['role', 'permissionOverrides'])->whereKey($people)->get()->filter(static fn (User $one): bool => CompanyAuthority::holdsForEntity($one, Permissions::STRATEGY_VIEW, $company))->count() !== $people->count() ? 'person_may_not_see_it' : null,
        ]));
    }

    private function read(Knowledge $who, string $metric, string $over, CarbonImmutable $day): Figure
    {
        return $this->figures->metric($who->company, $metric, GoalSpan::endingBy($over, $over === GoalSpan::DAY ? $day : $day->min($this->clock->today($who->company)->subDay())));
    }

    public static function counted(string $value, ?string $currency): Metric
    {
        return Metric::ok($currency === null ? BigDecimal::of($value) : Money::of($value, $currency));
    }

    /** @return Builder<Budget> the budgets of the product this reader may hang work on */
    public static function budgetsFor(Knowledge $who, User $by): Builder
    {
        return Budget::query()->whereIn('company_id', CompanyAuthority::holdsForEntity($by, Permissions::TARGETS_VIEW, (int) $who->company->id) ? CompanyAuthority::companiesBehind((int) $who->company->id) : []);
    }

    /** @param  array<string, mixed>  $one */
    private static function key(array $one): string
    {
        return (string) ($one['key'] ?? strtolower((string) Str::ulid()));
    }

    /** Whether evidence can carry a claim that something was published or seen: a paper or a public page, and not somebody's word. */
    public static function isShown(StrategyEvidence $one): bool
    {
        return in_array($one->kind, [EvidenceKind::PUBLIC_OBSERVATION, EvidenceKind::DOCUMENT], true);
    }
}
