<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Office;

use App\Domain\Access\Permissions as P;
use App\Domain\Workforce\Governance\HoldDesk;
use App\Domain\Workforce\Offices\OfficeClock;
use App\Domain\Workforce\Offices\OfficesInReach;
use App\Domain\Workforce\Offices\WorkforceSwitch;
use App\Domain\Workforce\Rhythm\OfficeHours;
use App\Domain\Workforce\Staff\Looks;
use App\Domain\Workforce\Talk\MeetingRights;
use App\Domain\Workforce\Who;
use App\Models\User;
use App\Models\WorkforceDepartment;
use App\Models\WorkforceDeployment;
use App\Models\WorkforceEmployee;
use App\Models\WorkforceHold;
use App\Models\WorkforceMeeting;
use App\Models\WorkforceOffice;
use App\Models\WorkforcePerson;
use Carbon\CarbonImmutable;
use DateTimeImmutable;
use DateTimeInterface;

/**
 * Everybody in one office as they stand at this moment, each with the state, the posture and the place the records
 * give them, for one reader. Nothing here is kept: it is drawn anew at each asking, with the rights of that moment.
 */
final readonly class Picture
{
    public function __construct(private StateMapping $states, private HoldDesk $holds, private WorkforceSwitch $switch, private OfficeClock $clock) {}

    /**
     * @param  array{layout: array<string, mixed>, seats: list<array<string, mixed>>}|null  $house  as `Seats::of` gives it
     * @return array{figures: array<string, array<string, mixed>>, gatherings: list<array<string, mixed>>, counts: array<string, mixed>, moves: bool, may: list<string>, held: list<string>}
     */
    public function of(WorkforceOffice $office, User $reader, OfficeRecords $records, ?array $house): array
    {
        $places = new OfficePlaces($house);
        $trays = $records->trays($office);
        $held = OfficesInReach::heldAt($reader, $office);
        $rights = $this->rightsOf($reader, $office, $held);
        [$figures, $sit, $moves] = [[], [], false];
        $zone = $this->clock->zone($office);

        // People before employees, and whoever joined first at the head: the table is filled in this order.
        $all = [...$records->people->where('office_id', $office->id)->all(), ...$records->employees->where('office_id', $office->id)->all()];

        foreach ($all as $one) {
            $isPerson = $one instanceof WorkforcePerson;
            $stands = $isPerson ? $this->states->person($one, $records) : $this->states->employee($one, $records);
            $key = $isPerson ? 'u'.$one->user_id : 'd'.$one->id;
            $desk = $places->desk($isPerson ? 'p'.$one->id : 'd'.$one->id);
            $meeting = $stands->seen === Seen::InAMeeting ? $records->meetingOf($one) : null;
            $at = match (true) {
                $meeting !== null => $places->atTheTable($meeting['room']),
                $stands->seen === Seen::LooksAtAResult => $places->atTheWall(),
                default => null,
            };
            $seen = $at === null ? $stands->seen->atTheDesk() : $stands->seen;
            $isDrawn = $seen->place() !== 'none' && ($at !== null || $desk !== null);
            $moves = $moves || $seen->isMoving();

            if ($meeting !== null) {
                $sit[$meeting['meeting']][] = $key;
            }

            $figures[$key] = [
                'id' => $key, ...($isPerson ? self::person($one) : self::employee($one)),
                'state' => $seen->state(), 'mark' => $seen->mark(), 'posture' => $isDrawn ? $seen->posture() : 'away',
                'room' => $isDrawn ? ($at['room'] ?? $desk['room']) : null, 'seat' => $isDrawn ? ($at['seat'] ?? $desk['seat']) : null,
                'desk' => $desk === null ? null : array_diff_key($desk, ['by_hand' => 0]),
                'is_at_work' => $seen->isAtWork(), 'said' => PictureWords::say('states.'.$seen->state()), 'why' => PictureWords::why($stands->isWithheld ? 'withheld' : $stands->why),
                ...self::moment('since', $stands->since, $zone), ...self::moment('last_heard', $stands->lastHeard, $zone), 'is_withheld' => $stands->isWithheld,
                'doing' => $this->doing($stands, $records, $office), 'meeting' => $meeting['meeting'] ?? null, 'waiting' => $trays[$key] ?? 0,
                'elsewhere' => ! $isPerson && $records->worksElsewhere($one) ? PictureWords::say('why.elsewhere') : null,
                'may' => $this->may($one, $reader, $rights),
            ];
        }

        return ['figures' => $figures, 'gatherings' => $this->gatherings($office, $reader, $records, $sit), 'counts' => $this->counts($office, $records, $places, $figures), 'moves' => $moves, 'may' => array_keys(array_filter($rights)), 'held' => $held];
    }

    /**
     * What the reader may do in this office at all, asked once for all who are in the picture.
     *
     * @param  list<string>  $held
     * @return array{talk: bool, give_work: bool, review: bool, arrange: bool, costs: bool, pause: bool, pause_office: bool, meet: bool}
     */
    private function rightsOf(User $reader, WorkforceOffice $office, array $held): array
    {
        $holds = static fn (string $one): bool => $reader->actsAsOwner() || in_array($one, $held, true);
        $works = $this->switch->worksFor($office);

        return [
            'talk' => $holds(P::WORKFORCE_USE_AI) && $reader->hasPermission(P::AI_USE), 'give_work' => $works && $holds(P::WORKFORCE_ASSIGN), 'review' => $holds(P::WORKFORCE_REVIEW), 'arrange' => $holds(P::WORKFORCE_DESIGN_OFFICE),
            'costs' => $holds(P::WORKFORCE_VIEW_COSTS), 'pause' => $this->holds->mayPlace($office, WorkforceHold::EMPLOYEE, $reader), 'pause_office' => $this->holds->mayPlace($office, WorkforceHold::OFFICE, $reader), 'meet' => $works && $holds(P::WORKFORCE_ASSIGN),
        ];
    }

    /**
     * @param  array<string, bool>  $rights
     * @return list<string>
     */
    private function may(WorkforceDeployment|WorkforcePerson $one, User $reader, array $rights): array
    {
        if ($one instanceof WorkforcePerson) {
            return $rights['give_work'] && $one->user_id !== (int) $reader->id ? ['give_work'] : [];
        }

        // An assistant answers to its person alone, and nobody else gives it work.
        $isTheirs = ! $one->isPersonal() || $one->employee?->for_user_id === (int) $reader->id;
        $works = $one->isSetToWork();

        return array_keys(array_filter(['talk' => $rights['talk'] && $isTheirs && $works, 'give_work' => $rights['give_work'] && $isTheirs && $works, 'pause' => $rights['pause'] && $works]));
    }

    /** @return array<string, mixed>|null the work it stands for; null where there is none, or where nothing may be told of it */
    private function doing(Stands $stands, OfficeRecords $records, WorkforceOffice $office): ?array
    {
        $order = $stands->order === null ? null : $records->order($stands->order);

        if ($order === null) {
            return null;
        }

        $step = $stands->step === null ? null : json_decode((string) $records->runOf($order)?->step_title, true);

        return [
            'order' => (int) $order->id, 'title' => (string) $order->title, 'stage' => $order->stage->value, 'step' => is_array($step) ? ['en' => (string) ($step['en'] ?? ''), 'ar' => (string) ($step['ar'] ?? '')] : null,
            // Counted from steps that were done, and nothing where nobody knows how many there are.
            'steps_done' => $stands->stepsDone, 'steps_known' => $stands->stepsKnown,
            'steps_said' => $stands->stepsKnown === null ? null : PictureWords::say('steps', ['done' => $stands->stepsDone, 'known' => $stands->stepsKnown]),
            'to' => '/workforce/work/'.$order->id.'?office='.$office->id,
        ];
    }

    /**
     * Who sits together now. What a meeting is about is told to those who may open it. Whoever joined and has no
     * desk in this house cannot be drawn: they are counted, and named to those who may open the meeting.
     *
     * @param  array<int, list<string>>  $sit
     * @return list<array<string, mixed>>
     */
    private function gatherings(WorkforceOffice $office, User $reader, OfficeRecords $records, array $sit): array
    {
        $now = array_values(array_filter($records->meetings[(int) $office->id] ?? [], static fn (array $one): bool => isset($sit[$one['meeting']]) || $one['people'] !== []));
        $open = $now === [] ? collect() : MeetingRights::openTo($reader)->where('office_id', $office->id)->where('state', WorkforceMeeting::OPEN)->pluck('subject', 'id');

        $zone = $this->clock->zone($office);
        $drawn = $records->people->where('office_id', $office->id)->pluck('user_id')->all();
        $others = array_map(static fn (array $one): array => array_values(array_diff($one['people'], $drawn)), array_column($now, null, 'meeting'));
        $told = array_merge(...array_values(array_intersect_key($others, $open->all())));
        $names = $told === [] ? [] : User::query()->whereKey($told)->orderBy('name')->pluck('name', 'id')->all();

        return array_map(static fn (array $one): array => [
            'id' => 'm'.$one['meeting'], 'meeting' => $one['meeting'], 'room' => $one['room'], 'figures' => $sit[$one['meeting']] ?? [],
            'others' => ['count' => count($others[$one['meeting']]), 'names' => isset($open[$one['meeting']]) ? array_values(array_intersect_key($names, array_flip($others[$one['meeting']]))) : []],
            // Nobody records who speaks, so nobody is drawn speaking.
            'speaking' => null, ...self::moment('since', CarbonImmutable::parse($one['since']), $zone), 'subject' => $open[$one['meeting']] ?? null, 'to' => isset($open[$one['meeting']]) ? '/workforce/meetings/'.$one['meeting'].'?office='.$office->id : null,
        ], $now);
    }

    /**
     * Counted from the figures themselves, so that a number, its list and the picture cannot differ.
     *
     * @param  array<string, array<string, mixed>>  $figures
     * @return array<string, mixed>
     */
    private function counts(WorkforceOffice $office, OfficeRecords $records, OfficePlaces $places, array $figures): array
    {
        $states = array_fill_keys(Stands::STATES, 0);
        $rooms = $floors = $folders = [];
        $working = $employees = 0;

        foreach ($figures as $one) {
            $states[$one['state']]++;
            $employees += (int) ($one['being'] === 'ai');
            $working += (int) $one['is_at_work'];

            if ($one['desk'] !== null) {
                foreach ([[&$rooms, $one['desk']['room']], [&$floors, $one['desk']['floor']]] as [&$all, $id]) {
                    $all[$id] ??= ['at_work' => 0, 'of' => 0];
                    $all[$id]['of']++;
                    $all[$id]['at_work'] += (int) $one['is_at_work'];
                }

                unset($all);
                $one['waiting'] > 0 && $folders[explode(':', $one['desk']['seat'])[0]] = $one['waiting'];
            }
        }

        $looks = $records->looksWaiting[(int) $office->id] ?? 0;
        $wall = $places->wall();

        return [
            'employees' => $employees, 'people' => count($figures) - $employees, 'at_work' => $working, 'states' => $states, 'rooms' => (object) $rooms, 'floors' => (object) $floors,
            // By the piece of furniture, for the engine: folders on a desk, cards on the wall of the reviews.
            'pieces' => (object) ($folders + ($wall !== null && $looks > 0 ? [$wall => $looks] : [])), 'reviews_waiting' => $looks,
        ];
    }

    /** @return array<string, mixed> */
    private static function employee(WorkforceDeployment $one): array
    {
        $employee = $one->employee;
        $look = $employee?->look ?? [];

        return [
            'being' => 'ai', 'person' => null, 'name' => (string) $employee?->name_en, 'name_ar' => (string) $employee?->name_ar, 'title' => (string) $employee?->title_en, 'title_ar' => (string) $employee?->title_ar, 'role' => $employee?->template_key,
            'department' => self::department($one->department), 'is_shared' => $employee?->kind === WorkforceEmployee::SHARED, 'look' => $look !== [] ? $look : Looks::besides((int) $one->employee_id, [], []), 'to' => Who::pageOfEmployee($one),
        ];
    }

    /** @return array<string, mixed> `person` is the number among the colleagues of the office, by which a desk is named; `id` that of the account, as everywhere */
    private static function person(WorkforcePerson $one): array
    {
        return [
            'being' => 'human', 'person' => (int) $one->id, 'name' => (string) $one->user?->name, 'name_ar' => null, 'title' => $one->title_en, 'title_ar' => $one->title_ar, 'role' => $one->part,
            'department' => self::department($one->department), 'is_shared' => false, 'look' => Looks::ofAPerson($one)['look'], 'to' => Who::pageOfPerson((int) $one->user_id).'?office='.$one->office_id,
        ];
    }

    /** @return array{id: int, key: string|null, name: string, name_ar: string}|null */
    private static function department(?WorkforceDepartment $one): ?array
    {
        return $one === null ? null : ['id' => (int) $one->id, 'key' => $one->key, 'name' => (string) $one->name_en, 'name_ar' => (string) $one->name_ar];
    }

    /** @return array<string, string|null> a moment by its name, and beside it `…_there`, as the clock of the office shows it */
    public static function moment(string $name, ?DateTimeInterface $at, string $zone): array
    {
        $is = $at === null ? null : new DateTimeImmutable('@'.$at->getTimestamp());

        return [$name => $is?->format('Y-m-d\TH:i:s\Z'), $name.'_there' => $is === null ? null : OfficeHours::there($is, $zone)];
    }
}
