<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Workforce\Base;

use App\Domain\Access\Permissions as P;
use App\Domain\Workforce\Offices\OfficeClock;
use App\Domain\Workforce\Offices\OfficesInReach;
use App\Domain\Workforce\Staff\PeopleDesk;
use App\Http\Controllers\Controller;
use App\Http\Requests\Workforce\Staff\ColleagueRequest;
use App\Http\Requests\Workforce\Staff\LeaveRequest;
use App\Http\Requests\Workforce\Staff\StandingRequest;
use App\Http\Resources\Workforce\StaffAnswer;
use App\Models\User;
use App\Models\WorkforceDepartment;
use App\Models\WorkforceDeployment;
use App\Models\WorkforceOffice;
use App\Models\WorkforcePerson;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** The colleagues of an office, all of them people with an account and rights of their own. */
final class PeopleController extends Controller
{
    use TellsTheStaff;

    public function __construct(private readonly PeopleDesk $desk, private readonly StaffAnswer $answer, private readonly OfficeClock $clock) {}

    public function index(Request $request, WorkforceOffice $office): JsonResponse
    {
        $asked = $request->validate(['department' => ['nullable', 'integer', 'min:1'], 'former' => ['nullable', 'boolean']]);
        $today = $this->clock->today($office)->toDateString();
        $people = WorkforcePerson::query()->with(['user', 'manager', 'department'])
            ->when($asked['department'] ?? null, static fn (Builder $all, int|string $one): Builder => $all->where('department_id', $one))
            ->when($request->boolean('former'), static fn (Builder $all): Builder => $all->where('until_on', '<', $today),
                static fn (Builder $all): Builder => $all->where(static fn (Builder $one): Builder => $one->whereNull('until_on')->orWhere('until_on', '>=', $today)))
            ->orderBy('id')->get()->tap(static fn ($found) => OfficesInReach::ahead($found->pluck('user')));

        return response()->json(['data' => [
            'may' => OfficesInReach::holdsFor($request->user(), P::WORKFORCE_STAFF, $office) ? ['take_in'] : [],
            'people' => $people->map(fn (WorkforcePerson $one): array => $this->answer->colleague($one, $office, $request->user()))->all(),
        ]]);
    }

    /** One colleague, with everything that would have to be handed over. */
    public function show(Request $request, WorkforceOffice $office, WorkforcePerson $person): JsonResponse
    {
        return $this->after([], $office, $person, $request->user());
    }

    /** Whoever reaches this office and is no colleague of it yet, to be named as one or for a place. */
    public function candidates(Request $request, WorkforceOffice $office): JsonResponse
    {
        $here = WorkforcePerson::query()->where(fn (Builder $one): Builder => $one->whereNull('until_on')->orWhere('until_on', '>=', $this->clock->today($office)->toDateString()))->pluck('user_id')->all();

        return response()->json(['data' => User::query()->with(['role', 'permissionOverrides'])->where('is_active', true)->orderBy('name')->get()
            ->tap(OfficesInReach::ahead(...))
            ->filter(static fn (User $one): bool => OfficesInReach::whyNot($one, (int) $office->id) === null)
            ->map(static fn (User $one): array => [...StaffAnswer::person($one), 'is_a_colleague' => in_array((int) $one->id, $here, true), 'may_review' => OfficesInReach::holdsFor($one, P::WORKFORCE_REVIEW, $office)])->values()->all()]);
    }

    public function store(ColleagueRequest $request, WorkforceOffice $office): JsonResponse
    {
        $given = $request->validated();
        [$person, $problems] = $this->desk->takeIn($office, (int) $given['user_id'], $given, $request->user());

        return $person === null ? $this->refused($problems) : $this->after([], $office, $person, $request->user(), 201);
    }

    public function update(ColleagueRequest $request, WorkforceOffice $office, WorkforcePerson $person): JsonResponse
    {
        return $this->after($this->desk->change($this->asSeen($person, (int) $request->validated('lock_version')), $request->validated(), $request->user()), $office, $person, $request->user());
    }

    /** Their own, and nobody else's. */
    public function stand(StandingRequest $request, WorkforceOffice $office, WorkforcePerson $person): JsonResponse
    {
        $until = $request->validated('until');

        return $this->after($this->desk->stand($person, $request->validated('standing'), $until === null ? null : CarbonImmutable::parse($until), $request->user()), $office, $person, $request->user());
    }

    public function leave(LeaveRequest $request, WorkforceOffice $office, WorkforcePerson $person): JsonResponse
    {
        $to = $request->validated('successor_user_id');
        $successor = OfficesInReach::person($to, (int) $office->id);

        return $to !== null && $successor === null ? $this->refused(['person_is_not_here']) : $this->after($this->desk->leave($this->asSeen($person, (int) $request->validated('lock_version')), $successor, $request->user()), $office, $person, $request->user());
    }

    /** @param  list<string>  $problems */
    private function after(array $problems, WorkforceOffice $office, WorkforcePerson $person, User $reader, int $status = 200): JsonResponse
    {
        if ($problems !== []) {
            return $this->refused($problems);
        }

        $behind = $this->desk->leavesBehind($person);
        $employees = WorkforceDeployment::query()->whereKey([...$behind['answers_for'], ...$behind['manages'], ...$behind['reviews'], ...$behind['assistants']])->with('employee')->get()->keyBy('id');
        $told = static fn (string $of): array => array_map(static fn (int $id): ?array => StaffAnswer::employee($employees[$id]), $behind[$of]);

        return response()->json(['data' => [
            ...$this->answer->colleague($person->load(['user', 'manager', 'department']), $office, $reader, PeopleDesk::isSomethingLeft($behind)),
            'answers_for' => $told('answers_for'), 'manages' => $told('manages'), 'reviews' => $told('reviews'), 'assistants' => $told('assistants'),
            'departments' => WorkforceDepartment::query()->whereKey($behind['departments'])->orderBy('id')->get()->map(StaffAnswer::named(...))->all(),
            'open_orders' => $behind['open_orders'],
        ]], $status);
    }
}
