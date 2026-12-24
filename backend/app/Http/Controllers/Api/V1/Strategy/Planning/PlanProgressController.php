<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Strategy\Planning;

use App\Domain\Strategy\Center\CompaniesInReach;
use App\Domain\Strategy\Evidence\EvidenceKind;
use App\Domain\Strategy\Evidence\EvidenceRead;
use App\Domain\Strategy\Planning\PlanProgress;
use App\Domain\Strategy\Planning\PlanReviewing;
use App\Domain\Strategy\Ports\StrategyTasks;
use App\Domain\Strategy\Ports\TaskAsk;
use App\Http\Controllers\Controller;
use App\Http\Requests\Strategy\Planning\GivePlanTaskRequest;
use App\Http\Requests\Strategy\Planning\NoteCountRequest;
use App\Http\Requests\Strategy\Planning\NoteStepRequest;
use App\Http\Resources\Strategy\EvidenceAnswer;
use App\Http\Resources\Strategy\PlanAnswer;
use App\Http\Support\PlanFinder;
use App\Http\Support\Refusal;
use App\Jobs\Strategy\ReviewPlans;
use App\Models\LegalEntity;
use App\Models\StrategyEvidence;
use App\Models\StrategyPlan;
use App\Models\StrategyPlanReview;
use App\Models\StrategyPlanVersion;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** How far a plan has come, what was found when it was looked at again, and the work given out for it. */
final class PlanProgressController extends Controller
{
    private const WORDS = 'strategy_plans';

    /** As long as the name of a task may be. */
    private const LONGEST_NAME = 200;

    public function __construct(private readonly PlanFinder $find, private readonly PlanProgress $progress, private readonly PlanAnswer $answer) {}

    public function scorecard(Request $request, LegalEntity $entity, int $plan): JsonResponse
    {
        return response()->json(['data' => $this->answer->scorecard($this->find->knows($entity, $request), $this->shown($request, $plan)[1])]);
    }

    public function roadmap(Request $request, LegalEntity $entity, int $plan): JsonResponse
    {
        return response()->json(['data' => $this->answer->roadmap($this->find->knows($entity, $request), ...[...$this->shown($request, $plan), PlanFinder::reader($request)])]);
    }

    /** The goals of every plan in force. */
    public function objectives(Request $request, LegalEntity $entity): JsonResponse
    {
        $who = $this->find->knows($entity, $request);

        return response()->json(['data' => array_map(fn (StrategyPlan $plan): array => [
            'plan' => ['id' => (int) $plan->id, 'name' => $plan->name, 'version' => $plan->inForce->version],
            'objectives' => $plan->inForce->objectives()->with('person')->orderBy('position')->get()->map(static fn ($one): array => [...$one->only(['key', 'name', 'theme_key']), 'due_on' => PlanAnswer::day($one->due_on), 'person' => PlanAnswer::person($one->person)])->all(),
            'scorecard' => $this->answer->scorecard($who, $plan->inForce),
        ], self::inForce())]);
    }

    /** The work of every plan in force. */
    public function initiatives(Request $request, LegalEntity $entity): JsonResponse
    {
        $who = $this->find->knows($entity, $request);

        return response()->json(['data' => array_map(fn (StrategyPlan $plan): array => [
            'plan' => ['id' => (int) $plan->id, 'name' => $plan->name, 'version' => $plan->inForce->version], 'themes' => $plan->inForce->themes, 'roadmap' => $this->answer->roadmap($who, $plan, $plan->inForce, PlanFinder::reader($request)),
        ], self::inForce())]);
    }

    public function step(NoteStepRequest $request, LegalEntity $entity, int $plan): JsonResponse
    {
        $problems = $this->progress->step($this->find->knows($entity, $request), $this->find->plan($plan), $request->validated(), PlanFinder::reader($request));

        return $problems === [] ? $this->roadmap($request, $entity, $plan)->setStatusCode(201) : Refusal::because($problems, self::WORDS);
    }

    public function count(NoteCountRequest $request, LegalEntity $entity, int $plan): JsonResponse
    {
        $problems = $this->progress->count($this->find->knows($entity, $request), $this->find->plan($plan), $request->validated(), PlanFinder::reader($request));

        return $problems === [] ? $this->scorecard($request, $entity, $plan)->setStatusCode(201) : Refusal::because($problems, self::WORDS);
    }

