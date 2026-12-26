<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Workforce\Ops;

use App\Domain\Access\Permissions;
use App\Domain\Workforce\Governance\HoldBook;
use App\Domain\Workforce\Governance\HoldDesk;
use App\Domain\Workforce\Offices\OfficesInReach;
use App\Domain\Workforce\Orders\OrderBoard;
use App\Domain\Workforce\Plans\Team;
use App\Domain\Workforce\Rhythm\DayThatFits;
use App\Domain\Workforce\Rhythm\OfficeHours;
use App\Domain\Workforce\Rhythm\ScheduleBook;
use App\Domain\Workforce\Rhythm\ScheduleTurns;
use App\Domain\Workforce\Staff\WorksToday;
use App\Domain\Workforce\Who;
use App\Http\Controllers\Controller;
use App\Http\Requests\Workforce\Ops\ListOpsRequest;
use App\Http\Requests\Workforce\Ops\QuietHoursRequest;
use App\Http\Requests\Workforce\Ops\SeenScheduleRequest;
use App\Http\Requests\Workforce\Ops\SetScheduleRequest;
use App\Http\Requests\Workforce\Ops\WhenItComesRequest;
use App\Http\Resources\Workforce\OpsAnswer;
use App\Http\Support\Refusal;
use App\Http\Support\Words;
use App\Models\User;
use App\Models\WorkforceDeployment;
use App\Models\WorkforceHold;
use App\Models\WorkforceOffice;
use App\Models\WorkforceSchedule;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/** What comes again in an office: when, by whom, what came of it, and whoever may change it. */
final class SchedulesController extends Controller
{
    /** The times ahead are worked out one by one, and no more than these are told. */
    private const MOST_TIMES = 400;

    /** So many are shown of a rhythm nobody has kept yet. */
    private const TIMES_SHOWN = 3;

    public function __construct(private readonly ScheduleBook $book, private readonly OfficeHours $hours, private readonly HoldDesk $desk, private readonly HoldBook $holds, private readonly OpsAnswer $answer) {}

    public function index(ListOpsRequest $request, WorkforceOffice $office): JsonResponse
    {
        $state = $request->validated('state');
        $page = $this->all($office)
            ->when($state !== null, static fn ($some) => $some->where('state', $state), static fn ($some) => $some->where('state', '<>', WorkforceSchedule::ENDED))
            ->orderByRaw("array_position(array['proposed', 'stopped', 'on', 'ended']::text[], state::text)")->orderByRaw('next_at nulls last')->orderBy('id')->paginate((int) ($request->validated('per_page') ?? 50));

        return response()->json([
            'data' => $this->answer->schedules($page->items(), $office, $request->user()),
            'meta' => ['total' => $page->total(), 'page' => $page->currentPage(), 'pages' => $page->lastPage()] + $this->hoursOf($office, $request->user()),
        ]);
    }

    public function show(Request $request, WorkforceOffice $office, int $schedule): JsonResponse
    {
        return $this->told($request, $office, $this->found($office, $schedule));
    }

    /** The times of the days ahead, on the clock of the office. */
    public function coming(ListOpsRequest $request, WorkforceOffice $office): JsonResponse
    {
        $hours = $this->hours->of($office);
        $until = CarbonImmutable::now($hours['zone'])->startOfDay()->addDays((int) ($request->validated('days') ?? 7));
        $told = [];

        // What is paused comes at no time.

        foreach ($this->all($office)->inForce()->paused(false)->where('next_at', '<', $until->utc())->orderBy('next_at')->get() as $one) {
            $cadence = $this->hours->cadence($one, $office, $hours);

            for ($at = CarbonImmutable::instance($one->next_at); $at->lessThan($until) && count($told) < self::MOST_TIMES; $at = $cadence->after($at)) {
                $told[] = ['schedule' => (int) $one->id, 'does' => $one->does, 'names' => $one->names, 'who' => $one->deployment === null ? null : Who::employee($one->deployment), 'at' => $at->toIso8601String(), 'there' => OfficeHours::there($at, $hours['zone']), 'day' => $cadence->slot($at)];
            }
        }

        usort($told, static fn (array $one, array $other): int => [$one['at'], $one['schedule']] <=> [$other['at'], $other['schedule']]);

        return response()->json(['data' => $told, 'meta' => ['until' => $until->toIso8601String(), 'zone' => $hours['zone'], 'clock' => Words::zone($hours['zone']), 'is_all' => count($told) < self::MOST_TIMES]]);
    }

