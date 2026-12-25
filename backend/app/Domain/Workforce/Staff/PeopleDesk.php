<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Staff;

use App\Domain\Access\Permissions;
use App\Domain\Workforce\Actor;
use App\Domain\Workforce\Contracts\Seats;
use App\Domain\Workforce\Events\EventType;
use App\Domain\Workforce\Events\OfficeEvent;
use App\Domain\Workforce\Events\OfficeEvents;
use App\Domain\Workforce\Governance\VersionRequests;
use App\Domain\Workforce\Offices\OfficeClock;
use App\Domain\Workforce\Offices\OfficesInReach;
use App\Domain\Workforce\Offices\OfficeTrail;
use App\Models\User;
use App\Models\WorkforceDepartment;
use App\Models\WorkforceDeployment;
use App\Models\WorkforceOffice;
use App\Models\WorkforcePerson;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Support\Facades\DB;

/**
 * The only writer of the colleagues of an office: people of the platform who reach it already, with their part, title,
 * department and manager there. It makes no account and gives no right. How somebody stands is said by themselves and
 * by nobody else, and nothing about them is watched.
 *
 * Whoever leaves hands over first: what they answer for, manage or review goes to somebody who is named, and work
 * that is open on their name stands in the way until the board gave it to another. The assistant that worked for them
 * alone is for nobody else and retires with them. Whose last day passed while something was still theirs hands it over
 * in the same way.
 *
 * The colleague handed in is the one its reader saw: one that was read before somebody else changed them is refused
 * with `changed_meanwhile`. What they say of themselves is on no form of anybody else and is not counted.
 */