    /** What the starting points and the assumptions of a version rest on. */
    public function evidence(Request $request, LegalEntity $entity, int $plan): JsonResponse
    {
        [, $version] = $this->shown($request, $plan);
        $assumed = array_map(static fn (array $one): array => ['key' => $one['key'], 'ids' => $one['evidence_ids'] ?? []], $version->assumptions);
        $began = $version->keyResults()->whereNotNull('strategy_evidence_id')->get()->map(static fn ($one): array => ['key' => $one->key, 'ids' => [(int) $one->strategy_evidence_id]])->all();
        $by = array_column([...$assumed, ...$began], 'ids', 'key');
        $all = array_values(array_unique(array_merge([], ...array_values($by))));
        // What a line is written down with speaks for it. What speaks against it comes with a review.
        $rows = StrategyEvidence::query()->whereKey($all)->get()->keyBy('id')->each(static fn (StrategyEvidence $one): StrategyEvidence => $one->setAttribute('role', EvidenceKind::SUPPORTS));
        $told = array_values(array_filter(array_map(static function (string $key) use ($by, $rows): ?array {
            $its = $by[$key] === [] ? null : new EvidenceRead($rows->only($by[$key])->values(), count($by[$key]) > $rows->only($by[$key])->count());

            return $its === null ? null : ['key' => $key, 'evidence' => EvidenceAnswer::of($its)];
        }, array_map(strval(...), array_keys($by)))));
        $key = $request->query('key');

        return response()->json(['data' => $key === null ? $told : array_find($told, static fn (array $one): bool => $one['key'] === $key)['evidence'] ?? ['rows' => [], 'withheld' => false]]);
    }

    public function reviews(Request $request, LegalEntity $entity, int $plan): JsonResponse
    {
        $found = $this->find->plan($plan);

        return response()->json(['data' => StrategyPlanReview::query()->with(['version', 'draft', 'decidedBy'])->where('strategy_plan_id', $found->id)->orderByDesc('id')->limit(20)->get()
            ->map(static fn (StrategyPlanReview $one): array => PlanAnswer::review($one, PlanFinder::reader($request)))->all()]);
    }

    /** Look again now, in the background. */
    public function reviewNow(LegalEntity $entity, int $plan): JsonResponse
    {
        $found = $this->find->plan($plan);

        if ($found->state !== StrategyPlan::IN_FORCE) {
            return Refusal::because(['nothing_in_force'], self::WORDS);
        }

        ReviewPlans::dispatch((int) $entity->id, (int) $found->id);

        return response()->json(['data' => ['is_queued' => true]], 202);
    }

    public function setAside(Request $request, LegalEntity $entity, int $plan, int $review, PlanReviewing $reviews): JsonResponse
    {
        $asked = $request->validate(['because' => ['required', 'string', 'min:3', 'max:2000']]);
        $found = StrategyPlanReview::query()->where('strategy_plan_id', $this->find->plan($plan)->id)->findOrFail($review);
        $problems = $reviews->setAside($found, $asked['because'], PlanFinder::reader($request));

        return $problems === [] ? $this->reviews($request, $entity, $plan) : Refusal::because($problems, self::WORDS);
    }

    public function tasks(Request $request, LegalEntity $entity, int $plan, StrategyTasks $tasks): JsonResponse
    {
        return response()->json(['data' => $tasks->about($this->find->plan($plan), PlanFinder::reader($request))]);
    }

    public function giveTask(GivePlanTaskRequest $request, LegalEntity $entity, int $plan, StrategyTasks $tasks): JsonResponse
    {
        $found = $this->find->plan($plan);
        $its = $found->inForce?->initiatives()->where('key', $request->validated('initiative'))->first();

        if ($its === null) {
            return Refusal::because(['initiative_not_there'], self::WORDS);
        }

        $for = CompaniesInReach::person($request->validated('for'), (int) $entity->id);

        if ($for === null && $request->validated('for') !== null) {
            return Refusal::because(['person_may_not_see_it'], self::WORDS);
        }

        $by = PlanFinder::reader($request);
        [$id, $problems] = $tasks->open($found, PlanProgress::TASK, new TaskAsk(mb_substr($its->name, 0, self::LONGEST_NAME), $request->validated('detail') ?? $its->what, $request->validated('target_on') ?? $its->due_on?->toDateString()), $by, $for);

        return $id === null ? Refusal::because($problems, 'strategy_core') : response()->json(['data' => $tasks->about($found, $by)], 201);
    }

    /** @return array{0: StrategyPlan, 1: StrategyPlanVersion} */
    private function shown(Request $request, int $plan): array
    {
        $found = $this->find->plan($plan);

        return [$found, $this->find->version($found, $request->query('version') === null ? null : max(1, $request->integer('version')))];
    }

    /** @return list<StrategyPlan> */
    private static function inForce(): array
    {
        return StrategyPlan::query()->with('inForce')->where('state', StrategyPlan::IN_FORCE)->orderBy('id')->get()->filter(static fn (StrategyPlan $one): bool => $one->inForce !== null)->values()->all();
    }
}
