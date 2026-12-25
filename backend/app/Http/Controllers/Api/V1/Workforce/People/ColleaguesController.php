<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Workforce\People;

use App\Domain\Access\Permissions as P;
use App\Domain\Workforce\Offices\OfficeClock;
use App\Domain\Workforce\Offices\OfficesInReach;
use App\Domain\Workforce\Staff\Handover;
use App\Domain\Workforce\Staff\PeopleDesk;
use App\Domain\Workforce\Who;
use App\Http\Controllers\Controller;
use App\Http\Resources\Workforce\PeopleAnswer;
use App\Http\Resources\Workforce\StaffAnswer;
use App\Models\User;
use App\Models\WorkforceDepartment;
use App\Models\WorkforceDeployment;
use App\Models\WorkforceOffice;
use App\Models\WorkforcePerson;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * One colleague by the number of their account, which is how every page names a person. Whoever reaches the office and
 * was never taken in as a colleague is told as what they are; whoever does neither is not there.
 */
final class ColleaguesController extends Controller
{
    public function __invoke(Request $request, WorkforceOffice $office, int $user, StaffAnswer $answer, PeopleDesk $desk, OfficeClock $clock): JsonResponse
    {
        $reader = $request->user();
        $as = WorkforcePerson::query()->with(['user', 'manager', 'department'])->where('user_id', $user)->first();
        $person = $as->user ?? OfficesInReach::person($user, (int) $office->id);

        if ($person === null) {
            throw (new ModelNotFoundException)->setModel(User::class, [$user]);
        }

        // Before they are taken in they may already manage, review or answer for somebody.
        $stand = $as ?? (new WorkforcePerson(['office_id' => $office->id, 'user_id' => $user]))->setRelation('user', $person);
        $behind = $desk->leavesBehind($stand);
        $employees = WorkforceDeployment::query()->whereKey([...$behind['answers_for'], ...$behind['manages'], ...$behind['reviews'], ...$behind['assistants']])->with(['employee', 'department'])->get()->keyBy('id');
        $told = static fn (string $of): array => array_map(static fn (int $id): ?array => Who::employee($employees[$id]), $behind[$of]);
        $isTheirs = (int) $reader->id === $user;
        $seesRights = $isTheirs || array_any([P::WORKFORCE_STAFF, P::WORKFORCE_APPOINT, P::WORKFORCE_GOVERN], static fn (string $one): bool => OfficesInReach::holdsFor($reader, $one, $office));

        return response()->json(['data' => [
            'who' => PeopleAnswer::who($person, $as), 'is_you' => $isTheirs,
            // Null for whoever reaches the office and is no colleague of it.
            'colleague' => $as === null ? null : $answer->colleague($as, $office, $reader, PeopleDesk::isSomethingLeft($behind)),
            'reaches_the_office' => OfficesInReach::reaches($person, $office), 'is_an_owner' => $person->is_owner,
            'answers_for' => $told('answers_for'), 'manages' => $told('manages'), 'reviews' => $told('reviews'), 'assistants' => $told('assistants'),
            'manages_people' => WorkforcePerson::query()->with(['user', 'department'])->whereKey($behind['people'])->orderBy('id')->get()->map(static fn (WorkforcePerson $one): array => PeopleAnswer::who($one->user, $one))->all(),
            'departments' => WorkforceDepartment::query()->whereKey($behind['departments'])->orderBy('id')->get()->map(StaffAnswer::named(...))->all(),
            'in_hand' => Handover::inHandOf($stand)->count(), 'answered_for' => Handover::answeredForBy($stand)->count(), 'to_review' => Handover::reviewedBy($stand)->count(), 'open_orders' => $behind['open_orders'],
            'may_approve' => $seesRights ? PeopleAnswer::mayApprove($person, $office) : null,
            'may' => array_keys(array_filter([
                'take_in' => ($as === null || $as->hasLeftBy($clock->today($office)->toDateString())) && OfficesInReach::reaches($person, $office) && OfficesInReach::holdsFor($reader, P::WORKFORCE_STAFF, $office),
                'hand_over' => $as !== null && $behind['open_orders'] > 0 && OfficesInReach::holdsFor($reader, P::WORKFORCE_ASSIGN, $office),
            ])),
        ]]);
    }
}
