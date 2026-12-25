<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Rhythm;

use App\Domain\Access\Book;
use App\Domain\Support\WorkTurns;
use App\Domain\Workforce\Actor;
use App\Domain\Workforce\Events\EventType;
use App\Domain\Workforce\Events\OfficeEvent;
use App\Domain\Workforce\Events\OfficeEvents;
use App\Domain\Workforce\Governance\HoldBook;
use App\Domain\Workforce\Offices\OfficeContext;
use App\Domain\Workforce\Offices\OfficesInReach;
use App\Domain\Workforce\Offices\WorkforceSwitch;
use App\Domain\Workforce\Orders\OrderStanding;
use App\Domain\Workforce\Plans\Team;
use App\Domain\Workforce\Tower\EndOfDay;
use App\Domain\Workforce\Work\Methods;
use App\Models\User;
use App\Models\WorkforceHold;
use App\Models\WorkforceOffice;
use App\Models\WorkforceProject;
use App\Models\WorkforceSchedule;
use App\Models\WorkTurn;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * What is due by a schedule becomes work, once for each of its times. {@see WorkTurns} says who has a time, so that two
 * looks at once or one that was cut off give it once.
 *
 * A time that cannot begin waits as long as it makes sense and is made up then. After that it was missed, which is
 * written down with its cause and told. Of several that went by only the last is made up, and never two at once.
 */
