<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Workforce\Gov;

use App\Domain\Access\Permissions as P;
use App\Domain\Business\Profiles\ActivityRegistry;
use App\Domain\Workforce\Governance\Acts;
use App\Domain\Workforce\Governance\ApprovalCenter;
use App\Domain\Workforce\Governance\FieldsLent;
use App\Domain\Workforce\Governance\GrantDesk;
use App\Domain\Workforce\Governance\PolicyDesk;
use App\Domain\Workforce\Governance\WhatIsAsked;
use App\Domain\Workforce\Offices\OfficesInReach;
use App\Domain\Workforce\Staff\RightsOfEmployees;
use App\Domain\Workforce\Staff\Terms;
use App\Http\Controllers\Controller;
use App\Http\Requests\Workforce\Gov\AskGrantRequest;
use App\Http\Requests\Workforce\Gov\SayWhyRequest;
use App\Http\Requests\Workforce\Gov\SetPolicyRequest;
use App\Http\Resources\Workforce\GovAnswer;
use App\Http\Resources\Workforce\StaffAnswer;
use App\Models\StrategyBrand;
use App\Models\WorkforceDepartment;
use App\Models\WorkforceDeployment;
use App\Models\WorkforceGrant;
use App\Models\WorkforceOffice;
use App\Models\WorkforcePolicy;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** What the employees of an office may do: levels and acts, the rules of the office, and what was lent for a time. */
final class GovernanceController extends Controller
{
    use TellsHowItIsGoverned;

    /** So much of what is over is told. */
    private const BEFORE = 50;

    private const RULE = ['department', 'brand', 'setter', 'ender'];

    private const GRANT = ['deployment.employee', 'asker', 'giver', 'ender'];

    public function show(Request $request, WorkforceOffice $office, ApprovalCenter $approvals): JsonResponse
    {
        $reader = $request->user();
        $governs = OfficesInReach::holdsFor($reader, P::WORKFORCE_GOVERN, $office);
        $policies = static fn () => WorkforcePolicy::query()->with(self::RULE);
        $grants = static fn () => WorkforceGrant::query()->with(self::GRANT);
        $levels = WorkforceDeployment::query()->whereIn('state', [WorkforceDeployment::ACTIVE, WorkforceDeployment::LIMITED, WorkforceDeployment::SUSPENDED])->with(['employee', 'version'])->orderBy('id')->get()
            ->groupBy(static fn (WorkforceDeployment $one): int => $one->version === null ? 0 : Terms::read($one->version->terms)->level);

        // What is asked for or counts now is told whole: whoever governs takes back what stands here. Of what is over, the last.
        $lent = $grants()->open()->orderByDesc('id')->get()->concat($grants()->whereNotIn('id', WorkforceGrant::query()->open()->select('id'))->orderByDesc('id')->limit(self::BEFORE)->get());
        // The request behind it is named to whoever may open that.
        $opens = $approvals->of($office, $reader)->whereIn('id', $lent->pluck('approval_id')->filter())->pluck('id')->map(intval(...))->all();

        return response()->json(['data' => [
            'levels' => array_map(static fn (int $level): array => [
                'level' => $level, 'name' => __('workforce_gov.levels.'.$level.'.name', [], 'en'), 'name_ar' => __('workforce_gov.levels.'.$level.'.name', [], 'ar'), 'says' => __('workforce_gov.levels.'.$level.'.says', [], 'en'), 'says_ar' => __('workforce_gov.levels.'.$level.'.says', [], 'ar'),
                'employees' => $levels->get($level, collect())->map(StaffAnswer::employee(...))->values()->all(),
            ], [1, 2, 3, 4]),
            'acts' => array_map(static fn (string $act): array => [...GovAnswer::said('acts', $act), 'from' => Acts::from($act), 'by_itself_from' => Acts::from($act, true)], Acts::all()),
            'never' => GovAnswer::each('never', Acts::NEVER),
            'policies' => $policies()->inForce()->orderBy('id')->get()->map(static fn (WorkforcePolicy $one): array => GovAnswer::policy($one, $governs))->all(),
            'policies_before' => $policies()->whereNotNull('ended_at')->orderByDesc('ended_at')->orderByDesc('id')->limit(self::BEFORE)->get()->map(static fn (WorkforcePolicy $one): array => GovAnswer::policy($one, $governs))->all(),
            'grants' => $lent->map(static fn (WorkforceGrant $one): array => ['approval_id' => in_array($one->approval_id, $opens, true) ? $one->approval_id : null] + GovAnswer::grant($one, $office, $reader))->all(),
            'may' => [...($governs ? ['set_policy'] : []), ...(array_any([P::WORKFORCE_STAFF, P::WORKFORCE_APPOINT, P::WORKFORCE_GOVERN], static fn (string $one): bool => OfficesInReach::holdsFor($reader, $one, $office)) ? ['ask_grant'] : [])],
        ]]);
    }

