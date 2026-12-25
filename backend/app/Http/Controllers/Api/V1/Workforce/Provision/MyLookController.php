<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Workforce\Provision;

use App\Domain\Workforce\Offices\OfficeClock;
use App\Domain\Workforce\Offices\OfficesInReach;
use App\Domain\Workforce\Staff\Looks;
use App\Domain\Workforce\Staff\PeopleDesk;
use App\Http\Controllers\Controller;
use App\Http\Requests\Workforce\Provision\OwnLookRequest;
use App\Http\Resources\Workforce\StaffAnswer;
use App\Http\Support\Refusal;
use App\Models\User;
use App\Models\WorkforcePerson;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * How somebody is drawn in every office they are a colleague of and may enter. They choose it once, and each office
 * keeps it with its own colleague: an office that is closed to them now is neither told of nor changed.
 */
final class MyLookController extends Controller
{
    public function __construct(private readonly PeopleDesk $people, private readonly OfficeClock $clock) {}

    public function show(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->told($request->user())]);
    }

    public function update(OwnLookRequest $request): JsonResponse
    {
        $me = $request->user();
        $mine = $this->mine($me);

        if ($mine->isEmpty()) {
            return Refusal::because(['no_colleague_anywhere'], 'workforce_staff', 422);
        }

        $problems = DB::transaction(function () use ($mine, $request, $me): array {
            foreach ($mine as $one) {
                if (($problems = $this->people->dress($one, $request->validated('look'), $me)) !== []) {
                    return $problems;
                }
            }

            return [];
        });

        return $problems !== [] ? Refusal::because($problems, 'workforce_staff', 422) : response()->json(['data' => $this->told($me)]);
    }

    /** @return array{who: array<string, mixed>|null, offices: list<array<string, mixed>>} */
    private function told(User $me): array
    {
        return ['who' => StaffAnswer::person($me), 'offices' => $this->mine($me)->map(static fn (WorkforcePerson $one): array => [
            'office' => ['id' => (int) $one->office_id, 'name' => $one->office->displayName('en'), 'name_ar' => $one->office->displayName('ar')],
            'person' => (int) $one->id,
        ] + Looks::ofAPerson($one))->values()->all()];
    }

    /** @return Collection<int, WorkforcePerson> whose last day is not over */
    private function mine(User $me): Collection
    {
        return WorkforcePerson::query()->whereIn('office_id', OfficesInReach::of($me))->where('user_id', $me->id)->with('office.legalEntity', 'office.members')->orderBy('office_id')->get()
            ->filter(fn (WorkforcePerson $one): bool => ! $one->hasLeftBy($this->clock->today($one->office)->toDateString()))->values();
    }
}