final readonly class ScheduleTurns
{
    public const TURN = 'workforce.schedule';

    /** Nobody looked at that moment: the server, its scheduler or the center was not running. */
    public const NOBODY_LOOKED = 'nobody_looked_at_that_time';

    /** Whoever took a time writes one row of work. Longer than this and it was cut off. */
    private const CUT_OFF_AFTER_MINUTES = 5;

    public function __construct(
        private OfficeContext $offices,
        private WorkforceSwitch $switch,
        private OfficeHours $hours,
        private ScheduleBook $book,
        private Waking $waking,
        private BeginsAProject $projects,
        private WorkTurns $turns,
        private OfficeEvents $events,
        private RhythmNotices $notices,
        private EndOfDay $days,
        private HoldBook $holds,
    ) {}

    /** @return int how many pieces of work came of what is due in all offices */
    public function goOver(): int
    {
        if (! $this->switch->isOn()) {
            return 0;
        }

        $given = 0;
        $due = $this->offices->upkeep(static fn (): array => WorkforceSchedule::query()->inForce()->where('next_at', '<=', now()->utc())
            ->orderBy('next_at')->orderBy('id')->get(['id', 'office_id'])->groupBy('office_id')->map(static fn ($some): array => $some->pluck('id')->all())->all());

        foreach ($due as $id => $schedules) {
            $office = $this->offices->upkeep(static fn (): ?WorkforceOffice => WorkforceOffice::query()->with('members')->find($id));

            foreach ($schedules as $schedule) {
                // One that cannot be done keeps no other from its time.
                try {
                    $given += (int) $this->offices->upkeep(fn (): bool => $this->due($office, (int) $schedule), $office);
                } catch (\Throwable $broken) {
                    report($broken);
                }
            }
        }

        return $given;
    }

    /** @return bool whether work came of it */
    public function due(WorkforceOffice $office, int $schedule): bool
    {
        $one = WorkforceSchedule::query()->with('deployment.version')->find($schedule);

        if ($one === null || $one->state !== WorkforceSchedule::ON || $one->next_at->isFuture()) {
            return false;
        }

        $cadence = $this->hours->cadence($one, $office);
        $last = $cadence->lastUntil($one->next_at, now());

        if ($last->greaterThan($one->next_at)) {
            // Several went by. Those before the last are over; the last is looked at like any other.
            $this->missed($one, $office, $cadence, $one->waits_why ?? self::NOBODY_LOOKED, $last, $cadence->between($one->next_at, $last));
        }

        $why = $this->whyNot($one, $office);

        return match (true) {
            $why === null => $this->begin($one, $office, $cadence),
            $why === Waking::LEFT => $this->stops($one, $office, $why, WorkforceSchedule::ENDED),
            in_array($why, Waking::STOPS, true) => $this->stops($one, $office, $why, WorkforceSchedule::STOPPED),
            ! Waking::passes($why) => $this->refused($one, $office, $cadence, $why),
            $cadence->makesSenseUntil($one->next_at)->isFuture() => $this->waits($one, $why),
            default => $this->missed($one, $office, $cadence, $why),
        };
    }

    private function whyNot(WorkforceSchedule $one, WorkforceOffice $office): ?string
    {
        if ($one->does === WorkforceSchedule::DAY_END) {
            return match (true) {
                ! $this->switch->worksFor($office) => OrderStanding::OFFICE_RESTS,
                OfficesInReach::person($one->on_behalf_of, (int) $office->id) === null => OrderStanding::PERSON_IS_GONE,
                $this->holds->standing($office, WorkforceHold::SCHEDULE, (int) $one->id) !== null => OrderStanding::HELD,
                default => null,
            };
        }

        if ($one->does === WorkforceSchedule::PROJECT && ! Team::isChief($one->deployment)) {
            return 'only_the_chief_of_staff';
        }

        return $this->waking->whyNot($office, $one->deployment, $one->person(), Waking::SCHEDULE, (int) $one->id, $one->skill_key, $one->method_key);
    }

    private function begin(WorkforceSchedule $one, WorkforceOffice $office, Cadence $cadence): bool
    {
        $slot = $cadence->slot($one->next_at);
        $isLate = $one->next_at->lessThan(now()->subMinutes((int) config('premier.workforce.schedules.grace_minutes')));

        if ($isLate && ! $cadence->makesSenseUntil($one->next_at)->isFuture()) {
            return $this->missed($one, $office, $cadence, $one->waits_why ?? self::NOBODY_LOOKED);
        }

        $turn = $this->turns->claim(self::TURN, self::whose($office), $slot, self::about($one), $one->next_at, self::CUT_OFF_AFTER_MINUTES);

        if ($turn === null) {
            $had = $this->turnOf($one, $office, $slot);

            return match (true) {
                // Somebody has it at this moment, or it is tried again in a while.
                $had?->state === WorkTurn::RUNNING, $had?->state === WorkTurn::FAILED && $had->takes < WorkTurns::TAKEN_AT_MOST => false,
                $had?->state === WorkTurn::FAILED => $this->missed($one, $office, $cadence, (string) $had->why),
                // Whoever did it was cut off before it said so here.
                $had?->state === WorkTurn::FINISHED && $one->last_slot !== $slot => $this->came($one, $cadence, $office, $slot, $had->came_to['came_to'] ?? 'told', false, $had->came_to['order'] ?? null, $had->came_to['project'] ?? null) && false,
                // The day of it was done before its hour was moved.
                default => $this->goesOn($one, $cadence),
            };
        }

        if ($one->does === WorkforceSchedule::DAY_END) {
            $told = $this->offices->within((int) $office->id, (int) $one->on_behalf_of, fn (WorkforceOffice $office, User $for): bool => $this->notices->dayEnded($office, $for, $this->days->of($office, $for, CarbonImmutable::parse($slot))));
            $this->turns->finish($turn, ['told' => $told]);

            return $this->came($one, $cadence, $office, $slot, 'told', $isLate) && false;
        }

        if ($one->does === WorkforceSchedule::PROJECT) {
            return $this->beginAProject($one, $office, $cadence, $turn, $slot, $isLate);
        }

        try {
            [$names, $purpose, $result] = $this->words($one);
            $given = $this->waking->give($office, $one->deployment, (int) $one->person(), Waking::SCHEDULE, (int) $one->id, $names, $purpose, $result, [
                'skill' => $one->method_key === null ? $one->skill_key : null, 'input' => $one->input + ($one->method_key === null ? [] : ['method' => $one->method_key]),
                'priority' => $one->priority, 'risk' => $one->risk, 'key' => 'schedule:'.$one->id.':'.$slot, 'about' => 'schedule:'.$one->id, 'evidence' => $slot,
            ]);
        } catch (\Throwable $broken) {
            $this->turns->fail($turn, 'went_wrong');

            throw $broken;
        }

        if ($given->order === null) {
            $this->turns->refuse($turn, $given->problems[0] ?? 'went_wrong');

            return $this->refused($one, $office, $cadence, $given->problems[0] ?? 'went_wrong');
        }

        // The last one is not finished, so this one is the same piece of work and no second beside it.
        $cameTo = match (true) {
            ! $given->created && $given->order->dedupe_key !== $this->keyOf($one, $slot) => 'still_open',
            $isLate => 'made_up',
            default => 'given',
        };
        $this->turns->finish($turn, ['order' => (int) $given->order->id, 'came_to' => $cameTo]);
        $this->came($one, $cadence, $office, $slot, $cameTo, $isLate, (int) $given->order->id);

        return $given->created;
    }

    /** What is asked for becomes a plan. The one before is finished first, as with any other work. */
    private function beginAProject(WorkforceSchedule $one, WorkforceOffice $office, Cadence $cadence, WorkTurn $turn, string $slot, bool $isLate): bool
    {
        try {
            $open = $one->last_project_id === null ? null : WorkforceProject::query()->find($one->last_project_id);
            [$project, $problems, $isNew] = $open?->isOpen() === true ? [$open, [], false]
                : $this->projects->ask($office, $one->deployment, (int) $one->person(), (string) $one->input['question'], Waking::SCHEDULE, (int) $one->id, 'schedule:'.$one->id.':'.$slot, ['priority' => $one->priority]);
        } catch (\Throwable $broken) {
            $this->turns->fail($turn, 'went_wrong');

            throw $broken;
        }

        if ($project === null) {
            $this->turns->refuse($turn, $problems[0] ?? 'went_wrong');

            return $this->refused($one, $office, $cadence, $problems[0] ?? 'went_wrong');
        }

        // Cut off between the project and this line, the hour finds the project it made itself.
        $cameTo = ! $isNew && $project->once_as !== 'schedule:'.$one->id.':'.$slot ? 'still_open' : ($isLate ? 'made_up' : 'given');
        $this->turns->finish($turn, ['project' => (int) $project->id, 'came_to' => $cameTo]);
        $this->came($one, $cadence, $office, $slot, $cameTo, $isLate, null, (int) $project->id);

        return $isNew;
    }

    /** Done: the next one is worked out from now, so that nothing is made up twice. */
    private function came(WorkforceSchedule $one, Cadence $cadence, WorkforceOffice $office, string $slot, string $cameTo, bool $isLate, ?int $order = null, ?int $project = null): bool
    {
        DB::transaction(function () use ($one, $cadence, $office, $slot, $cameTo, $isLate, $order, $project): void {
            $isLate && $this->tell($one, $office, $slot, $one->waits_why ?? self::NOBODY_LOOKED);
            $one->fill([
                'last_slot' => $slot, 'last_came_to' => $cameTo, 'last_why' => $isLate ? ($one->waits_why ?? self::NOBODY_LOOKED) : null, 'last_at' => now(), 'last_order_id' => $order ?? $one->last_order_id, 'last_project_id' => $project ?? $one->last_project_id,
                'missed_in_a_row' => 0, 'waits_why' => null, 'next_at' => $cadence->after(now()),
            ])->save();
        });

        return true;
    }

    private function goesOn(WorkforceSchedule $one, Cadence $cadence): bool
    {
        $one->fill(['next_at' => $cadence->after(now()), 'waits_why' => null])->save();

        return false;
    }

    private function waits(WorkforceSchedule $one, string $why): bool
    {
        $one->waits_why === $why || $one->fill(['waits_why' => $why])->save();

        return false;
    }

    /** It is over, and why. With `until`, a later one of its times comes next and is still to be looked at. */
    private function missed(WorkforceSchedule $one, WorkforceOffice $office, Cadence $cadence, string $why, ?CarbonImmutable $until = null, int $times = 1): bool
    {
        $slot = $cadence->slot($one->next_at);
        $turn = $this->turns->claim(self::TURN, self::whose($office), $slot, self::about($one), $one->next_at, self::CUT_OFF_AFTER_MINUTES);

        return $this->over($one, $office, $slot, 'missed', $why, $until ?? $cadence->after(now()), $times, $turn);
    }

    /** Asked today, the answer is no. The next time it is asked again. */
    private function refused(WorkforceSchedule $one, WorkforceOffice $office, Cadence $cadence, string $why): bool
    {
        $slot = $cadence->slot($one->next_at);

        return $this->over($one, $office, $slot, 'refused', $why, $cadence->after(now()), 1, $this->turns->claim(self::TURN, self::whose($office), $slot, self::about($one), $one->next_at, self::CUT_OFF_AFTER_MINUTES));
    }

    private function over(WorkforceSchedule $one, WorkforceOffice $office, string $slot, string $cameTo, string $why, CarbonImmutable $next, int $times, ?WorkTurn $turn): bool
    {
        $isNew = DB::transaction(function () use ($one, $office, $slot, $cameTo, $why, $next, $times, $turn): bool {
            $turn === null || $this->turns->refuse($turn, $cameTo.':'.$why);
            $this->tell($one, $office, $slot, $why);
            $isNew = $one->missed_in_a_row === 0 || $one->last_why !== $why;
            $one->fill(['last_slot' => $slot, 'last_came_to' => $cameTo, 'last_why' => mb_substr($why, 0, 80), 'last_at' => now(), 'missed_in_a_row' => $one->missed_in_a_row + $times, 'waits_why' => null, 'next_at' => $next])->save();

            return $isNew;
        });
        // The same cause day after day is told once.
        $isNew && $this->notices->missed($one, $office, $slot, $cameTo, $why);

        return false;
    }

    private function stops(WorkforceSchedule $one, WorkforceOffice $office, string $why, string $state): bool
    {
        $this->book->end($one, $why, $state);
        $this->notices->stopped($one, $office, $why);

        return false;
    }

    private function tell(WorkforceSchedule $one, WorkforceOffice $office, string $slot, string $why): void
    {
        $this->events->tell($office, new OfficeEvent(EventType::ScheduleMissed, Actor::platform(), deployment: $one->deployment_id, department: $one->deployment?->department_id, facts: ['schedule' => (int) $one->id, 'slot' => $slot, 'why' => $why]));
    }

    /** @return array{0: array{en: string, ar: string}, 1: array{en: string, ar: string}, 2: array{en: string, ar: string}} title, purpose, what is to come out */
    private function words(WorkforceSchedule $one): array
    {
        $names = ['en' => (string) ($one->names['en'] ?? $one->names['ar'] ?? ''), 'ar' => (string) ($one->names['ar'] ?? $one->names['en'] ?? '')];
        $method = $one->method_key === null ? null : Methods::all()[$one->method_key];
        $said = trim((string) $one->purpose);
        $each = static fn (string $key): array => ['en' => (string) __('workforce_ops.'.$key, ['name' => $names['en'], 'every' => __('workforce_ops.every.'.$one->every, [], 'en')], 'en'), 'ar' => (string) __('workforce_ops.'.$key, ['name' => $names['ar'], 'every' => __('workforce_ops.every.'.$one->every, [], 'ar')], 'ar')];

        return [$names, $said !== '' ? ['en' => $said, 'ar' => $said] : $each('purpose_of_a_schedule'), $method?->purpose ?? $each('result_of_a_schedule')];
    }

    private function keyOf(WorkforceSchedule $one, string $slot): string
    {
        return 'k:'.hash('sha256', 'schedule:'.$one->id.':'.$slot);
    }

    private static function about(WorkforceSchedule $one): string
    {
        return 'schedule:'.$one->id;
    }

    /** A turn is kept for the company of the office, in a group for the one named first. */
    public static function whose(WorkforceOffice $office): Book
    {
        return Book::ofEntity($office->companyIds()[0]);
    }

    private function turnOf(WorkforceSchedule $one, WorkforceOffice $office, string $slot): ?WorkTurn
    {
        return self::whose($office)->narrow(WorkTurn::query()->withoutCompanyScope())->where(['what' => self::TURN, 'about' => self::about($one), 'slot' => $slot])->first();
    }

    /** What came of its last times, the latest first. @return list<array{slot: string, state: string, why: string|null, came_to: string|null, order: int|null, project: int|null, at: string}> */
    public static function before(WorkforceSchedule $one, WorkforceOffice $office, int $most = 30): array
    {
        return self::whose($office)->narrow(WorkTurn::query()->withoutCompanyScope())->where(['what' => self::TURN, 'about' => self::about($one)])->orderByDesc('slot')->limit($most)->get()
            ->map(static fn (WorkTurn $turn): array => [
                'slot' => (string) $turn->slot, 'state' => (string) $turn->state, 'why' => $turn->why === null ? null : (string) last(explode(':', $turn->why, 2)),
                // One that was not begun keeps in its reason which of the two it was: missed, or refused.
                'came_to' => $turn->came_to['came_to'] ?? ($turn->state === WorkTurn::REFUSED && $turn->why !== null ? explode(':', $turn->why, 2)[0] : null),
                'order' => $turn->came_to['order'] ?? null, 'project' => $turn->came_to['project'] ?? null, 'at' => $turn->taken_at->toIso8601String(),
            ])->all();
    }
}