    /**
     * The next times a rhythm would have here, by the clock, the weekend and the quiet hours of the office. Nothing is
     * kept: whoever sets one, moves one or turns one on sees them before.
     */
    public function when(WhenItComesRequest $request, WorkforceOffice $office): JsonResponse
    {
        $of = $request->validated('schedule');
        $known = $of === null ? null : $this->found($office, (int) $of);
        $one = new WorkforceSchedule($request->rhythm());
        $hours = $this->hours->of($office);
        $cadence = $this->hours->cadence($one, $office, $hours);
        $times = [$cadence->after(now(), $known?->last_slot)];

        while (count($times) < self::TIMES_SHOWN) {
            $times[] = $cadence->after(end($times));
        }

        return response()->json([
            'data' => array_map(static fn (CarbonImmutable $at): array => ['at' => $at->toIso8601String(), 'there' => OfficeHours::there($at, $hours['zone'])], $times),
            'meta' => $this->hoursOf($office, $request->user()),
        ]);
    }

    /**
     * Whom of its AI employees work can come to by itself. It is asked with the right that sets schedules, and names
     * nobody the list of the staff does not name to this reader. Whether they may give work is said with it.
     */
    public function whom(Request $request, WorkforceOffice $office, WorksToday $works): JsonResponse
    {
        $staff = WorkforceDeployment::query()->with(['employee', 'department', 'version', 'responsible.role', 'responsible.permissionOverrides'])->seenBy($request->user())->where('office_id', $office->id)
            ->whereIn('state', [WorkforceDeployment::ACTIVE, WorkforceDeployment::LIMITED])->orderBy('id')->get()
            ->filter(static fn (WorkforceDeployment $one): bool => $works->whyNot($one, $office) === [])->map(static fn (WorkforceDeployment $one): array => ['plans' => Team::isChief($one)] + (array) Who::employee($one));

        return response()->json(['data' => $staff->values(), 'meta' => ['may' => OrderBoard::mayBeGivenBy($request->user(), $office) ? ['give'] : []]]);
    }

    public function fits(Request $request, WorkforceOffice $office, DayThatFits $fits): JsonResponse
    {
        return response()->json([
            'data' => array_map(fn (array $one): array => ['work' => $one['method'] === null ? null : $this->book->called(null, $one['method']), 'deployment' => $one['deployment'] === null ? null : (int) $one['deployment']->id, 'who' => $one['deployment'] === null ? null : Who::employee($one['deployment']), 'why_not' => OpsAnswer::why($one['why_not'])] + $one, $fits->of($office)),
            'meta' => $this->hoursOf($office, $request->user()),
        ]);
    }

    public function store(SetScheduleRequest $request, WorkforceOffice $office): JsonResponse
    {
        $isTheDay = $request->validated('does') === WorkforceSchedule::DAY_END;
        $isAProject = $request->validated('does') === WorkforceSchedule::PROJECT;
        $who = $isTheDay ? null : WorkforceDeployment::query()->seenBy($request->user())->where('office_id', $office->id)->find((int) $request->validated('deployment'));

        if (! $isTheDay && $who === null) {
            return Refusal::because(['employee_not_there'], OpsAnswer::WORDS);
        }

        $says = $request->says();
        $says += ['names' => $isTheDay ? ['en' => (string) __('workforce_ops.fits.end_of_the_day', [], 'en'), 'ar' => (string) __('workforce_ops.fits.end_of_the_day', [], 'ar')] : ($isAProject ? array_fill_keys(['en', 'ar'], Str::limit((string) $request->validated('question'), 117)) : $this->book->called($says['skill_key'] ?? null, $says['method_key'] ?? null))];
        [$one, $problems] = $this->book->add($office, $who, $says, $request->user(), $isAProject);

        return $one === null ? self::refused($problems) : $this->told($request, $office, $this->found($office, (int) $one->id), 201);
    }

    public function update(SetScheduleRequest $request, WorkforceOffice $office, int $schedule): JsonResponse
    {
        $one = $this->found($office, $schedule);

        return $this->after($request, $office, $one, $this->book->change($one, $office, $request->says(), $request->user(), (int) $request->validated('seen')));
    }

