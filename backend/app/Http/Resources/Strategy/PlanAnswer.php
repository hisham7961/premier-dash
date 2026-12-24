<?php

declare(strict_types=1);

namespace App\Http\Resources\Strategy;

use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\EntityClock;
use App\Domain\Access\Permissions;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Intelligence\Goals\GoalProgress;
use App\Domain\Money\Money;
use App\Domain\Strategy\Planning\GoalsMeasured;
use App\Domain\Strategy\Planning\InSentence;
use App\Domain\Strategy\Planning\MeasuredBy;
use App\Domain\Strategy\Planning\NamedInProfile;
use App\Domain\Strategy\Planning\Needed;
use App\Domain\Strategy\Planning\PlanApproval;
use App\Domain\Strategy\Planning\PlanFromQuestion;
use App\Domain\Strategy\Planning\PlanProgress;
use App\Domain\Strategy\Planning\PlanStanding;
use App\Domain\Strategy\Planning\Roadmap;
use App\Domain\Strategy\Ports\LegalStanding;
use App\Domain\Strategy\Profile\Knowledge;
use App\Domain\Strategy\Said;
use App\Models\Approval;
use App\Models\StrategyInitiative;
use App\Models\StrategyKeyResult;
use App\Models\StrategyObjective;
use App\Models\StrategyPlan;
use App\Models\StrategyPlanReview;
use App\Models\StrategyPlanStep;
use App\Models\StrategyPlanVersion;
use App\Models\User;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/** What is told of a plan. A coded value goes with its words, and what a reader may not see is counted and not shown. */
final readonly class PlanAnswer
{
    public function __construct(private GoalsMeasured $scorecard, private PlanStanding $standing, private EntityClock $clock) {}

    /** @return array<string, mixed> one line of the list, by the last readings and without asking the books */
    public function row(Knowledge $who, StrategyPlan $plan, User $reader): array
    {
        $shown = $plan->inForce ?? $plan->versions()->orderByRaw("case state when 'left' then 1 else 0 end")->orderByDesc('version')->first();
        $steps = $plan->inForce === null ? [] : PlanProgress::newest($plan);
        $line = $plan->inForce === null ? [] : Roadmap::of($plan->inForce->initiatives()->get()->keyBy('key'), $steps, $this->clock->today($who->company)->toDateString());

        return [
            'id' => (int) $plan->id, 'name' => $plan->name, 'state' => self::coded('states', $plan->state),
            'instead_of' => $plan->insteadOf === null ? null : ['id' => (int) $plan->insteadOf->id, 'name' => $plan->insteadOf->name],
            'question' => $plan->question['question'] ?? null, 'started_by' => $plan->startedBy?->name, 'started_at' => $plan->created_at?->toIso8601String(),
            'version_in_force' => $plan->inForce?->version, 'shown' => $shown === null ? null : [
                'version' => $shown->version, 'state' => self::coded('version_states', $shown->state), 'summary' => $shown->summary, 'starts_on' => self::day($shown->starts_on), 'ends_on' => self::day($shown->ends_on),
                'owner' => self::person($shown->owner), 'countries' => $shown->countries ?? [], 'objectives' => $shown->objectives()->count(), 'initiatives' => $shown->initiatives()->count(), 'budget' => PlanStanding::showsMoney($reader, (int) $plan->legal_entity_id) ? PlanStanding::budget($shown) : null,
            ],
            'drafts' => $plan->versions()->where('state', StrategyPlanVersion::DRAFT)->count(), 'waiting_version' => $plan->versions()->where('state', StrategyPlanVersion::WAITING)->value('version'),
            'results' => $plan->inForce === null ? null : self::counted($this->scorecard->standing($who, $plan->inForce, $plan->inForce->keyResults()->get())['counts']),
            'late' => count(array_filter($line, static fn (array $one): bool => $one['is_late'])),
            'has_open_review' => StrategyPlanReview::query()->where('strategy_plan_id', $plan->id)->where('state', StrategyPlanReview::OPEN)->exists(),
            'ended' => $plan->state !== StrategyPlan::ENDED ? null : ['by' => $plan->decidedBy?->name, 'at' => $plan->decided_at?->toIso8601String(), 'because' => $plan->decided_because],
        ];
    }

    /**
     * One version whole.
     *
     * @param  array<string, LegalStanding>  $law
     * @return array<string, mixed>
     */
    public function version(Knowledge $who, StrategyPlan $plan, StrategyPlanVersion $version, array $law, User $reader): array
    {
        $company = (int) $version->legal_entity_id;
        $holds = static fn (string $permission): bool => CompanyAuthority::holdsForEntity($reader, $permission, $company);
        $results = $version->keyResults()->with('person')->orderBy('position')->get();
        $people = User::query()->withTrashed()->whereKey(array_values(array_filter(array_column($version->risks, 'person_id'))))->get()->keyBy('id')->all();
        $money = PlanStanding::showsMoney($reader, $company);
        $isWhole = PlanApproval::isShownWhole($version, $reader);
        $asked = $version->state === StrategyPlanVersion::WAITING && $version->approval?->status === Approval::PENDING ? $version->approval : null;

        return [
            'version' => $version->version, 'state' => self::coded('version_states', $version->state), 'origin' => self::coded('origins', $version->origin), 'written_on' => $version->writtenOn?->version,
            'revision' => $version->revision, ...$version->only(['name', 'language', 'summary', 'because', 'trade_off']),
            'starts_on' => self::day($version->starts_on), 'ends_on' => self::day($version->ends_on), 'owner' => self::person($version->owner), 'countries' => $version->countries ?? [], 'segment_keys' => $version->segment_keys ?? [], 'offer_keys' => $version->offer_keys ?? [],
            'segments' => NamedInProfile::of($who, $version->segment_keys), 'offers' => NamedInProfile::of($who, $version->offer_keys),
            'themes' => $version->themes,
            'assumptions' => array_map(self::assumption(...), Needed::for($version->assumptions, $reader, $company)), 'risks' => array_map(static fn (array $one): array => [...$one, 'person' => self::person($people[$one['person_id'] ?? 0] ?? null)], $version->risks),
            'objectives' => $version->objectives()->with('person')->orderBy('position')->get()->map(static fn (StrategyObjective $one): array => [
                ...$one->only(['key', 'name', 'theme_key', 'why']), 'due_on' => self::day($one->due_on), 'person' => self::person($one->person),
                'key_results' => $results->where('objective_key', $one->key)->map(self::keyResult(...))->values()->all(),
            ])->all(),
            'initiatives' => $version->initiatives()->with('person')->orderBy('position')->get()->map(static fn (StrategyInitiative $one): array => self::initiative($one, $money, $results))->all(),
            'budget' => $money ? PlanStanding::budget($version) : null, 'steps' => PlanFromQuestion::told($version->steps ?? [], $reader, $company), 'question' => $version->origin === StrategyPlanVersion::FROM_A_QUESTION ? self::question($plan, $version, $reader, $company) : null,
            'reasons' => self::points($version->reasons, $reader, $company),
            'law' => $law, 'open' => $this->standing->open($who, $plan, $version, $law), 'withheld' => ! $isWhole,
            'made_by' => $version->madeBy?->name, 'made_at' => $version->created_at?->toIso8601String(), 'submitted_by' => $version->submittedBy?->name, 'submitted_at' => $version->submitted_at?->toIso8601String(),
            'decided_by' => $version->decidedBy?->name, 'decided_at' => $version->decided_at?->toIso8601String(), 'decision_note' => $version->approval?->decision_note,
            'read_out_of_profile' => $version->profile_version_id === null ? null : (int) $version->profile_version_id,
            // What a yes is given to. It goes back with the yes, so that nobody approves what they did not read.
            'digest' => $asked === null || ! $isWhole ? null : $asked->payload_digest,
            'may' => [
                'write' => $version->state === StrategyPlanVersion::DRAFT && $holds(Permissions::STRATEGY_PREPARE), 'withdraw' => $asked !== null && (int) $asked->requested_by === (int) $reader->id,
                'answer' => $asked !== null && $isWhole && $holds(Permissions::STRATEGY_APPROVE), 'is_among_its_writers' => in_array((int) $reader->id, $version->writers, true),
            ],
        ];
    }

    /** @return list<array<string, mixed>> */
    public function versions(StrategyPlan $plan): array
    {
        return $plan->versions()->with(['madeBy', 'decidedBy', 'writtenOn'])->orderByDesc('version')->get()->map(static fn (StrategyPlanVersion $one): array => [
            'version' => $one->version, 'state' => self::coded('version_states', $one->state), 'origin' => self::coded('origins', $one->origin), 'written_on' => $one->writtenOn?->version, 'because' => $one->because,
            'made_by' => $one->madeBy?->name, 'made_at' => $one->created_at?->toIso8601String(), 'decided_by' => $one->decidedBy?->name, 'decided_at' => $one->decided_at?->toIso8601String(),
        ])->all();
    }

    /** @return array{lines: list<array<string, mixed>>, withheld: int, note: Said} */
    public function scorecard(Knowledge $who, StrategyPlanVersion $version): array
    {
        $lines = $this->scorecard->of($who, $version);

        return [
            'lines' => array_map(static function (array $line): array {
                $progress = $line['progress'];

                return [
                    ...self::keyResult($line['result']), 'state' => self::coded('progress', $progress->state), 'actual' => $line['actual'], 'days' => $line['days'], 'parts' => $line['figure'] === null ? [] : $line['figure']->parts,
                    'expected_now' => $progress->expectedNow, 'variance' => $progress->variance, 'left' => $progress->left, 'reached_percent' => $progress->reachedPercent,
                    'trend' => $progress->trend, 'is_getting_better' => $progress->isGettingBetter, 'forecast' => $line['forecast'], 'forecast_against_target' => $progress->forecastAgainstTarget, 'later' => $line['later'],
                    // An old reading is shown with its day, and is not told as how things stand.
                    'why_not_known' => $progress->state === GoalProgress::NOT_KNOWN && $line['days'] !== null && $line['actual']->isAvailable() ? Said::of('strategy_plans.last_looked_at', ['day' => InSentence::day($line['days']->endDate())]) : null,
                    'readings' => $line['readings'],
                ];
            }, $lines),
            'withheld' => $version->keyResults()->whateverItNeeds()->count() - count($lines), 'note' => Said::of('strategy_plans.a_target_is_no_forecast'),
        ];
    }

    /** @return array{lines: list<array<string, mixed>>, withheld: int, today: string} */
    public function roadmap(Knowledge $who, StrategyPlan $plan, StrategyPlanVersion $version, User $reader): array
    {
        $money = PlanStanding::showsMoney($reader, (int) $version->legal_entity_id);
        $steps = PlanProgress::isFollowed($version) ? PlanProgress::newest($plan) : [];
        $initiatives = $version->initiatives()->with('person')->get()->keyBy('key');
        $results = $version->keyResults()->get();
        $today = $this->clock->today($who->company)->toDateString();

        return [
            'lines' => array_map(static function (array $one) use ($initiatives, $steps, $today, $money, $results): array {
                $its = self::initiative($initiatives[$one['key']], $money, $results, isLine: true);
                // Of work that is done or dropped nothing is late any more.
                $isOver = in_array($steps[$one['key']]['state'] ?? null, [StrategyPlanStep::DONE, StrategyPlanStep::DROPPED], true);
                $its['milestones'] = array_map(static function (array $stone) use ($one, $steps, $today, $isOver): array {
                    $step = $steps[$one['key'].'/'.$stone['key']] ?? null;

                    return [...$stone, 'step' => self::step($step), 'is_late' => ! $isOver && ($step['state'] ?? null) !== StrategyPlanStep::DONE && $stone['on'] < $today];
                }, $its['milestones']);

                return [...$its, 'order' => $one['order'], 'is_late' => $one['is_late'], 'conflicts' => $one['conflicts'], 'step' => self::step($steps[$one['key']] ?? null)];
            }, Roadmap::of($initiatives, $steps, $today)),
            'withheld' => $version->initiatives()->whateverItNeeds()->count() - $initiatives->count(), 'today' => $today,
        ];
    }

    /** @return array<string, mixed> */
    public static function review(StrategyPlanReview $review, User $reader): array
    {
        $company = (int) $review->legal_entity_id;

        return [
            'id' => (int) $review->id, 'state' => self::coded('review_states', $review->state), 'on' => self::day($review->on_day), 'of_version' => $review->version?->version, 'draft_version' => $review->draft?->version,
            'found' => self::points($review->found, $reader, $company), 'withheld' => count($review->found) - count(Needed::for($review->found, $reader, $company)),
            'needs_approval' => array_any($review->found, static fn (array $one): bool => $one['is_material']),
            'decided_by' => $review->decidedBy?->name, 'decided_at' => $review->decided_at?->toIso8601String(), 'decided_because' => $review->decided_because,
        ];
    }

    /** @return array{value: string, label: Said} */
    public static function coded(string $list, string $value): array
    {
        return ['value' => $value, 'label' => Said::of("strategy_plans.{$list}.{$value}")];
    }

    /** @return array{id: int, name: string}|null */
    public static function person(?User $one): ?array
    {
        return $one === null ? null : ['id' => (int) $one->id, 'name' => $one->name];
    }

    public static function day(?CarbonInterface $day): ?string
    {
        return $day?->toDateString();
    }

    /**
     * What was asked. The number that was wanted belongs to the figure it was wanted of.
     *
     * @return array<string, mixed>|null
     */
    private static function question(StrategyPlan $plan, StrategyPlanVersion $version, User $reader, int $company): ?array
    {
        $base = array_find($version->steps ?? [], static fn (array $one): bool => $one['key'] === 'base');

        return $plan->question === null || Needed::holds($reader, $base['needs'] ?? [], $company) ? $plan->question : array_diff_key($plan->question, ['by' => 1]);
    }

    /**
     * What an even way would come to on the day of a milestone, for whoever may see the key result the work serves.
     * It is worked out when it is read and kept nowhere, and where the work serves several nothing is picked.
     *
     * @param  Collection<int, StrategyKeyResult>  $results  the ones this reader may see
     * @return array{of: string, value: Metric}|null
     */
    private static function evenWay(StrategyInitiative $one, string $day, Collection $results): ?array
    {
        $its = $results->whereIn('objective_key', $one->objective_keys);
        $result = $its->count() === 1 ? $its->first() : null;
        $from = $result?->baseline === null ? null : Metric::fromKept($result->baseline)->decimal();

        if ($from === null) {
            return null;
        }

        $value = GoalProgress::evenWay($from, CarbonImmutable::parse($result->baseline_on), (string) $result->target, CarbonImmutable::parse($result->target_on), [CarbonImmutable::parse($day)])[0]['value'];

        return ['of' => $result->name, 'value' => Metric::estimated($result->currency === null ? BigDecimal::of($value) : Money::of($value, $result->currency), 'As if every day on the way brought the same.', basisAr: 'كأن كل يوم على الطريق يجلب المقدار نفسه.')];
    }

    /**
     * What it costs and brings in only for whoever may read amounts of the center.
     *
     * @param  Collection<int, StrategyKeyResult>  $results
     * @return array<string, mixed>
     */
    private static function initiative(StrategyInitiative $one, bool $money, Collection $results, bool $isLine = false): array
    {
        return [
            ...$one->only(['key', 'name', 'what', 'theme_key', 'objective_keys', 'country', 'means', 'waits_for']), 'person' => self::person($one->person),
            'milestones' => array_map(static fn (array $stone): array => [...$stone, 'even_way' => self::evenWay($one, $stone['on'], $results)], $one->milestones),
            'starts_on' => self::day($one->starts_on), 'due_on' => self::day($one->due_on),
            'money_is_withheld' => ! $money && ($one->budget_amount !== null || $one->project !== null),
            'budget' => ! $money || $one->budget_amount === null ? null : ['amount' => self::number($one->budget_amount), 'currency' => $one->budget_currency, 'basis' => self::coded('basis', $one->budget_basis), 'source' => $one->budget_source],
            'budget_id' => $one->budget_id === null ? null : (int) $one->budget_id, 'project' => $money ? $one->project : null, 'figures' => $money ? self::worked($one->figures, $isLine) : null, 'engine_version' => $one->engine_version,
        ];
    }

    /**
     * What the engine worked out, without the months one by one: they are many times the rest of a plan. Beside
     * its days a piece of work tells its cases and not what each lever would change.
     *
     * @param  array<string, mixed>|null  $figures
     * @return array<string, mixed>|null
     */
    public static function worked(?array $figures, bool $isLine = false): ?array
    {
        if ($figures === null) {
            return null;
        }

        $figures['cases'] = array_map(static fn (?array $case): ?array => $case === null ? null : array_diff_key($case, ['months' => 1]), $figures['cases'] ?? []);

        return $isLine ? array_diff_key($figures, ['sensitivity' => 1]) : $figures;
    }

    /** @return array<string, mixed> */
    private static function keyResult(StrategyKeyResult $one): array
    {
        return [
            ...$one->only(['key', 'objective_key', 'name', 'measure', 'metric', 'over', 'better', 'unit', 'currency', 'note']), 'person' => self::person($one->person),
            'figure' => $one->metric === null ? null : MeasuredBy::said($one->metric), 'how_it_is_worked_out' => $one->metric === null ? null : MeasuredBy::note($one->metric),
            'baseline' => $one->baseline === null ? null : Metric::fromKept($one->baseline), 'baseline_on' => self::day($one->baseline_on), 'target' => self::number($one->target), 'target_on' => self::day($one->target_on),
        ];
    }

    /**
     * @param  array<string, mixed>  $one
     * @return array<string, mixed>
     */
    private static function assumption(array $one): array
    {
        return [...array_diff_key($one, ['needs' => 1]), 'basis' => self::coded('basis', $one['basis']), 'figure' => isset($one['metric']) ? MeasuredBy::said($one['metric']) : null];
    }

    /**
     * @param  list<array<string, mixed>>  $points
     * @return list<array<string, mixed>>
     */
    private static function points(array $points, User $reader, int $company): array
    {
        return array_map(static fn (array $one): array => [
            'kind' => $one['kind'], 'item_key' => $one['item_key'], 'needs_approval' => $one['is_material'], 'said' => Said::fromKept($one['said']), 'was' => $one['was'], 'now' => $one['now'],
            'effect' => Needed::holds($reader, $one['effect_needs'] ?? [], $company) ? Said::fromKept($one['effect']) : Said::of('strategy_plans.review.effect.forecast_not_shown'), 'ways' => Said::allFromKept($one['ways']),
        ], Needed::for($points, $reader, $company));
    }

    /**
     * @param  array{state: string, on: string, note: string|null, by: string|null}|null  $step
     * @return array<string, mixed>
     */
    private static function step(?array $step): array
    {
        return ['state' => self::coded('steps_of_work', $step['state'] ?? StrategyPlanStep::NOT_BEGUN), 'on' => $step['on'] ?? null, 'note' => $step['note'] ?? null, 'by' => $step['by'] ?? null];
    }

    /**
     * @param  array<string, int>  $counts
     * @return list<array{state: array{value: string, label: Said}, count: int}>
     */
    private static function counted(array $counts): array
    {
        return array_map(static fn (string $state): array => ['state' => self::coded('progress', $state), 'count' => $counts[$state]], GoalProgress::STATES);
    }

    private static function number(string|int $value): string
    {
        $read = BigDecimal::of($value)->strippedOfTrailingZeros();

        return (string) $read->toScale(max(0, $read->getScale()));
    }
}
