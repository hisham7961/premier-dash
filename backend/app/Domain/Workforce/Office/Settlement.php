<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Office;

use App\Domain\Workforce\Actor;
use App\Domain\Workforce\Events\EventType;
use App\Domain\Workforce\Events\OfficeEvent;
use App\Domain\Workforce\Events\OfficeEvents;
use App\Domain\Workforce\Offices\OfficeClock;
use App\Domain\Workforce\Offices\OfficeContext;
use App\Domain\Workforce\Staff\TemplateCatalogue;
use App\Models\User;
use App\Models\WorkforceDepartment;
use App\Models\WorkforceDeployment;
use App\Models\WorkforceEmployee;
use App\Models\WorkforceLayout;
use App\Models\WorkforceOffice;
use App\Models\WorkforcePerson;
use App\Models\WorkforceSeat;
use Closure;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The one writer of layouts that hold and of desks. It reads from the registry who belongs to an office, asks
 * {@see LayoutPlanner}, and writes down what is different: a version of the house where it changed, a desk where
 * somebody has another, and an event for each. Run twice it writes nothing.
 */
final readonly class Settlement
{
    /** How many of the last things whoever arranges was told are kept. */
    private const TOLD = 20;

    /** At work or paused: whoever is paused keeps the desk, and the chair is empty. */
    public const SEATED = [WorkforceDeployment::ACTIVE, WorkforceDeployment::LIMITED, WorkforceDeployment::SUSPENDED];

    public function __construct(private OfficeContext $offices, private OfficeEvents $events, private OfficeClock $clock) {}

    /**
     * One change of the house at a time, with the records of this office in reach and no others.
     *
     * @template T
     *
     * @param  Closure(): T  $work
     * @return T
     */
    public function alone(WorkforceOffice $office, Closure $work): mixed
    {
        return DB::transaction(function () use ($office, $work): mixed {
            DB::select("select pg_advisory_xact_lock(hashtext('workforce seats'), ?)", [(int) $office->id]);

            return $this->offices->upkeep($work, $office);
        });
    }

    /** The version that holds now. */
    public function current(WorkforceOffice $office): ?WorkforceLayout
    {
        return WorkforceLayout::query()->where('office_id', $office->id)->where('state', WorkforceLayout::CURRENT)->first();
    }

    /**
     * The house and the desks as they would be. Nothing is written.
     *
     * @param  array<string, mixed>|null  $arranged  the house as somebody wants it from now on
     * @param  array<string, array{room: string, seat: string, hand?: bool}>  $put
     * @return array{rows: Collection<string, WorkforceSeat>, plan: array<string, mixed>}
     */
    public function plan(WorkforceOffice $office, ?WorkforceLayout $current, ?array $arranged = null, array $put = []): array
    {
        $rows = WorkforceSeat::query()->where('office_id', $office->id)->orderBy('id')->get()->keyBy(static fn (WorkforceSeat $one): string => $one->key());
        $needs = $this->needs($office, $rows);
        $as = array_column(array_map(static fn (Occupant $one): array => [$one->key, $one], $needs->occupants), 1, 0);
        $seats = [];

        foreach ($rows as $key => $row) {
            if ($row->left_at === null) {
                $seats[$key] = ['room' => $row->room, 'seat' => $row->seat, 'department' => $row->department_id, 'as' => $row->sits_as, 'hand' => $row->by_hand];
            }
        }

        foreach ($put as $key => $desk) {
            if (isset($as[$key])) {
                $seats[$key] = $desk + ['department' => $as[$key]->department, 'as' => $as[$key]->as, 'hand' => true];
            }
        }

        return ['rows' => $rows, 'plan' => LayoutPlanner::plan($needs, ['layout' => $arranged ?? $current?->body, 'seats' => $seats, 'empty' => $current->empty ?? []])];
    }

    /**
     * Brings house and desks in line with the registry. Called within {@see alone()}.
     *
     * @param  array<string, mixed>|null  $arranged  the house as somebody wants it from now on
     * @param  array<string, array{room: string, seat: string, hand?: bool}>  $put  who is put where, by hand unless it says otherwise
     * @param  array{from?: int|null, note?: string|null}  $with
     *
     * @throws HouseCannotStand
     */
    public function settle(WorkforceOffice $office, string $why, ?User $by = null, ?array $arranged = null, array $put = [], array $with = []): WorkforceLayout
    {
        // Read before the registry: what fails while this is at work is made up after it.
        $failed = $this->failed($office)->value('house_failed_at');
        $current = $this->current($office);
        ['rows' => $rows, 'plan' => $plan] = $this->plan($office, $current, $arranged, $put);
        // As it comes back from the database, so that the same house is seen to be the same.
        $body = json_decode(json_encode($plan['layout'], JSON_THROW_ON_ERROR), true, flags: JSON_THROW_ON_ERROR);
        $told = array_map(static fn (array $one): array => $one + ['at' => now()->utc()->toIso8601ZuluString()], $plan['told']);
        $actor = $by === null ? Actor::platform() : Actor::person($by);

        $changes = $current === null || $current->body != $body;
        $this->holdUp($plan['seats'], $body, $changes && $arranged === null ? $current : null);

        if ($changes) {
            $before = $current;
            $before?->update(['state' => WorkforceLayout::PAST]);
            $current = WorkforceLayout::query()->create([
                'office_id' => $office->id, 'number' => 1 + (int) WorkforceLayout::query()->where('office_id', $office->id)->max('number'), 'state' => WorkforceLayout::CURRENT,
                'body' => $body, 'empty' => $plan['empty'], 'told' => array_slice([...($by === null ? $before->told ?? [] : []), ...$told], -self::TOLD),
                'from_number' => $with['from'] ?? $before?->number, 'why' => $why, 'note' => $with['note'] ?? null, 'made_by' => $by?->id, 'published_at' => now(),
            ]);
            // The first house is no change of one.
            $changed = $before === null ? null : new OfficeEvent(EventType::LayoutChanged, $actor, facts: ['layout' => (int) $current->id, 'number' => (int) $current->number, 'why' => $why]);
        } elseif ($current->empty != $plan['empty'] || $told !== []) {
            $current->update(['empty' => $plan['empty'], 'told' => array_slice([...$current->told, ...$this->news($current, $told)], -self::TOLD)]);
        }

        $moved = $this->write($office, $rows, $plan['seats'], $body, $actor, $why);

        foreach ([...array_filter([$changed ?? null]), ...$moved] as $event) {
            $this->events->tell($office, $event);
        }

        if ($failed !== null) {
            $this->failed($office)->where('house_failed_at', $failed)->update(['house_failed_at' => null]);
        }

        return $current;
    }

    /** The house could not follow the registry. It is made up by whoever comes next, whatever it was that changed. */
    public function remember(WorkforceOffice $office): void
    {
        $this->offices->upkeep(fn (): int => $this->failed($office)->update(['house_failed_at' => DB::raw('clock_timestamp()')]), $office);
    }

    private function failed(WorkforceOffice $office): Builder
    {
        return WorkforceOffice::query()->whereKey($office->id)->toBase();
    }

    /**
     * Nobody is given a desk that is not in the house, and what the office lays by itself can be built. What a person
     * arranged is held against the rules where it is published.
     *
     * @param  array<string, array{room: string, seat: string}>  $seats
     * @param  array<string, mixed>  $body
     * @param  WorkforceLayout|null  $by  the version it goes on from, where the office changes it by itself
     *
     * @throws HouseCannotStand
     */
    private function holdUp(array $seats, array $body, ?WorkforceLayout $by): void
    {
        $desks = [];

        foreach ($body['floors'] as $floor) {
            foreach ($floor['rooms'] as $room) {
                $desks += array_fill_keys(Blueprint::desksIn($room['pieces'] ?? []), $room['id']);
            }
        }

        $wrong = array_map(static fn (array $seat): string => 'seat '.$seat['seat'].': not there', array_values(array_filter($seats, static fn (array $seat): bool => ($desks[$seat['seat']] ?? null) !== $seat['room'])));

        if ($by !== null && ($problems = LayoutRules::problems($body)) !== []) {
            $wrong = [...$wrong, ...array_diff($problems, LayoutRules::problems($by->body))];
        }

        if ($wrong !== []) {
            throw new HouseCannotStand($wrong);
        }
    }

    /**
     * Who belongs to an office today, and as what.
     *
     * @param  Collection<string, WorkforceSeat>|null  $rows
     */
    public function needs(WorkforceOffice $office, ?Collection $rows = null): Needs
    {
        $today = $this->clock->today($office)->toDateString();
        $all = WorkforceDepartment::query()->where('office_id', $office->id)->orderBy('position')->orderBy('id')->get()->keyBy('id');
        $departments = $all->map(static function (WorkforceDepartment $one) use ($all): array {
            for ($of = $one, $steps = 0; ! isset(TemplateCatalogue::DEPARTMENTS[$of->key]) && $of->parent_id !== null && $steps < 40; $steps++) {
                $of = $all[$of->parent_id];
            }

            return ['id' => (int) $one->id, 'trade' => Catalogue::tradeOf($of->key), 'open' => $one->archived_at === null, 'parent' => $one->parent_id === null ? null : (int) $one->parent_id];
        });
        $of = static fn (mixed $department): ?array => $department !== null && ($departments[$department]['open'] ?? false) ? $departments[$department] : null;
        $before = static fn (string $key): ?string => $rows?->get($key)?->seat;
        $occupants = [];

        foreach (WorkforceDeployment::query()->where('office_id', $office->id)->whereIn('state', self::SEATED)->with('employee')->orderBy('id')->get() as $one) {
            $department = $of($one->department_id);
            $isExecutive = $one->employee?->officer !== null || (TemplateCatalogue::get($one->employee?->template_key)->executive ?? false);
            $occupants[] = new Occupant('d'.$one->id, $department['id'] ?? null, match (true) {
                $department === null => Occupant::SHARED,
                (int) $all[$department['id']]->lead_deployment_id === (int) $one->id => Occupant::LEADS,
                $department['trade'] === 'audit' => Occupant::AUDITOR,
                $one->employee?->kind === WorkforceEmployee::SHARED => Occupant::SHARED,
                $isExecutive && $department['trade'] === 'direction' => Occupant::DIRECTION,
                $isExecutive => Occupant::OFFICER,
                default => Occupant::MEMBER,
            }, $before('d'.$one->id));
        }

        foreach (WorkforcePerson::query()->where('office_id', $office->id)->orderBy('id')->get() as $one) {
            if ($one->isHereOn($today)) {
                $department = $of($one->department_id);
                $occupants[] = new Occupant('u'.$one->id, $department['id'] ?? null, match (true) {
                    $department === null => Occupant::SHARED,
                    (int) $all[$department['id']]->manager_user_id === (int) $one->user_id => Occupant::LEADS,
                    $department['trade'] === 'audit' => Occupant::AUDITOR,
                    default => Occupant::MEMBER,
                }, $before('u'.$one->id));
            }
        }

        return new Needs(array_values($departments->all()), $occupants, $today);
    }

    /**
     * Whether the house could not follow the registry when it changed, or somebody who belongs here has no desk of
     * theirs in the house as it stands, or somebody who does not has one, or a room has stood empty long enough.
     */
    public function isBehind(WorkforceOffice $office): bool
    {
        $today = $this->clock->today($office);

        return $this->failed($office)->whereNotNull('house_failed_at')->exists() || (bool) DB::scalar("select not exists (select 1 from workforce_layouts l where l.office_id = :o1 and l.state = 'current')
            or exists (select 1 from workforce_seats s where s.office_id = :o7 and s.left_at is null and (s.room, split_part(s.seat, ':', 1)) not in (
                select r ->> 'id', p ->> 'id' from workforce_layouts l, jsonb_array_elements(l.body -> 'floors') f, jsonb_array_elements(f -> 'rooms') r, jsonb_array_elements(r -> 'pieces') p
                where l.office_id = :o8 and l.state = 'current' and p ->> 'id' is not null))
            or exists (select 1 from workforce_layouts l, jsonb_each_text(case when jsonb_typeof(l.empty) = 'object' then l.empty else '{}'::jsonb end) e where l.office_id = :o2 and l.state = 'current' and e.value <= :long)
            or exists (select 1 from (select id, department_id from workforce_deployments where office_id = :o3 and state in ('active', 'limited', 'suspended')) d
                full join (select deployment_id, department_id from workforce_seats where office_id = :o4 and left_at is null and deployment_id is not null) s on s.deployment_id = d.id
                where d.id is null or s.deployment_id is null or d.department_id is distinct from s.department_id)
            or exists (select 1 from (select id, department_id from workforce_people where office_id = :o5 and coalesce(from_on, :t1) <= :t2 and coalesce(until_on, :t3) >= :t4) p
                full join (select person_id, department_id from workforce_seats where office_id = :o6 and left_at is null and person_id is not null) s on s.person_id = p.id
                where p.id is null or s.person_id is null or p.department_id is distinct from s.department_id)", [
            'o1' => $office->id, 'o2' => $office->id, 'o3' => $office->id, 'o4' => $office->id, 'o5' => $office->id, 'o6' => $office->id, 'o7' => $office->id, 'o8' => $office->id,
            'long' => $today->subDays(LayoutPlanner::EMPTY_DAYS)->toDateString(),
            't1' => $today->toDateString(), 't2' => $today->toDateString(), 't3' => $today->toDateString(), 't4' => $today->toDateString(),
        ]);
    }

    /**
     * @param  Collection<string, WorkforceSeat>  $rows
     * @param  array<string, array{room: string, seat: string, department: int|null, as: string, hand: bool}>  $seats
     * @param  array<string, mixed>  $body
     * @return list<OfficeEvent>
     */
    private function write(WorkforceOffice $office, Collection $rows, array $seats, array $body, Actor $actor, string $why): array
    {
        $floors = [];

        foreach ($body['floors'] as $floor) {
            $floors += array_fill_keys(array_column($floor['rooms'], 'id'), $floor['id']);
        }

        $events = [];
        $moves = static fn (WorkforceSeat $row, ?array $to): bool => $row->left_at === null && ($to === null || $to['seat'] !== $row->seat);
        $tell = static function (string $key, array $facts, ?int $department) use (&$events, $actor, $why): void {
            $id = (int) substr($key, 1);
            $events[] = new OfficeEvent(EventType::SeatChanged, $actor, deployment: $key[0] === 'd' ? $id : null, department: $department, person: $key[0] === 'u' ? $id : null, facts: $facts + ['why' => $why]);
        };
        $leaving = $rows->filter(static fn (WorkforceSeat $row, string $key): bool => $moves($row, $seats[$key] ?? null));
        // Every desk that is given up is free before it is given to anybody.
        WorkforceSeat::query()->whereKey($leaving->pluck('id')->all())->update(['left_at' => now(), 'updated_at' => now()]);

        foreach ($leaving as $key => $row) {
            if (! isset($seats[$key])) {
                $tell($key, ['room' => null, 'seat' => null, 'floor' => null], $row->department_id);
            }
        }

        foreach ($seats as $key => $seat) {
            $row = $rows[$key] ?? null;
            $is = ['room' => $seat['room'], 'seat' => $seat['seat'], 'department_id' => $seat['department'], 'sits_as' => $seat['as'], 'by_hand' => $seat['hand']];
            $isNew = $row === null || $row->left_at !== null || $row->seat !== $seat['seat'];

            if (! $isNew && $row->only(array_keys($is)) == $is) {
                continue;
            }

            WorkforceSeat::query()->updateOrCreate(['office_id' => $office->id, $key[0] === 'd' ? 'deployment_id' : 'person_id' => (int) substr($key, 1)], $is + ($isNew ? ['since' => now(), 'left_at' => null] : []));

            if ($isNew) {
                $tell($key, ['room' => $seat['room'], 'seat' => $seat['seat'], 'floor' => $floors[$seat['room']] ?? null], $seat['department']);
            }
        }

        return $events;
    }

    /**
     * What was not told yet: somebody who found no place is told of once.
     *
     * @param  list<array<string, mixed>>  $told
     * @return list<array<string, mixed>>
     */
    private function news(WorkforceLayout $current, array $told): array
    {
        $known = array_map(static fn (array $one): string => $one['what'].'|'.$one['room'].'|'.$one['who'], $current->told);

        return array_values(array_filter($told, static fn (array $one): bool => ! in_array($one['what'].'|'.$one['room'].'|'.$one['who'], $known, true)));
    }
}