    public function turnOn(SeenScheduleRequest $request, WorkforceOffice $office, int $schedule): JsonResponse
    {
        $one = $this->found($office, $schedule);

        return $this->after($request, $office, $one, $this->book->turnOn($one, $office, $request->user(), (int) $request->validated('seen')));
    }

    public function end(SeenScheduleRequest $request, WorkforceOffice $office, int $schedule): JsonResponse
    {
        $one = $this->found($office, $schedule);

        return $this->after($request, $office, $one, $this->book->endByHand($one, $office, $request->user(), (int) $request->validated('seen')));
    }

    /** A pause is a hold like any other: it stands on the page of the holds too, and stops what is under way. */
    public function pause(SeenScheduleRequest $request, WorkforceOffice $office, int $schedule): JsonResponse
    {
        $one = $this->found($office, $schedule);

        return $this->after($request, $office, $one, $this->book->asSeen($one, (int) $request->validated('seen'), fn (WorkforceSchedule $now): array => $now->state === WorkforceSchedule::ON
            ? $this->desk->place($office, WorkforceHold::SCHEDULE, (int) $now->id, (string) $request->validated('why'), $request->user())[1] : ['it_is_not_on']));
    }

    public function goOn(SeenScheduleRequest $request, WorkforceOffice $office, int $schedule): JsonResponse
    {
        $one = $this->found($office, $schedule);

        return $this->after($request, $office, $one, $this->book->asSeen($one, (int) $request->validated('seen'), function (WorkforceSchedule $now) use ($request, $office): array {
            $hold = $this->holds->standing($office, WorkforceHold::SCHEDULE, (int) $now->id);

            return $hold === null ? ['it_is_not_paused'] : $this->desk->lift($hold, $office, $request->user(), $request->validated('why'));
        }));
    }

    public function quiet(QuietHoursRequest $request, WorkforceOffice $office): JsonResponse
    {
        $problems = $this->hours->keepQuiet($office, $request->validated('from'), $request->validated('until'), $request->user());

        return $problems === [] ? response()->json(['data' => $this->hoursOf($office->refresh()->load('members'), $request->user())]) : self::refused($problems);
    }

    /** @param  list<string>  $problems */
    private function after(Request $request, WorkforceOffice $office, WorkforceSchedule $one, array $problems): JsonResponse
    {
        return $problems === [] ? $this->told($request, $office, $this->found($office, (int) $one->id)) : self::refused($problems);
    }

    /** @param  list<string>  $problems */
    private static function refused(array $problems): JsonResponse
    {
        return Refusal::because($problems, OpsAnswer::WORDS, match (true) {
            $problems === ['not_permitted'] => 403, $problems === [ScheduleBook::CHANGED] => 409, default => 422,
        });
    }

    private function told(Request $request, WorkforceOffice $office, WorkforceSchedule $one, int $status = 200): JsonResponse
    {
        return response()->json(['data' => $this->answer->schedules([$one], $office, $request->user())[0] + ['before' => array_map(static fn (array $turn): array => ['why' => OpsAnswer::why($turn['why'])] + $turn, ScheduleTurns::before($one, $office))]], $status);
    }

    private function all(WorkforceOffice $office)
    {
        return WorkforceSchedule::query()->where('office_id', $office->id)->with(['deployment.employee', 'deployment.department']);
    }

    private function found(WorkforceOffice $office, int $schedule): WorkforceSchedule
    {
        return $this->all($office)->findOrFail($schedule);
    }

    /** @return array<string, mixed> */
    private function hoursOf(WorkforceOffice $office, User $reader): array
    {
        $hours = $this->hours->of($office);

        return [
            'zone' => $hours['zone'], 'clock' => Words::zone($hours['zone']), 'quiet_hours' => $hours['quiet'] === null ? null : ['from' => $hours['quiet'][0], 'until' => $hours['quiet'][1]],
            // Not known is not "none": what comes on every day of work then comes on every day.
            'off_days' => $hours['off_days'], 'may' => OfficesInReach::holdsFor($reader, Permissions::WORKFORCE_SCHEDULE, $office) ? ['add', 'keep_quiet'] : [],
        ];
    }
}
