<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Enterprise\Technology;

use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\Permissions;
use App\Domain\Enterprise\Center\EnterpriseScope;
use App\Domain\Enterprise\Technology\ProjectPlans;
use App\Domain\Enterprise\Technology\Projects;
use App\Domain\Enterprise\Technology\SoftwareWork;
use App\Domain\Enterprise\Views\Unit;
use App\Domain\Fabric\Authority\NotSettled;
use App\Domain\Intelligence\Technology\PlannedItem;
use App\Domain\Strategy\Said;
use App\Http\Controllers\Controller;
use App\Http\Requests\Enterprise\Technology\ProposeProjectPlanRequest;
use App\Http\Support\Refusal;
use App\Models\EnterpriseProjectPlan;
use App\Models\EnterpriseProjectPlanItem;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Plans that projects are measured against: written by one person, approved by another, shown item by item. */
final class ProjectPlansController extends Controller
{
    private const int MOST = 200;

    private const array PEOPLE = ['project:id,name', 'proposedBy:id,name', 'decidedBy:id,name'];

    public function __construct(private readonly EnterpriseScope $scope, private readonly ProjectPlans $plans, private readonly SoftwareWork $work) {}

    public function index(Request $request): JsonResponse
    {
        $company = $this->scope->company();
        $plans = EnterpriseProjectPlan::query()->where('legal_entity_id', $company->id)->with([...self::PEOPLE, 'items'])
            ->orderByRaw("case state when 'proposed' then 0 when 'holds' then 1 else 2 end")->orderByDesc('id')->limit(self::MOST)->get();
        $progress = $this->work->progress($company, $plans->where('state', EnterpriseProjectPlan::HOLDS)->keyBy('fabric_entity_id')->all());

        return response()->json(['data' => $plans->map(static fn (EnterpriseProjectPlan $one): array => self::told($one) + ['progress' => $one->state === EnterpriseProjectPlan::HOLDS ? Unit::on($progress[$one->fabric_entity_id]->share, Unit::PERCENT) : null])->all(), 'meta' => [
            'may_propose' => CompanyAuthority::holdsForEntity($request->user(), Permissions::ENTERPRISE_PLAN_BUDGETS, (int) $company->id),
            'projects' => array_map(static fn (int $id, string $name): array => ['value' => $id, 'title' => $name], array_keys($names = Projects::of((int) $company->id)->names), $names),
            'needs' => array_map(static fn (string $one): array => ['value' => $one, 'title' => Said::of('enterprise_tech.steps.'.$one)], PlannedItem::STEPS),
        ]]);
    }

    public function show(Request $request, int $entity, EnterpriseProjectPlan $plan): JsonResponse
    {
        $company = $this->scope->company();
        $plan->load([...self::PEOPLE, 'items.seenBy:id,name']);
        $told = $this->work->progress($company, [$plan->fabric_entity_id => $plan])[$plan->fabric_entity_id];
        $steps = array_column($told->items, null, 'code');

        return response()->json(['data' => self::told($plan) + ['progress' => Unit::on($told->share, Unit::PERCENT), 'items' => $plan->items->map(static fn (EnterpriseProjectPlanItem $one): array => [
            'id' => (int) $one->id, 'code' => $one->code, 'title' => $one->title, 'weight' => $one->weight, 'needs' => ['value' => $one->needs, 'title' => Said::of('enterprise_tech.steps.'.$one->needs)], 'shown_by' => $one->shown_by, 'is_done' => $steps[$one->code]->isDone(),
            'steps' => array_map(static fn (string $step): array => ['key' => $step, 'title' => Said::of('enterprise_tech.steps.'.$step), 'is_shown' => $steps[$one->code]->steps[$step], 'is_inferred' => in_array($step, $steps[$one->code]->inferred, true)], PlannedItem::STEPS),
            'seen' => $one->seen_at === null ? null : ['by' => $one->seenBy?->name, 'at' => $one->seen_at->toIso8601String(), 'how' => $one->seen_how],
        ])->all()], 'meta' => ['may_propose' => CompanyAuthority::holdsForEntity($request->user(), Permissions::ENTERPRISE_PLAN_BUDGETS, (int) $company->id)]]);
    }

    public function propose(ProposeProjectPlanRequest $request): JsonResponse
    {
        return $this->unlessNotSettled(fn (): EnterpriseProjectPlan => $this->plans->propose((int) $this->scope->company()->id, $request->said(), $request->user()), 201);
    }

    public function end(Request $request, int $entity, EnterpriseProjectPlan $plan): JsonResponse
    {
        return $this->unlessNotSettled(fn (): EnterpriseProjectPlan => $this->plans->end($plan, $request->user()));
    }

    /** Somebody saw an item at work where it is used, and says how. */
    public function seen(Request $request, int $entity, EnterpriseProjectPlan $plan, int $item): JsonResponse
    {
        $how = $request->validate(['how' => ['required', 'string', 'min:10', 'max:500']])['how'];

        return $this->unlessNotSettled(function () use ($plan, $item, $how, $request): EnterpriseProjectPlan {
            $this->plans->seen($plan, $item, $how, $request->user());

            return $plan;
        });
    }

    /** @param  Closure(): EnterpriseProjectPlan  $does */
    private function unlessNotSettled(Closure $does, int $status = 200): JsonResponse
    {
        try {
            return response()->json(['data' => self::told($does()->refresh()->load(self::PEOPLE))], $status);
        } catch (NotSettled $not) {
            return Refusal::because($not->problems, 'enterprise_tech', array_intersect($not->problems, ['answered_already', NotSettled::ALREADY_WAITING]) === [] ? 422 : 409);
        }
    }

    /** @return array<string, mixed> */
    private static function told(EnterpriseProjectPlan $plan): array
    {
        // The project it was written for may have been joined into another since.
        $project = ($projects = Projects::of((int) $plan->legal_entity_id))->now((int) $plan->fabric_entity_id);

        return [
            'id' => (int) $plan->id, 'project' => ['id' => $project, 'name' => $projects->names[$project] ?? $plan->project?->name], 'name' => $plan->name, 'why' => $plan->why, 'version' => $plan->version, 'state' => ['value' => $plan->state, 'title' => Said::of('enterprise_tech.said_states.'.$plan->state)],
            'since' => $plan->since?->toIso8601String(), 'until' => $plan->until?->toIso8601String(), 'proposed_by' => $plan->proposedBy?->name, 'proposed_at' => $plan->proposed_at?->toIso8601String(), 'decided_by' => $plan->decidedBy?->name, 'decided_at' => $plan->decided_at?->toIso8601String(),
            'approval_id' => $plan->state === EnterpriseProjectPlan::PROPOSED ? $plan->approval_id : null,
        ];
    }
}
