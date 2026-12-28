<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Enterprise\Keep;

use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\Permissions;
use App\Domain\Enterprise\Continuity\ContinuityTold;
use App\Domain\Enterprise\Continuity\Plans;
use App\Domain\Enterprise\Written\Papers;
use App\Domain\Enterprise\Written\People;
use App\Domain\Enterprise\Written\Versions;
use App\Domain\Fabric\Identity\DecisionRefused;
use App\Http\Controllers\Controller;
use App\Http\Requests\Enterprise\Keep\PlanRequest;
use App\Models\EnterpriseExercise;
use App\Models\EnterpriseRecoveryPlan;
use App\Models\EnterpriseRecoveryPlanVersion;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Plans for the day something is gone, and that they were tried. People carry them out: nothing here starts any of it. */
final class PlansController extends Controller
{
    use UnlessRefused;

    public function __construct(private readonly Plans $plans, private readonly ContinuityTold $told, private readonly Versions $versions) {}

    public function index(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->told->plans($this->company()), 'meta' => ['may_keep' => $this->mayKeep($request)]]);
    }

    public function show(Request $request, int $entity, int $plan): JsonResponse
    {
        return $this->unlessRefused(fn (): array => $this->one($plan, $request));
    }

    /** Whom a plan can be given to, and which papers it can rest on. */
    public function choices(Request $request): JsonResponse
    {
        return response()->json(['data' => ['people' => People::toChoose($this->company()), 'papers' => Papers::toChoose($this->company(), $request->user())]]);
    }

    public function store(PlanRequest $request): JsonResponse
    {
        return $this->unlessRefused(fn (): array => $this->one((int) $this->plans->begin($this->company(), ['name' => $request->validated('name'), 'essential_id' => $request->integer('essential_id'), 'owner_id' => $request->integer('owner_id')], $request->said(), $request->user())->id, $request), 201);
    }

    public function draft(PlanRequest $request, int $entity, int $plan): JsonResponse
    {
        return $this->after($plan, $request, fn () => $this->plans->draft($this->company(), $plan, $request->said(), $request->user()), 201);
    }

    public function change(PlanRequest $request, int $entity, int $plan): JsonResponse
    {
        return $this->after($plan, $request, fn () => $this->plans->change($this->company(), $plan, $request->integer('lock_version'), $request->said(), $request->user()));
    }

    public function ask(Request $request, int $entity, int $plan): JsonResponse
    {
        $asked = $request->validate(['lock_version' => ['required', 'integer', 'min:1'], 'from' => ['required', 'date_format:Y-m-d', 'before:2100-01-01'], 'review_on' => ['required', 'date_format:Y-m-d', 'before:2100-01-01']]);

        return $this->after($plan, $request, function () use ($asked, $plan, $request): void {
            $its = EnterpriseRecoveryPlan::query()->where('legal_entity_id', $this->company()->id)->find($plan) ?? throw new DecisionRefused('no_such_plan', 404);
            $its->ended_at === null || throw new DecisionRefused('plan_has_ended', 409);
            $draft = $its->versions()->where('state', EnterpriseRecoveryPlanVersion::DRAFT)->first() ?? throw new DecisionRefused('no_draft', 409);
            $this->versions->ask($this->company(), $draft, (int) $asked['lock_version'], $asked['from'], $asked['review_on'], $request->user());
        });
    }

    public function handTo(Request $request, int $entity, int $plan): JsonResponse
    {
        $asked = $request->validate(['owner_id' => ['required', 'integer', 'min:1']]);

        return $this->after($plan, $request, fn () => $this->plans->handTo($this->company(), $plan, (int) $asked['owner_id'], $request->user()));
    }

    public function end(Request $request, int $entity, int $plan): JsonResponse
    {
        $asked = $request->validate(['why' => ['required', 'string', 'max:300']]);

        return $this->after($plan, $request, fn () => $this->plans->end($this->company(), $plan, $asked['why'], $request->user()));
    }

    public function exercised(Request $request, int $entity, int $plan): JsonResponse
    {
        $asked = $request->validate([
            'kind' => ['required', Rule::in(EnterpriseExercise::KINDS)], 'on_day' => ['required', 'date_format:Y-m-d', 'after:2000-01-01'], 'played' => ['required', 'string', 'max:2000'], 'found' => ['required', 'string', 'max:2000'], 'follows' => ['nullable', 'string', 'max:2000'],
            'outcome' => ['required', Rule::in(EnterpriseExercise::OUTCOMES)], 'took_minutes' => ['nullable', 'integer', 'min:1', 'max:5256000'], 'papers' => ['sometimes', 'array', 'max:20'], 'papers.*' => ['integer', 'min:1', 'distinct'],
        ]);
        $asked = ['follows' => $asked['follows'] ?? null, 'took_minutes' => isset($asked['took_minutes']) ? (int) $asked['took_minutes'] : null, 'papers' => array_map(intval(...), array_values($asked['papers'] ?? []))] + $asked;

        return $this->after($plan, $request, fn () => $this->plans->exercised($this->company(), $plan, $asked, $request->user()), 201);
    }

    public function decide(Request $request, int $entity, int $exercise): JsonResponse
    {
        $asked = $request->validate(['decision' => ['required', 'string', 'max:500']]);

        return $this->unlessRefused(fn (): array => $this->one((int) $this->plans->decided($this->company(), $exercise, $asked['decision'], $request->user())->version->enterprise_recovery_plan_id, $request));
    }

    /** @param  Closure(): mixed  $does */
    private function after(int $plan, Request $request, Closure $does, int $status = 200): JsonResponse
    {
        return $this->unlessRefused(function () use ($plan, $request, $does): array {
            $does();

            return $this->one($plan, $request);
        }, $status);
    }

    /** @return array<string, mixed> */
    private function one(int $plan, Request $request): array
    {
        $its = $this->told->plan($this->company(), $plan, $request->user()) ?? throw new DecisionRefused('no_such_plan', 404);

        return $its + ['may_keep' => $this->mayKeep($request)];
    }

    private function mayKeep(Request $request): bool
    {
        return CompanyAuthority::holdsForEntity($request->user(), Permissions::ENTERPRISE_KEEP_CONTINUITY, (int) $this->company()->id);
    }
}