final readonly class PeopleDesk
{
    public function __construct(private OfficeTrail $trail, private OfficeEvents $events, private Seats $seats, private OfficeClock $clock, private StaffPlaces $places, private StaffDesk $staff, private StaffEvents $history, private StillHere $here, private VersionRequests $requests) {}

    /**
     * Takes somebody in, or back.
     *
     * @param  array<string, mixed>  $given  part, title_en, title_ar, department_id, manager_user_id, from_on, until_on
     * @return array{0: WorkforcePerson|null, 1: list<string>}
     */
    public function takeIn(WorkforceOffice $office, int $user, array $given, User $by): array
    {
        $person = null;
        $problems = $this->deciding($office, $by, Permissions::WORKFORCE_STAFF, function () use ($office, $user, $given, $by, &$person): array {
            $person = WorkforcePerson::query()->where('office_id', $office->id)->where('user_id', $user)->lockForUpdate()->first();
            $today = $this->clock->today($office)->toDateString();
            $back = $person?->hasLeftBy($today) === true;
            $problems = [
                ...array_keys(array_filter([
                    'person_is_not_here' => OfficesInReach::person($user, (int) $office->id) === null,
                    'is_a_colleague_already' => $person !== null && ! $back,
                ])),
                ...$this->wrong($office, $given, $user),
            ];

            if ($problems === []) {
                $person ??= new WorkforcePerson(['office_id' => $office->id, 'user_id' => $user]);
                $person->fill(['from_on' => $today, 'until_on' => null] + ($back ? ['standing_at' => null, 'standing' => 'available', 'standing_until' => null, 'lock_version' => $person->lock_version + 1] : []));
                $person->fill(array_intersect_key($given, self::GIVEN))->save();
                $this->happened('workforce.person.taken_in', 'taken_in', $office, $person, $by);
            }

            return $problems;
        });

        return [$problems === [] ? $person?->refresh() : null, $problems];
    }

    /**
     * Another part, title, department, manager or other days. The end is set by {@see leave()}.
     *
     * @param  array<string, mixed>  $given  what is not named stays
     * @return list<string>
     */
    public function change(WorkforcePerson $person, array $given, User $by): array
    {
        $office = $person->office()->with('members')->firstOrFail();

        return $this->deciding($office, $by, Permissions::WORKFORCE_STAFF, function () use ($person, $office, $given, $by): array {
            $now = WorkforcePerson::query()->lockForUpdate()->findOrFail($person->id);

            if ($now->lock_version !== $person->lock_version) {
                return ['changed_meanwhile'];
            }

            $given = array_diff_key(array_intersect_key($given, self::GIVEN), ['until_on' => true]);
            $problems = [
                ...($now->hasLeftBy($this->clock->today($office)->toDateString()) ? ['has_left'] : []),
                ...$this->wrong($office, $given, (int) $now->user_id),
            ];

            if ($problems === []) {
                $now->fill($given);
                $changed = array_keys($now->getDirty());

                if ($changed !== []) {
                    $now->lock_version++;
                    $now->save();
                    $this->happened('workforce.person.changed', 'changed', $office, $now, $by, ['changed' => $changed]);
                }

                $person->setRawAttributes($now->getAttributes(), true)->unsetRelations();
            }

            return $problems;
        });
    }

    /**
     * How somebody is drawn in the office, chosen by themselves and by nobody else.
     *
     * @param  array{cast: string, cloth: string, accent: string}  $look
     * @return list<string>
     */
    public function dress(WorkforcePerson $person, array $look, User $by): array
    {
        $office = $person->office()->with('members')->firstOrFail();

        if ((int) $person->user_id !== (int) $by->id) {
            return ['only_they_choose_their_look'];
        }

        if (! TemplateCatalogue::isALook($look)) {
            return ['look_not_known'];
        }

        DB::transaction(function () use ($person, $office, $look, $by): void {
            $now = WorkforcePerson::query()->lockForUpdate()->findOrFail($person->id);
            $now->fill(['look' => $look]);

            if ($now->isDirty()) {
                $now->save();
                $this->happened('workforce.person.changed', 'changed', $office, $now, $by, ['changed' => ['look']]);
            }

            $person->setRawAttributes($now->getAttributes(), true)->unsetRelations();
        });

        return [];
    }

    /**
     * How somebody stands, said by themselves.
     *
     * @return list<string>
     */
    public function stand(WorkforcePerson $person, string $standing, ?CarbonImmutable $until, User $by): array
    {
        $office = $person->office()->with('members')->firstOrFail();

        if ((int) $person->user_id !== (int) $by->id) {
            return ['only_they_say_how_they_stand'];
        }

        if (! in_array($standing, WorkforcePerson::STANDINGS, true) || ($until !== null && $until->isPast())) {
            return ['standing_not_known'];
        }

        DB::transaction(function () use ($person, $office, $standing, $until, $by): void {
            $now = WorkforcePerson::query()->lockForUpdate()->findOrFail($person->id);
            $from = $now->standsAs();
            $now->fill(['standing' => $standing, 'standing_until' => $standing === 'available' ? null : $until?->utc(), 'standing_at' => now()])->save();
            $person->setRawAttributes($now->getAttributes(), true)->unsetRelations();

            if ($from !== $standing) {
                $this->events->tell($office, new OfficeEvent(EventType::PersonStanding, Actor::person($by), department: $now->department_id === null ? null : (int) $now->department_id, person: (int) $now->id, facts: ['from' => $from, 'to' => $standing, 'until' => $now->standing_until?->utc()->toIso8601ZuluString()]));
            }
        });

        return [];
    }

    /**
     * What stays behind when somebody goes.
     *
     * @return array{answers_for: list<int>, manages: list<int>, reviews: list<int>, departments: list<int>, people: list<int>, assistants: list<int>, open_orders: int} employees by the number of their deployment; their own assistant is told apart, for it goes to nobody
     */
    public function leavesBehind(WorkforcePerson $person): array
    {
        $assistants = $person->assistants()->orderBy('id')->pluck('id')->map(intval(...))->all();
        $employees = static fn (string $column): array => WorkforceDeployment::query()->where('office_id', $person->office_id)->where($column, $person->user_id)->where('state', '<>', WorkforceDeployment::RETIRED)->whereKeyNot($assistants)->orderBy('id')->pluck('id')->map(intval(...))->all();

        return [
            'answers_for' => $employees('responsible_user_id'), 'manages' => $employees('manager_user_id'), 'reviews' => $employees('reviewer_user_id'),
            'departments' => WorkforceDepartment::query()->where('office_id', $person->office_id)->where('manager_user_id', $person->user_id)->whereNull('archived_at')->orderBy('id')->pluck('id')->map(intval(...))->all(),
            'people' => WorkforcePerson::query()->where('office_id', $person->office_id)->where('manager_user_id', $person->user_id)->orderBy('id')->pluck('id')->map(intval(...))->all(),
            'assistants' => $assistants, 'open_orders' => Handover::openWorkOf($person)->count(),
        ];
    }

    /**
     * Whether something is still theirs that nobody else has, whether they are here or not.
     *
     * @param  array<string, mixed>  $behind  as {@see leavesBehind()} tells it
     */
    public static function isSomethingLeft(array $behind): bool
    {
        return array_filter($behind) !== [];
    }

    /**
     * Somebody goes, from today, or went and hands over now what is still theirs. Their record stays, so what they did
     * keeps its name.
     *
     * @param  User|null  $successor  takes over everything of {@see leavesBehind()} but the orders and the assistant
     * @return list<string>
     */
    public function leave(WorkforcePerson $person, ?User $successor, User $by): array
    {
        $office = $person->office()->with('members')->firstOrFail();

        return $this->deciding($office, $by, Permissions::WORKFORCE_APPOINT, function () use ($person, $office, $successor, $by): array {
            $now = WorkforcePerson::query()->lockForUpdate()->findOrFail($person->id);

            if ($now->lock_version !== $person->lock_version) {
                return ['changed_meanwhile'];
            }

            $behind = $this->leavesBehind($now);
            $today = $this->clock->today($office)->toDateString();
            $hands = self::isSomethingLeft(array_diff_key($behind, ['open_orders' => true, 'assistants' => true]));
            $isGone = $now->hasLeftBy($today);
            $problems = array_keys(array_filter([
                'has_left' => $isGone && ! self::isSomethingLeft($behind),
                'work_is_open_on_their_name' => $behind['open_orders'] > 0,
                'somebody_has_to_take_over' => $hands && $successor === null,
                'person_is_not_here' => $successor !== null && ((int) $successor->id === (int) $now->user_id || $this->here->named($successor->id, $office) === null),
            ]));

            if ($problems !== []) {
                return $problems;
            }

            $told = [];

            foreach (WorkforceDeployment::query()->whereKey(array_unique([...$behind['answers_for'], ...$behind['manages'], ...$behind['reviews']]))->orderBy('id')->lockForUpdate()->get() as $employee) {
                $was = StaffPlaces::of($employee);
                $lines = array_keys(array_filter(['responsible_user_id' => 'answers_for', 'manager_user_id' => 'manages', 'reviewer_user_id' => 'reviews'], static fn (string $of): bool => in_array((int) $employee->id, $behind[$of], true)));
                $place = array_fill_keys($lines, $successor?->id);

                if ($this->places->problems($office, StaffPlaces::after($was, $place), (int) $employee->id, $lines) !== []) {
                    return ['successor_cannot_take_over'];
                }

                $employee->update($place + ['lock_version' => $employee->lock_version + 1]);
                $this->requests->renew($office, $employee);
                $told[] = StaffEvents::placed($employee, $was, $by, because: 'person_left');
            }

            WorkforceDepartment::query()->whereKey($behind['departments'])->update(['manager_user_id' => $successor?->id, 'lock_version' => DB::raw('lock_version + 1'), 'updated_at' => now()]);
            WorkforcePerson::query()->whereKey($behind['people'])->where('user_id', '<>', $successor?->id)->update(['manager_user_id' => $successor?->id, 'lock_version' => DB::raw('lock_version + 1'), 'updated_at' => now()]);
            WorkforcePerson::query()->whereKey($behind['people'])->where('user_id', $successor?->id)->update(['manager_user_id' => null, 'lock_version' => DB::raw('lock_version + 1'), 'updated_at' => now()]);
            // Yesterday was the last day, unless they came today.
            $last = $this->clock->today($office)->subDay()->toDateString();
            $now->update(['lock_version' => $now->lock_version + 1, 'until_on' => $isGone ? $now->until_on : ($now->from_on !== null && $now->from_on->toDateString() > $last ? $now->from_on->toDateString() : $last)]);
            foreach (WorkforceDeployment::query()->whereKey($behind['assistants'])->get() as $assistant) {
                $problems = $this->staff->move($assistant, WorkforceDeployment::RETIRED, $by, 'its_person_left');

                if ($problems !== []) {
                    return $problems;
                }
            }

            $person->setRawAttributes($now->getAttributes(), true)->unsetRelations();
            $this->happened('workforce.person.left', 'left', $office, $now, $by, ['successor' => $successor?->id] + $behind);

            foreach ($told as $event) {
                $this->history->tell($office, $event);
            }

            return [];
        });
    }

    private const GIVEN = ['part' => true, 'title_en' => true, 'title_ar' => true, 'department_id' => true, 'manager_user_id' => true, 'from_on' => true, 'until_on' => true];

    /**
     * @param  array<string, mixed>  $given
     * @return list<string>
     */
    private function wrong(WorkforceOffice $office, array $given, int $user): array
    {
        $manager = $given['manager_user_id'] ?? null;
        [$from, $until] = [$given['from_on'] ?? null, $given['until_on'] ?? null];

        return array_keys(array_filter([
            'part_not_known' => array_key_exists('part', $given) && ! in_array($given['part'], WorkforcePerson::PARTS, true),
            'department_is_not_here' => ($given['department_id'] ?? null) !== null && ! WorkforceDepartment::query()->where('office_id', $office->id)->whereNull('archived_at')->whereKey($given['department_id'])->exists(),
            'person_is_not_here' => $manager !== null && $this->here->named($manager, $office) === null,
            'managers_go_round_in_a_circle' => $manager !== null && $this->isOver($office, $user, (int) $manager),
            'days_out_of_order' => $from !== null && $until !== null && (string) $until < (string) $from,
        ]));
    }

    /** Whether the first is the second or stands anywhere over them. */
    private function isOver(WorkforceOffice $office, int $one, int $other): bool
    {
        $managers = WorkforcePerson::query()->where('office_id', $office->id)->pluck('manager_user_id', 'user_id');
        $seen = [];

        while (! in_array($other, $seen, true)) {
            if ($one === $other) {
                return true;
            }

            $seen[] = $other;

            if (($managers[$other] ?? null) === null) {
                return false;
            }

            $other = (int) $managers[$other];
        }

        return false;
    }

    private function happened(string $action, string $what, WorkforceOffice $office, WorkforcePerson $person, User $by, array $changes = []): void
    {
        $this->trail->write($action, $office, $person, $by, $changes);
        $this->seats->settle($office, 'person_'.$what);
        $this->events->tell($office, new OfficeEvent(EventType::PersonPlaced, Actor::person($by), department: $person->department_id === null ? null : (int) $person->department_id, person: (int) $person->id, facts: ['what' => $what]));
    }

    /**
     * @param  Closure(): list<string>  $act
     * @return list<string>
     */
    private function deciding(WorkforceOffice $office, User $by, string $takes, Closure $act): array
    {
        if (! OfficesInReach::holdsFor($by, $takes, $office)) {
            return ['not_permitted'];
        }

        try {
            DB::transaction(static function () use ($office, $act): void {
                StaffPlaces::oneAtATime($office);
                $problems = $act();

                if ($problems !== []) {
                    throw new NothingDone($problems);
                }
            });
        } catch (NothingDone $stopped) {
            return $stopped->problems;
        }

        return [];
    }
}
