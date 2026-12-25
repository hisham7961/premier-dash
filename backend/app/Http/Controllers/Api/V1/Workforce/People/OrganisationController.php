<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Workforce\People;

use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Workforce\Offices\OfficeClock;
use App\Domain\Workforce\Staff\Officers;
use App\Domain\Workforce\Staff\Organisation;
use App\Domain\Workforce\Staff\StillHere;
use App\Domain\Workforce\Who;
use App\Http\Controllers\Controller;
use App\Http\Resources\Workforce\PeopleAnswer;
use App\Models\WorkforceDeployment;
use App\Models\WorkforceOffice;
use App\Models\WorkforcePerson;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Who works for whom in an office, who reviews whom, which places are empty and who was here before. */
final class OrganisationController extends Controller
{
    private const FORMER = 100;

    public function __invoke(Request $request, WorkforceOffice $office, OfficeClock $clock, Officers $officers, StillHere $still): JsonResponse
    {
        $today = $clock->today($office)->toDateString();
        $zone = $clock->zone($office);
        $people = WorkforcePerson::query()->with(['user', 'department'])->where('until_on', '<', $today)->orderByDesc('until_on')->orderByDesc('id');
        $employees = WorkforceDeployment::query()->with(['employee', 'department'])->where('state', WorkforceDeployment::RETIRED)->orderByDesc('state_at')->orderByDesc('id');

        return response()->json(['data' => [
            ...PeopleAnswer::organisation(Organisation::of($office, $clock, $officers, $still), $office, $request->user()),
            'former' => [
                'total' => (clone $people)->count() + (clone $employees)->count(),
                'people' => $people->limit(self::FORMER)->get()->map(static fn (WorkforcePerson $one): array => [...PeopleAnswer::who($one->user, $one), 'from_on' => $one->from_on?->toDateString(), 'until_on' => $one->until_on?->toDateString()])->all(),
                'employees' => $employees->limit(self::FORMER)->get()->map(static fn (WorkforceDeployment $one): array => [...Who::employee($one), 'from_on' => $one->from_on?->toDateString(), 'until_on' => $one->state_at === null ? null : BusinessTime::dayOf($one->state_at, $zone)])->all(),
            ],
        ]]);
    }
}