    /** What a rule and a request can name. */
    public function choices(WorkforceOffice $office): JsonResponse
    {
        return response()->json(['data' => [
            'acts' => GovAnswer::each('acts', [...Acts::all(), Acts::SPEND]), 'rules' => GovAnswer::each('rules', WorkforcePolicy::RULES),
            'departments' => WorkforceDepartment::query()->whereNull('archived_at')->orderBy('position')->orderBy('id')->get()->map(StaffAnswer::named(...))->all(),
            'brands' => StrategyBrand::query()->whereIn('legal_entity_id', $office->companyIds())->orderBy('name')->orderBy('id')->limit(200)->get()->map(static fn (StrategyBrand $one): array => ['id' => (int) $one->id, 'name' => $one->name, 'name_ar' => $one->name_ar])->all(),
            'activities' => array_map(GovAnswer::activity(...), ActivityRegistry::keys()),
            'permissions' => GovAnswer::permissions(RightsOfEmployees::MAY_HOLD), 'fields' => GovAnswer::each('fields', FieldsLent::ALL), 'most_days' => GrantDesk::mostDays(),
            'employees' => WorkforceDeployment::query()->whereIn('state', [WorkforceDeployment::ACTIVE, WorkforceDeployment::LIMITED])->with('employee')->orderBy('id')->get()->map(StaffAnswer::employee(...))->filter()->values()->all(),
            'work' => array_values(array_filter(WhatIsAsked::openWork($office, self::BEFORE), static fn (array $one): bool => $one['employee'] !== null && $one['title'] !== null)),
        ]]);
    }

    public function setPolicy(SetPolicyRequest $request, WorkforceOffice $office, PolicyDesk $desk): JsonResponse
    {
        [$policy, $problems] = $desk->set($office, $request->validated(), $request->user());

        return $policy === null ? $this->refused($problems) : response()->json(['data' => GovAnswer::policy($policy->load(self::RULE), true)], $policy->wasRecentlyCreated ? 201 : 200);
    }

    public function endPolicy(SayWhyRequest $request, WorkforceOffice $office, WorkforcePolicy $policy, PolicyDesk $desk): JsonResponse
    {
        $problems = $desk->end($office, $policy, $request->user(), $request->validated('why'));

        return $problems !== [] ? $this->refused($problems) : response()->json(['data' => GovAnswer::policy($policy->refresh()->load(self::RULE), true)]);
    }

    public function askGrant(AskGrantRequest $request, WorkforceOffice $office, WorkforceDeployment $deployment, GrantDesk $desk): JsonResponse
    {
        $says = $request->validated();
        [$grant, $problems] = $desk->ask($deployment, ['acts' => $says['acts'] ?? [], 'fields' => $says['fields'] ?? [], 'days' => (int) $says['days']] + $says, $request->user());

        return $grant === null ? $this->refused($problems) : response()->json(['data' => GovAnswer::grant($grant->load(self::GRANT), $office, $request->user())], 201);
    }

    public function withdrawGrant(Request $request, WorkforceOffice $office, WorkforceGrant $grant, GrantDesk $desk): JsonResponse
    {
        return $this->afterGrant($desk->withdraw($grant, $request->user()), $grant, $office, $request);
    }

    public function takeGrantBack(SayWhyRequest $request, WorkforceOffice $office, WorkforceGrant $grant, GrantDesk $desk): JsonResponse
    {
        return $this->afterGrant($desk->takeBack($grant, $request->user(), $request->validated('why')), $grant, $office, $request);
    }

    /** @param  list<string>  $problems */
    private function afterGrant(array $problems, WorkforceGrant $grant, WorkforceOffice $office, Request $request): JsonResponse
    {
        return $problems !== [] ? $this->refused($problems) : response()->json(['data' => GovAnswer::grant($grant->refresh()->load(self::GRANT), $office, $request->user())]);
    }
}
