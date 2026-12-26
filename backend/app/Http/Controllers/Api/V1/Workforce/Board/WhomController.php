<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Workforce\Board;

use App\Domain\Access\Permissions;
use App\Domain\Workforce\Offices\OfficeClock;
use App\Domain\Workforce\Offices\OfficesInReach;
use App\Domain\Workforce\Orders\OrderBoard;
use App\Domain\Workforce\Orders\OrderStanding;
use App\Domain\Workforce\Plans\Team;
use App\Domain\Workforce\Staff\WorksToday;
use App\Domain\Workforce\Who;
use App\Http\Controllers\Controller;
use App\Http\Support\WorkforceOrderView;
use App\Models\User;
use App\Models\WorkforceDeployment;
use App\Models\WorkforceOffice;
use App\Models\WorkforcePerson;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Whom work can be given to in an office: its employees, and the people of the platform who reach it. Whoever cannot
 * have any now is told with the reason, so that nobody looks for them in vain.
 */
final class WhomController extends Controller
{
    public function __invoke(Request $request, WorkforceOffice $office, OfficeClock $clock, WorksToday $works): JsonResponse
    {
        $employees = WorkforceDeployment::query()->with(['employee', 'department', 'version', 'responsible.role', 'responsible.permissionOverrides'])->seenBy($request->user())->where('office_id', $office->id)
            ->whereIn('state', [WorkforceDeployment::ACTIVE, WorkforceDeployment::LIMITED, WorkforceDeployment::SUSPENDED])->orderBy('id')->get()
            ->tap(WorksToday::ahead(...))
            ->map(static fn (WorkforceDeployment $one): array => [
                ...(array) Who::employee($one), 'held' => $one->isSetToWork() && $works->whyNot($one, $office) === [] ? null : WorkforceOrderView::why(OrderStanding::NOT_AT_WORK), 'may_review' => false,
                // Takes a request that several work on, and makes a plan of it.
                'plans' => Team::isChief($one),
            ]);
        $today = $clock->today($office)->toDateString();
        $here = WorkforcePerson::query()->with('department')->where('office_id', $office->id)->get()->filter(static fn (WorkforcePerson $one): bool => $one->isHereOn($today))->keyBy('user_id');
        $people = User::query()->with(['role', 'permissionOverrides'])->where('is_active', true)->orderBy('name')->get()
            ->tap(OfficesInReach::ahead(...))
            ->filter(static fn (User $one): bool => OfficesInReach::whyNot($one, (int) $office->id) === null)
            ->map(static fn (User $one): array => [
                ...(array) Who::person($one), 'title' => $here->get($one->id)?->title_en, 'title_ar' => $here->get($one->id)?->title_ar,
                'department' => $here->get($one->id)?->department?->name_en, 'department_ar' => $here->get($one->id)?->department?->name_ar,
                'held' => null, 'may_review' => OfficesInReach::holdsFor($one, Permissions::WORKFORCE_REVIEW, $office), 'is_you' => (int) $one->id === (int) $request->user()->id,
            ]);

        return response()->json(['data' => [...$employees->values(), ...$people->values()], 'meta' => ['may' => OrderBoard::mayBeGivenBy($request->user(), $office) ? ['give'] : []]]);
    }
}
