<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Planning;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\EntityClock;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Intelligence\Goals\GoalSpan;
use App\Domain\Strategy\Center\Changes;
use App\Domain\Strategy\Contracts\Change;
use App\Domain\Strategy\Contracts\Turn;
use App\Domain\Strategy\Evidence\EvidenceDesk;
use App\Domain\Strategy\Evidence\EvidenceDraft;
use App\Domain\Strategy\Evidence\EvidenceKind;
use App\Domain\Strategy\Figures\CompanyFigures;
use App\Domain\Strategy\Figures\Figure;
use App\Domain\Strategy\Profile\Knowledge;
use App\Domain\Strategy\Said;
use App\Domain\Strategy\Standing;
use App\Models\StrategyEvidence;
use App\Models\StrategyInitiative;
use App\Models\StrategyKeyResult;
use App\Models\StrategyPlan;
use App\Models\StrategyPlanReading;
use App\Models\StrategyPlanStep;
use App\Models\StrategyPlanVersion;
use App\Models\User;
use Carbon\CarbonImmutable;

/**
 * How far a plan in force has come. It is noted beside the plan and changes nothing of it, so nobody has to
 * approve that something is late.
 */
final readonly class PlanProgress
{
    /** What a piece of work of a plan is called among the tasks. */
    public const TASK = 'strategy.plans.initiative';

    public function __construct(private CompanyFigures $figures, private EvidenceDesk $evidence, private EntityClock $clock, private Changes $changes, private AuditLogger $audit) {}

    /**
     * @param  array{initiative: string, milestone?: string|null, state: string, on: string, note?: string|null}  $says
     * @return list<string>
     */
    public function step(Knowledge $who, StrategyPlan $plan, array $says, User $by): array
    {
        $its = $plan->inForce?->initiatives()->where('key', $says['initiative'])->first();
        $problems = $this->whyNot($who, $plan, $says['on']);

        if (! $its instanceof StrategyInitiative || (isset($says['milestone']) && ! in_array($says['milestone'], array_column($its->milestones, 'key'), true))) {
            $problems[] = 'initiative_not_there';
        }

        if ($problems !== []) {
            return $problems;
        }

        StrategyPlanStep::query()->create([
            'legal_entity_id' => $plan->legal_entity_id, 'strategy_plan_id' => $plan->id, 'initiative_key' => $its->key, 'milestone_key' => $says['milestone'] ?? null,
            'state' => $says['state'], 'on_day' => $says['on'], 'note' => $says['note'] ?? null, 'noted_by' => $by->id, 'needs' => $its->needs, 'created_at' => now(),
        ]);
        $this->audit->log('strategy.plan.step', $plan, ['initiative' => $its->key, 'state' => $says['state']], actor: $by);
        $this->changes->tell($who->company, new Change(Change::PLAN, now()->toImmutable(), 'strategy_plans', (int) $plan->id, ['progress']));

        return [];
    }

    /**
     * What a person counted for a key result no engine measures.
     *
     * @param  array{key_result: string, value: string, on: string, note?: string|null}  $says
     * @return list<string>
     */
    public function count(Knowledge $who, StrategyPlan $plan, array $says, User $by): array
    {
        $result = $plan->inForce?->keyResults()->where('key', $says['key_result'])->first();
        $problems = [...$this->whyNot($who, $plan, $says['on']), ...($result?->measure === StrategyKeyResult::COUNTED ? [] : [$result === null ? 'key_result_not_there' : 'an_engine_measures_it'])];

        if ($problems !== []) {
            return $problems;
        }

        $evidence = $this->evidence->keep($who->company, new EvidenceDraft(
            EvidenceKind::STATEMENT, ['text' => $says['note'] ?? $result->name, 'by' => (int) $by->id], Standing::OWNER_STATED,
            Said::of('strategy_plans.counted', ['name' => $result->name, 'unit' => (string) $result->unit]), $says['value'], $result->unit, $result->currency, happenedFrom: $says['on'],
        ));
        $this->keep($plan, $result, $says['on'], PlanWriting::counted($says['value'], $result->currency)->toKept(), $evidence, $by, $says['note'] ?? null);
        $this->audit->log('strategy.plan.counted', $plan, ['key_result' => $result->key, 'on' => $says['on']], actor: $by);
        $this->changes->tell($who->company, new Change(Change::PLAN, now()->toImmutable(), 'strategy_plans', (int) $plan->id, ['progress']));

        return [];
    }

    /**
     * Reads every key result of a plan that an engine measures and that has a new span or a new week.
     *
     * @return array{read: int, unknown: int, is_over?: true}
     */
    public function read(Knowledge $who, StrategyPlan $plan, Turn|\DateTimeInterface $until): array
    {
        $told = ['read' => 0, 'unknown' => 0];
        $version = $plan->inForce()->whateverItNeeds()->first();

        foreach ($version?->keyResults()->whateverItNeeds()->where('measure', StrategyKeyResult::METRIC)->orderBy('position')->get() ?? [] as $result) {
            $today = CarbonImmutable::parse($this->clock->today($who->company)->toDateString());
            $targetOn = CarbonImmutable::parse($result->target_on);
            // The span a goal is judged by is read even where nobody looked in the month after it.
            $spans = [
                ...($today->isAfter($targetOn) && $result->over !== GoalSpan::DAY ? [GoalSpan::endingBy($result->over, $targetOn)] : []), GoalSpan::endingBy($result->over, $result->over === GoalSpan::DAY ? $today : $today->subDay()),
            ];

            foreach ($spans as $span) {
                if (Turn::isOver($until)) {
                    $told['is_over'] = true;

                    break 2;
                }

                if (self::isRead($plan, $result, $span, $today)) {
                    continue;
                }

                $figure = $this->figures->metric($who->company, $result->metric, $span);
                $told['read']++;

                // What nobody knows is no reading. The span is looked at again tomorrow.
                if (! $figure->metric->isAvailable()) {
                    $told['unknown']++;

                    continue;
                }

                $this->keep($plan, $result, $span->endDate(), $figure->metric->toKept(), $this->evidence->keep($who->company, EvidenceDraft::ofFigure($figure)), null, null, $figure);
            }
        }

        return $told;
    }

    /** Whether a span was read already, or for something that stands on a day whether this week was. */
    private static function isRead(StrategyPlan $plan, StrategyKeyResult $result, DateRange $span, CarbonImmutable $today): bool
    {
        return StrategyPlanReading::query()->whateverItNeeds()->where('strategy_plan_id', $plan->id)->where('key_result_key', $result->key)->where('measured', self::measured($result))
            ->when($result->over === GoalSpan::DAY, static fn ($its) => $its->where('on_day', '>', $today->subWeek()->toDateString()), static fn ($its) => $its->where('on_day', $span->endDate()))->exists();
    }

    /** What is measured by a key result, so that readings of something else are told apart from it. */
    public static function measured(StrategyKeyResult $result): string
    {
        return $result->measure === StrategyKeyResult::METRIC ? $result->metric.':'.$result->over : 'counted:'.mb_strtolower((string) $result->unit).':'.$result->currency;
    }

    /** @return array<string, array{state: string, on: string, note: string|null, by: string|null}> the newest word on each initiative, and on each milestone as `initiative/milestone` */
    public static function newest(StrategyPlan $plan): array
    {
        $told = [];

        foreach (StrategyPlanStep::query()->with('notedBy')->where('strategy_plan_id', $plan->id)->orderBy('on_day')->orderBy('id')->get() as $one) {
            $told[$one->initiative_key.($one->milestone_key === null ? '' : '/'.$one->milestone_key)] = ['state' => $one->state, 'on' => $one->on_day->toDateString(), 'note' => $one->note, 'by' => $one->notedBy?->name];
        }

        return $told;
    }

    /** @return list<string> */
    private function whyNot(Knowledge $who, StrategyPlan $plan, string $day): array
    {
        return array_values(array_filter([
            $plan->state !== StrategyPlan::IN_FORCE ? 'nothing_in_force' : null,
            $this->clock->isYetToCome($who->company, $day) ? 'day_to_come' : null,
        ]));
    }

    /** @param  array<string, mixed>  $kept */
    private function keep(StrategyPlan $plan, StrategyKeyResult $result, string $on, array $kept, StrategyEvidence $evidence, ?User $by, ?string $note, ?Figure $figure = null): void
    {
        StrategyPlanReading::query()->create([
            'legal_entity_id' => $plan->legal_entity_id, 'strategy_plan_id' => $plan->id, 'key_result_key' => $result->key, 'measured' => self::measured($result), 'on_day' => $on,
            'figure' => $kept, 'strategy_evidence_id' => $evidence->id, 'noted_by' => $by?->id, 'note' => $note, 'needs' => $figure?->needs ?? $result->needs, 'created_at' => now(),
        ]);
    }

    /** Whether a version has begun to be followed at all. */
    public static function isFollowed(StrategyPlanVersion $version): bool
    {
        return in_array($version->state, [StrategyPlanVersion::IN_FORCE, StrategyPlanVersion::REPLACED], true);
    }
}
