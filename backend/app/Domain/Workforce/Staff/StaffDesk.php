<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Staff;

use App\Domain\Access\Permissions;
use App\Domain\Support\CanonicalJson;
use App\Domain\Support\Reading\Folded;
use App\Domain\Workforce\Academy\Trial;
use App\Domain\Workforce\Actor;
use App\Domain\Workforce\Contracts\Schedules;
use App\Domain\Workforce\Contracts\Seats;
use App\Domain\Workforce\Contracts\Trials;
use App\Domain\Workforce\Events\EventType;
use App\Domain\Workforce\Events\OfficeEvent;
use App\Domain\Workforce\Governance\GrantDesk;
use App\Domain\Workforce\Governance\HoldBook;
use App\Domain\Workforce\Governance\VersionRequests;
use App\Domain\Workforce\Offices\OfficeContext;
use App\Domain\Workforce\Offices\OfficesInReach;
use App\Domain\Workforce\Offices\OfficeTrail;
use App\Domain\Workforce\Studio\Approvers;
use App\Domain\Workforce\Studio\WordsThatGive;
use App\Models\User;
use App\Models\WorkforceDepartment;
use App\Models\WorkforceDeployment as D;
use App\Models\WorkforceDeploymentVersion as V;
use App\Models\WorkforceEmployee;
use App\Models\WorkforceHold;
use App\Models\WorkforceOffice;
use App\Models\WorkforceOrder;
use App\Models\WorkforcePerson;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The only writer of employees, of their places in an office and of the versions they work by. It is called inside
 * the office it is about ({@see OfficeContext}), and asks at each call whether whoever
 * calls may do it there.
 *
 * Nobody works because they were made. A version is written as a draft, handed in with its digest, tested, reviewed
 * and approved by somebody who did not write in it; the employee then begins. Later versions go the same way while
 * the one in force goes on, and take its place when they are approved.
 *
 * Every call gives back what stood in the way, in the keys of `workforce_staff.problems`, and then nothing was
 * changed. A record that was read before somebody else changed it is refused with `changed_meanwhile`: the record
 * handed in is the one its reader saw.
 */
final readonly class StaffDesk
{
    /** What it is called, with the most of each. */
    private const WORDS = ['name_en' => 120, 'name_ar' => 120, 'title_en' => 160, 'title_ar' => 160, 'about_en' => 1000, 'about_ar' => 1000];

    public function __construct(
        private StaffPlaces $places,
        private TermsCheck $terms,
        private Trials $trials,
        private Schedules $schedules,
        private Seats $seats,
        private StaffEvents $events,
        private OfficeTrail $trail,
        private OfficeContext $offices,
        private WorksToday $today,
        private StillHere $here,
        private HoldBook $holds,
        private VersionRequests $requests,
        private Approvers $approvers,
        private GrantDesk $grants,
    ) {}

    /**
     * An employee in this office as a draft, with the draft of its first version.
     *
     * @return array{0: D|null, 1: list<string>}
     */
    public function draft(WorkforceOffice $office, EmployeeDraft $draft, User $by): array
    {
        return $this->made($office, function () use ($office, $draft, $by): array {
            $shared = $draft->shared === null ? null : $this->pool($by)->whereKey($draft->shared)->lockForUpdate()->first();

            // Nothing else is wrong with somebody who is not there: no name is missing, and no place.
            if ($draft->shared !== null && $shared === null) {
                return [null, [OfficesInReach::holdsFor($by, Permissions::WORKFORCE_STAFF, $office) ? 'shared_employee_is_not_there' : 'not_permitted']];
            }

            $template = TemplateCatalogue::get($shared === null ? $draft->template : $shared->template_key);
            $words = $shared?->only(array_keys(self::WORDS)) ?? $this->words($draft->words, $template);
            $place = $this->firstPlace($office, $template, $by, $draft);
            [$terms, $wrong] = $this->terms->over($draft->terms, $template?->terms() ?? [], $office);

            $problems = [
                ...array_keys(array_filter([
                    'not_permitted' => ! OfficesInReach::holdsFor($by, Permissions::WORKFORCE_STAFF, $office) && ! self::isTheirOwnAssistant($draft, $by, $office),
                    'role_not_known' => $draft->template !== null && $shared === null && $template === null,
                    'is_here_already' => $shared !== null && D::query()->where('office_id', $office->id)->where('employee_id', $shared->id)->where('state', '<>', D::RETIRED)->exists(),
                ])),
                ...($shared === null ? $this->whyNoSuchEmployee($office, $draft, $template) : []),
                ...$this->whyNotInThisOffice($office, $words, $shared === null ? $template?->officer : $shared->officer, $shared === null ? $draft->forUser : null, self::number($shared?->id)),
                ...$this->places->problems($office, $place), ...$wrong,
            ];

            if ($problems !== []) {
                return [null, $problems];
            }

            $from = $draft->begunFrom ?? match (true) {
                $shared !== null => ['what' => 'shared'],
                $template !== null => ['what' => 'role', 'key' => $template->key, 'version' => $template->version],
                default => ['what' => 'own'],
            };
            $employee = $shared ?? WorkforceEmployee::query()->create([
                'kind' => $draft->kind, 'home_office_id' => $draft->kind === WorkforceEmployee::SHARED ? null : $office->id,
                'template_key' => $template?->key, 'template_version' => $template?->version, 'specialist' => $template?->specialist, 'officer' => $template?->officer,
                'look' => $draft->look ?? $template?->look ?? [], 'for_user_id' => $draft->forUser, 'created_by' => $by->id,
            ] + $words);
            $deployment = D::query()->create(['office_id' => $office->id, 'employee_id' => $employee->id, 'state_at' => now(), 'level' => $terms['level'], 'at_once' => $terms['limits']['at_once'], 'begun_from' => $from, 'person_allows' => $employee->kind === WorkforceEmployee::PERSONAL ? [] : null] + $place)->refresh();
            V::query()->create(['office_id' => $office->id, 'deployment_id' => $deployment->id, 'number' => 1, 'terms' => $terms, 'made_by' => $by->id, 'written_by' => array_values(array_unique([(int) $by->id, ...$draft->writtenBefore]))]);

            $this->happened('workforce.employee.drafted', $office, $deployment, $by, ['kind' => $employee->kind, 'role' => $employee->template_key, 'begun_from' => $from],
                new OfficeEvent(EventType::DeploymentStage, Actor::person($by), deployment: (int) $deployment->id, department: self::number($deployment->department_id), facts: ['from' => null, 'to' => D::DRAFT, 'version' => 1]));

            return [$deployment, []];
        });
    }

    /**
     * Another name, title, description or look. It changes nothing in what the employee may do. A shared one has the
     * same name everywhere, so only whoever made it gives it another, and only while they may do so in every office
     * it stands in: the name has to be free there, and it is counted and on the trail there as here.
     *
     * @param  array<string, string|null>  $words
     * @param  array{cast: string, cloth: string, accent: string}|null  $look
     * @return list<string>
     */
    public function rename(D $deployment, array $words, ?array $look, User $by, ?string $reason = null): array
    {
        return DB::transaction(fn (): array => $this->renamed($deployment, $this->holdWhereItStands($deployment), $words, $look, $by, $reason));
    }

    /**
     * @param  list<int>  $held  the offices nobody else decides in meanwhile
     * @param  array<string, string|null>  $words
     * @param  array{cast: string, cloth: string, accent: string}|null  $look
     * @return list<string>
     */
    private function renamed(D $deployment, array $held, array $words, ?array $look, User $by, ?string $reason): array
    {
        return $this->on($deployment, function (D $row, WorkforceOffice $office) use ($held, $words, $look, $by, $reason): array {
            $employee = $row->employee()->lockForUpdate()->firstOrFail();
            $elsewhere = $this->elsewhere($row, $employee);

            // Taken into another office since the offices were held.
            if (array_diff($elsewhere->pluck('office_id')->all(), $held) !== []) {
                return ['changed_meanwhile'];
            }

            $words = $this->words($words + $employee->only(array_keys(self::WORDS)), null);
            $onlyDressed = $look !== null && $words == $employee->only(array_keys(self::WORDS));
            // To dress an employee is part of arranging the office. A name is not.
            $may = static fn (D $one, WorkforceOffice $there): bool => ($onlyDressed && OfficesInReach::holdsFor($by, Permissions::WORKFORCE_DESIGN_OFFICE, $there))
                || OfficesInReach::holdsFor($by, StaffMoves::hasTerms($one->state) ? Permissions::WORKFORCE_APPOINT : Permissions::WORKFORCE_STAFF, $there);
            $problems = array_keys(array_filter([
                'not_permitted' => ! $may($row, $office),
                'employee_is_retired' => $row->state === D::RETIRED,
                // That there is another office is all that is said of it.
                'shared_employee_stands_elsewhere' => $elsewhere->contains(static fn (D $one): bool => ! OfficesInReach::reaches($by, $one->office) || ! $may($one, $one->office)),
                'shared_name_is_kept_by_its_maker' => $employee->kind === WorkforceEmployee::SHARED && (int) $employee->created_by !== (int) $by->id,
                'look_not_known' => $look !== null && ! TemplateCatalogue::isALook($look),
            ]));
            $problems = [...$problems, ...$this->wrongWords($office, $words, (int) $employee->id)];

            foreach ($problems === [] ? $elsewhere : [] as $one) {
                $problems = [...$problems, ...$this->offices->upkeep(fn (): array => $this->wrongWords($one->office, $words, (int) $employee->id), $one->office)];
            }

            if ($problems === []) {
                $employee->fill($words + ($look === null ? [] : ['look' => $look]));
                $changed = array_keys($employee->getDirty());
                $employee->save();

                foreach ([$row->setRelation('office', $office), ...$elsewhere] as $one) {
                    $this->count($one);
                    $this->trail->write('workforce.employee.renamed', $one->office, $one, $by, ['changed' => $changed]);
                    $this->offices->upkeep(fn () => $this->requests->renew($one->office, $one), $one->office);

                    // Another name or title is part of the story of somebody. What they wear is not.
                    if (array_intersect($changed, ['name_en', 'name_ar', 'title_en', 'title_ar']) !== []) {
                        $this->offices->upkeep(fn () => $this->events->tell($one->office, new OfficeEvent(EventType::DeploymentRenamed, Actor::person($by), deployment: (int) $one->id, department: self::number($one->department_id), facts: [
                            'name_changed' => array_intersect($changed, ['name_en', 'name_ar']) !== [], 'title_changed' => array_intersect($changed, ['title_en', 'title_ar']) !== [],
                        ]), (int) $one->id === (int) $row->id ? $reason : null), $one->office);
                    }
                }
            }

            return $problems;
        });
    }

    /**
     * Holds every office an employee stands in, one after the other in their order, so that two who each begin in
     * another one do not wait for each other.
     *
     * @return list<int>
     */
    private function holdWhereItStands(D $deployment): array
    {
        $offices = D::query()->whateverTheOffice()->where('employee_id', $deployment->employee_id)->where('state', '<>', D::RETIRED)->pluck('office_id')
            ->push((int) $deployment->office_id)->map(intval(...))->unique()->sort()->values()->all();

        foreach ($offices as $office) {
            StaffPlaces::oneAtATime($office);
        }

        return $offices;
    }

    /** @return Collection<int, D> where else a shared employee stands, with the office of each */
    private function elsewhere(D $row, WorkforceEmployee $employee): Collection
    {
        return $employee->kind !== WorkforceEmployee::SHARED ? new Collection : D::query()->whateverTheOffice()
            ->with(['office' => static fn (Relation $office) => $office->withoutGlobalScopes()->with('members')])
            ->where('employee_id', $employee->id)->whereKeyNot($row->id)->where('state', '<>', D::RETIRED)->orderBy('office_id')->lockForUpdate()->get();
    }

    /**
     * The next version, over the terms it goes by now. One is written at a time. Where it goes on from words that
     * nobody approved, whoever wrote those has written in this one too.
     *
     * @param  array<string, mixed>  $terms  keys of {@see Terms::UNSAID}; what is not named stays as it is
     * @return array{0: V|null, 1: list<string>}
     */
    public function newVersion(D $deployment, array $terms, User $by, ?string $reason = null): array
    {
        $version = null;
        $problems = $this->on($deployment, function (D $row, WorkforceOffice $office) use ($terms, $by, $reason, &$version): array {
            $last = $this->last($row);
            [$whole, $wrong] = $this->terms->over($terms, ($row->version ?? $last)?->terms ?? [], $office);
            $problems = [...array_keys(array_filter([
                'not_permitted' => ! OfficesInReach::holdsFor($by, Permissions::WORKFORCE_STAFF, $office),
                'employee_is_retired' => $row->state === D::RETIRED,
                'one_version_is_open' => $last !== null && $this->isOpen($last),
            ])), ...$wrong];

            if ($problems === []) {
                $version = $this->nextVersion($row, $whole, $row->version ?? $last, $by);
                $this->count($row);
                $this->happened('workforce.version.drafted', $office, $row, $by, ['version' => $version->number], $this->ofVersion($version, null, Actor::person($by)), $reason);
            }

            return $problems;
        });

        return [$problems === [] ? $version : null, $problems];
    }

    /**
     * Writes on a draft. Whoever writes in it does not approve it later, whoever began it.
     *
     * @param  array<string, mixed>  $terms
     * @return list<string>
     */
    public function write(V $version, array $terms, User $by, D $seen): array
    {
        return $this->on($seen, function (D $row, WorkforceOffice $office) use ($version, $terms, $by): array {
            $now = $this->ofThis($row, $version);
            [$whole, $wrong] = $this->terms->over($terms, $now->terms, $office);
            $problems = [...array_keys(array_filter([
                'not_permitted' => ! OfficesInReach::holdsFor($by, Permissions::WORKFORCE_STAFF, $office),
                'version_left_the_draft' => $now->state !== V::DRAFT,
            ])), ...$wrong];

            if ($problems === []) {
                $changed = Terms::between($now->terms, $whole)['changed'];
                $now->fill(['terms' => $whole, 'written_by' => array_values(array_unique([...$now->written_by, (int) $by->id]))])->save();

                if (! StaffMoves::hasTerms($row->state)) {
                    $row->fill(['level' => $whole['level'], 'at_once' => $whole['limits']['at_once']]);
                }

                $this->count($row);
                $this->happened('workforce.version.written', $office, $row, $by, ['version' => $now->number, 'changed' => $changed]);
                $version->setRawAttributes($now->getAttributes(), true);
            }

            return $problems;
        });
    }

    /**
     * Takes a draft away that nobody handed in yet. The first one goes with its employee.
     *
     * @return list<string>
     */
    public function discard(V $version, User $by, D $seen): array
    {
        return $this->on($seen, function (D $row, WorkforceOffice $office) use ($version, $by): array {
            $now = $this->ofThis($row, $version);
            $problems = array_keys(array_filter([
                'not_permitted' => ! OfficesInReach::holdsFor($by, Permissions::WORKFORCE_STAFF, $office),
                'version_left_the_draft' => $now->state !== V::DRAFT,
                'first_version_goes_with_the_employee' => $now->number === 1,
            ]));

            if ($problems === []) {
                $now->delete();
                $this->count($row);
                $this->happened('workforce.version.discarded', $office, $row, $by, ['version' => $now->number]);
            }

            return $problems;
        });
    }

    /**
     * One move of the employee. Until it has terms in force it goes with its one version, so the first four states
     * are those of the version.
     *
     * @param  User|null  $by  null is the platform by a rule: it suspends, and does nothing else
     * @param  array{seen?: string|null, approval?: int|null, successor?: D|null}  $with  `seen` is the digest of the version that is approved, `approval` the request at the gate it was approved by; `successor` takes over whoever the retiring one manages, reviews and leads
     * @return list<string>
     */
    public function move(D $deployment, string $state, ?User $by, ?string $reason = null, array $with = []): array
    {
        return $this->on($deployment, function (D $row, WorkforceOffice $office) use ($state, $by, $reason, $with): array {
            $problems = $this->whyNoMove(StaffMoves::OF_AN_EMPLOYEE, $row->state, $state, $office, $by, $reason, $row->suspended_from);

            if ($problems !== []) {
                return $problems;
            }

            $last = $this->last($row);
            $open = $last !== null && $this->isOpen($last) ? $last : null;

            return match (true) {
                // What an employee without terms does, its version does.
                in_array($state, [D::TESTING, D::IN_REVIEW, D::APPROVED], true) => $open === null ? ['no_version_is_open'] : $this->moveOpen($row, $office, $open, $state, $by, $reason, $with),
                $state === D::DRAFT && $row->state !== D::RETIRED => $open === null ? ['no_version_is_open'] : $this->moveOpen($row, $office, $open, V::REFUSED, $by, $reason, $with),
                $state === D::DRAFT => $this->bringBack($row, $office, $by, $reason),
                $state === D::RETIRED => $this->retire($row, $office, $by, $reason, $with['successor'] ?? null),
                default => $this->toWork($row, $office, $state, $by, $reason),
            };
        }, stopsWork: $state === D::SUSPENDED);
    }

    /**
     * One move of a version: handed in for its tests, to the review, approved or refused. It is how a later version
     * of an employee at work goes, while the one in force goes on.
     *
     * @param  array{seen?: string|null, approval?: int|null}  $with
     * @return list<string>
     */
    public function moveVersion(V $version, string $state, User $by, D $seen, ?string $reason = null, array $with = []): array
    {
        return $this->on($seen, function (D $row, WorkforceOffice $office) use ($version, $state, $by, $reason, $with): array {
            $now = $this->ofThis($row, $version);
            $problems = $row->state === D::RETIRED ? ['employee_is_retired'] : $this->whyNoMove(StaffMoves::OF_A_VERSION, $now->state, $state, $office, $by, $reason);

            return $problems !== [] ? $problems : $this->moveOpen($row, $office, $now, $state, $by, $reason, $with);
        });
    }

    /**
     * Another department, manager, reviewer, person who answers for it, or other days.
     *
     * @param  array<string, mixed>  $place  keys of {@see StaffPlaces::KEYS}; what is not named stays
     * @return list<string>
     */
    public function place(D $deployment, array $place, User $by, ?string $reason = null): array
    {
        return $this->on($deployment, function (D $row, WorkforceOffice $office) use ($place, $by, $reason): array {
            $now = StaffPlaces::of($row);
            $after = StaffPlaces::after($now, $place);
            $problems = [
                ...array_keys(array_filter([
                    'not_permitted' => ! OfficesInReach::holdsFor($by, StaffMoves::hasTerms($row->state) ? Permissions::WORKFORCE_APPOINT : Permissions::WORKFORCE_STAFF, $office),
                    'employee_is_retired' => $row->state === D::RETIRED,
                ])),
                ...$this->places->problems($office, $after, (int) $row->id, array_keys($place)),
                ...($row->state === D::DRAFT ? [] : $this->missingInItsPlace($row, $after, $this->inQuestion($row)?->terms ?? [])),
            ];
            $changed = array_keys(array_filter($after, static fn (mixed $value, string $key): bool => (string) $value !== (string) $now[$key], ARRAY_FILTER_USE_BOTH));
            StaffMoves::hasTerms($row->state) && $row->version !== null && in_array('department_id', $changed, true)
                && $problems = [...$problems, ...$this->approvers->whyNotInto($row->version, self::number($now['department_id']), self::number($after['department_id']), $office, $by)];

            if ($problems === [] && $changed !== []) {
                $row->fill($after);
                // Whoever goes to another department leads the one they leave no longer.
                $led = ! in_array('department_id', $changed, true) ? 0
                    : WorkforceDepartment::query()->where('office_id', $office->id)->where('lead_deployment_id', $row->id)->whereKeyNot((int) $after['department_id'])->update(['lead_deployment_id' => null, 'lock_version' => DB::raw('lock_version + 1')]);

                $this->count($row);
                $this->requests->renew($office, $row);
                $this->happened('workforce.employee.placed', $office, $row, $by, why: $reason, changes: ['changed' => $changed, 'from' => array_intersect_key($now, array_flip($changed)), 'to' => array_intersect_key($after, array_flip($changed))],
                    events: StaffEvents::placed($row, $now, $by, leads: $led > 0 ? false : null));
            }

            return $problems;
        });
    }

    /**
     * What an act would change, and what stands in its way, before it is done: `move` with `to`, `place` with the
     * new place. It is done and taken back, so what is told here is what happens.
     *
     * @param  array<string, mixed>  $with  for `move`: to, reason?, successor?; for `place`: keys of {@see StaffPlaces::KEYS}
     */
    public function wouldChange(D $deployment, string $act, array $with, User $by): Foreseen
    {
        $row = clone $deployment;
        [$problems, $before, $after] = [[], [], []];

        try {
            DB::transaction(function () use ($row, $act, $with, $by, &$problems, &$before, &$after): void {
                // A desk that was still to be given is given within, and taken back as well.
                $before = $this->picture($row);
                $problems = $act === 'place' ? $this->place($row, $with, $by) : $this->move($row, (string) $with['to'], $by, ($with['reason'] ?? null) ?: '-', [
                    // Whoever asks what would happen has not said yet which version they looked at.
                    'seen' => $this->last($row)?->digest, 'successor' => $with['successor'] ?? null,
                ]);
                $after = $this->picture($row);

                throw new OnlyForeseen;
            });
        } catch (OnlyForeseen) {
            // It never happened.
        }

        $changes = array_map(static fn (string $what): array => ['what' => $what, 'from' => $before[$what], 'to' => $after[$what]], array_values(array_filter(array_keys($before), static fn (string $what): bool => $before[$what] !== $after[$what])));

        return new Foreseen($problems, $problems === [] ? $changes : [], $this->openOrders($deployment)->count());
    }

    /**
     * What an act of the registry can change about an employee.
     *
     * @return array{title: array{name: string, name_ar: string}, state: string, version: int|null, level: int, department: int|null, manager: string|null, reviewer: string|null, responsible: int|null, from_on: string|null, until_on: string|null, leads: list<int>, manages: list<int>, reviews: list<int>, desk: array<string, mixed>|null} manager and reviewer as `person:4` or `employee:9`
     */
    public function picture(D $deployment): array
    {
        $row = D::query()->with(['version', 'employee'])->findOrFail($deployment->id);
        $who = static fn (mixed $person, mixed $employee): ?string => $person !== null ? 'person:'.$person : ($employee !== null ? 'employee:'.$employee : null);
        $ids = static fn (string $column): array => D::query()->where('office_id', $row->office_id)->where($column, $row->id)->where('state', '<>', D::RETIRED)->orderBy('id')->pluck('id')->map(intval(...))->all();

        return [
            'title' => ['name' => (string) $row->employee?->title_en, 'name_ar' => (string) $row->employee?->title_ar],
            'state' => $row->state, 'version' => $row->version?->number, 'level' => $row->level, 'department' => self::number($row->department_id),
            'manager' => $who($row->manager_user_id, $row->manager_deployment_id), 'reviewer' => $who($row->reviewer_user_id, $row->reviewer_deployment_id),
            'responsible' => self::number($row->responsible_user_id), 'from_on' => $row->from_on?->toDateString(), 'until_on' => $row->until_on?->toDateString(),
            'leads' => WorkforceDepartment::query()->where('office_id', $row->office_id)->where('lead_deployment_id', $row->id)->orderBy('id')->pluck('id')->map(intval(...))->all(),
            'manages' => $ids('manager_deployment_id'), 'reviews' => $ids('reviewer_deployment_id'),
            'desk' => $this->deskOf($row),
        ];
    }

    /** @return array{seat: string, room: string, floor: string|null, label: string|null, label_ar: string|null}|null the desk it has now, with the name of the room */
    private function deskOf(D $row): ?array
    {
        $house = $this->seats->of($row->office()->with('members')->firstOrFail());
        $seat = array_find($house['seats'] ?? [], static fn (array $one): bool => $one['deployment'] === (int) $row->id);

        if ($seat === null) {
            return null;
        }

        $room = array_find(array_merge(...array_column($house['layout']['floors'], 'rooms')), static fn (array $one): bool => $one['id'] === $seat['room']);

        return ['seat' => $seat['seat'], 'room' => $seat['room'], 'floor' => $seat['floor'] ?? null, 'label' => $room['label'] ?? null, 'label_ar' => $room['label_ar'] ?? null];
    }

    /**
     * What a draft still lacks before it can be handed in for its tests: words, skills that are there, a department,
     * a reviewer where its terms ask for one, somebody who answers for it.
     *
     * @return list<string>
     */
    public function missing(V $version): array
    {
        $row = $version->deployment()->firstOrFail();
        $office = $row->office()->firstOrFail();
        [$terms, $wrong] = $this->terms->over([], $version->terms, $office);

        return array_values(array_unique([...$wrong, ...$this->terms->lacking($terms), ...$this->places->problems($office, StaffPlaces::of($row), (int) $row->id), ...$this->missingInItsPlace($row, StaffPlaces::of($row), $terms)]));
    }

    /**
     * The test that counts for a version: its own, or that of an earlier one it was approved on, or, until it is
     * approved, that of the one in force where nothing differs that would have to be tested anew.
     */
    public function trial(V $version): Trial
    {
        $own = $this->trials->last($version);
        $earlier = $own->passed === null ? $this->testedAs($version) : null;

        return $earlier === null ? $own : $this->trials->last($earlier);
    }

    /** From the third level on an employee begins work by itself. Whoever approves that also governs the office. */
    public static function mayGiveItsLevel(V $version, WorkforceOffice $office, User $by): bool
    {
        return ($version->terms['level'] ?? 1) < Terms::BEGINS_FROM || OfficesInReach::holdsFor($by, Permissions::WORKFORCE_GOVERN, $office);
    }

    /** Whether nothing about its level or its field asks for somebody else to approve it. */
    public function mayApproveSuch(V $version, WorkforceOffice $office, User $by): bool
    {
        return self::mayGiveItsLevel($version, $office, $by) && $this->approvers->whyNot($version, $office, $by) === null;
    }

    /** The version whose tests hold for one that has none of its own, or null where there is none. */
    private function testedAs(V $version): ?V
    {
        if ($version->tested_as !== null) {
            return V::query()->where('deployment_id', $version->deployment_id)->find($version->tested_as);
        }

        $row = $version->deployment;
        $force = $row !== null && StaffMoves::hasTerms($row->state) ? $row->version : null;

        if ($force === null || (int) $force->id === (int) $version->id || Terms::between($force->terms, $version->terms)['material'] !== []) {
            return null;
        }

        return $this->trials->last($force)->passed === null ? $this->testedAs($force) : $force;
    }

    /**
     * What somebody may do with an employee as it stands. What else stands in the way is told by {@see wouldChange()}.
     *
     * @return list<string> `rename`, `place`, `write`, and a state for each move
     */
    public function may(D $deployment, WorkforceOffice $office, User $by): array
    {
        $holds = static fn (string $permission): bool => OfficesInReach::holdsFor($by, $permission, $office);
        $keeps = $holds(StaffMoves::hasTerms($deployment->state) ? Permissions::WORKFORCE_APPOINT : Permissions::WORKFORCE_STAFF);

        return [
            ...array_keys(array_filter(['rename' => $keeps && $deployment->state !== D::RETIRED && ($deployment->employee->kind !== WorkforceEmployee::SHARED || (int) $deployment->employee->created_by === (int) $by->id), 'place' => $keeps && $deployment->state !== D::RETIRED, 'write' => $deployment->state !== D::RETIRED && $holds(Permissions::WORKFORCE_STAFF)])),
            ...array_values(array_filter(StaffMoves::OF_AN_EMPLOYEE[$deployment->state], static fn (string $to): bool => array_any(StaffMoves::takes($deployment->state, $to, $deployment->suspended_from), $holds))),
        ];
    }

    /**
     * Shared employees this person may take into another office: those they made, and those they meet in an office
     * that is open to them. One who works only elsewhere is not told of.
     *
     * @return Builder<WorkforceEmployee>
     */
    public function pool(User $by): Builder
    {
        return WorkforceEmployee::query()->whateverTheOffice()->where('kind', WorkforceEmployee::SHARED)->whereNull('retired_at')
            ->where(static fn (Builder $theirs): Builder => $theirs->where('created_by', $by->id)
                ->orWhereIn('id', D::query()->whateverTheOffice()->select('employee_id')->whereIn('office_id', OfficesInReach::of($by))->where('state', '<>', D::RETIRED)));
    }

    /** @return Builder<WorkforceOrder> work in hand or to be reviewed, whoever asks: it is counted and not shown */
    public function openOrders(D $deployment): Builder
    {
        return Handover::openWorkOf($deployment);
    }

    /** Whether what was refused may be written anew: it is the last word on its employee, who is still wanted. */
    public function mayGoOnFrom(V $version, WorkforceOffice $office, User $by): bool
    {
        $row = $version->state === V::REFUSED && OfficesInReach::holdsFor($by, Permissions::WORKFORCE_STAFF, $office) ? $version->loadMissing('deployment')->deployment : null;

        return $row !== null && $row->state !== D::RETIRED && (int) $this->last($row)?->id === (int) $version->id;
    }

    /** Whether a version is on its way: one is written, tested or reviewed at a time. */
    public function isOpen(V $version): bool
    {
        return in_array($version->state, [V::DRAFT, V::TESTING, V::IN_REVIEW], true);
    }

    /** @return list<string> */
    private function moveOpen(D $row, WorkforceOffice $office, V $version, string $state, User $by, ?string $reason, array $with): array
    {
        if (! in_array($state, StaffMoves::OF_A_VERSION[$version->state], true)) {
            return ['version_is_not_there_yet'];
        }

        $trial = in_array($state, [V::IN_REVIEW, V::APPROVED], true) ? $this->trial($version) : null;
        $problems = match ($state) {
            V::TESTING => $this->missing($version),
            V::IN_REVIEW => self::whyNotPassed($trial),
            V::APPROVED => $this->whyNotInOrder($version, $office, $by, $with['seen'] ?? null, $trial),
            default => [],
        };

        if ($problems !== []) {
            return array_values(array_unique($problems));
        }

        $from = $version->state;
        $was = $row->state;

        if ($state === V::TESTING) {
            // What is tested and approved is this, to the letter.
            $version->terms = $this->terms->withVersions($version->terms);
            $version->digest = CanonicalJson::digest($version->terms);
        }

        $version->fill(['state' => $state, 'state_reason' => $state === V::REFUSED ? $reason : null]);

        if ($state === V::APPROVED) {
            $version->fill([
                'approved_by' => $by->id, 'approved_at' => now(), 'approval_id' => $with['approval'] ?? null,
                'tested_as' => $this->trials->last($version)->passed === null ? $this->testedAs($version)?->id : null,
            ]);
        }

        $version->save();

        match (true) {
            $state === V::APPROVED => $this->takeForce($row, $version, $trial),
            StaffMoves::hasTerms($row->state) => null,
            default => $row->state = $state === V::REFUSED ? D::DRAFT : $state,
        };

        if ($row->state !== $was) {
            $row->fill(['state_reason' => $reason, 'state_at' => now()]);
        }

        $this->count($row);
        $action = match ($state) {
            V::TESTING => 'workforce.version.handed_in',
            V::IN_REVIEW => 'workforce.version.to_review',
            V::APPROVED => 'workforce.version.approved',
            default => 'workforce.version.refused',
        };
        $this->happened($action, $office, $row, $by, ['version' => $version->number, 'version_digest' => $version->digest],
            [$this->ofVersion($version, $from, Actor::person($by)), ...($row->state === $was ? [] : [$this->ofState($row, $was, Actor::person($by), $version->number)])], $reason);
        $this->requests->follow($office, $row, $version, $by, $with['approval'] ?? null);

        return [];
    }

    /** The approved version takes the place of the one in force, or waits for the employee to begin. */
    private function takeForce(D $row, V $version, Trial $trial): void
    {
        $before = $row->version;
        $row->fill(['version_id' => $version->id, 'level' => $version->terms['level'], 'at_once' => $version->terms['limits']['at_once']]);
        $row->unsetRelation('version');

        if (! StaffMoves::hasTerms($row->state)) {
            $row->state = D::APPROVED;
        } elseif ($row->state === D::ACTIVE && $trial->passed !== true) {
            // It goes on with what its tests cover.
            $row->state = D::LIMITED;
        }

        if ($row->isSetToWork()) {
            $version->fill(['effective_at' => now()])->save();
        }

        $row->save();
        $before?->fill(['state' => V::REPLACED])->save();

        if ($row->isSetToWork()) {
            $this->schedules->follow($version);
        }
    }

    /** @return list<string> */
    private function toWork(D $row, WorkforceOffice $office, string $state, ?User $by, ?string $reason): array
    {
        $version = $row->version;

        if ($state !== D::SUSPENDED) {
            $trial = $this->trial($version);
            $problems = [
                ...self::whyNotPassed($trial),
                ...($state === D::ACTIVE && $trial->passed === false && $trial->covers !== [] ? ['only_with_limits'] : []),
                ...$this->today->whyNot($row, $office),
            ];

            if ($problems !== []) {
                return $problems;
            }
        }

        $from = $row->state;
        $reason = StaffMoves::putsBack($from, $state, $row->suspended_from) && trim((string) $reason) === '' ? $row->suspended_from_reason : $reason;
        $row->fill(['suspended_from' => $state === D::SUSPENDED ? $from : null, 'suspended_from_reason' => $state === D::SUSPENDED ? $row->state_reason : null]);
        $row->fill(['state' => $state, 'state_reason' => $reason, 'state_at' => now()]);
        $this->count($row);

        if ($version->effective_at === null && $row->isSetToWork()) {
            $version->fill(['effective_at' => now()])->save();
            $this->schedules->follow($version);
            Looks::begin($row);
        }

        $this->happened('workforce.employee.state_changed', $office, $row, $by, ['state' => ['from' => $from, 'to' => $state]], why: $reason, events: $this->ofState($row, $from, $by === null ? Actor::platform() : Actor::person($by), $version->number));
        match (true) {
            $state === D::SUSPENDED => $this->holds->begins($office, WorkforceHold::EMPLOYEE, (int) $row->id, (string) $row->state_reason, $by),
            $from === D::SUSPENDED => $this->holds->ends($office, WorkforceHold::EMPLOYEE, (int) $row->id, $by, $row->state_reason),
            default => null,
        };

        return [];
    }

    /** @return list<string> */
    private function retire(D $row, WorkforceOffice $office, User $by, string $reason, ?D $successor): array
    {
        $reviewed = D::query()->where('office_id', $office->id)->where('reviewer_deployment_id', $row->id)->where('state', '<>', D::RETIRED)->get();
        $managed = D::query()->where('office_id', $office->id)->where('manager_deployment_id', $row->id)->where('state', '<>', D::RETIRED)->get();
        $problems = array_keys(array_filter([
            'work_is_in_hand' => $this->openOrders($row)->exists(),
            'successor_is_not_here' => $successor !== null && ((int) $successor->office_id !== (int) $office->id || (int) $successor->id === (int) $row->id || $successor->state === D::RETIRED),
            // Work without a reviewer would be passed by nobody. Whom it manages goes to the one above.
            'somebody_has_to_review_in_its_place' => $successor === null && $reviewed->contains(static fn (D $one): bool => $one->state !== D::DRAFT),
        ]));

        if ($problems !== []) {
            return $problems;
        }

        // Whoever takes a shared one in at this moment waits, or was first and is seen below.
        $employee = WorkforceEmployee::query()->whateverTheOffice()->lockForUpdate()->findOrFail($row->employee_id);
        $from = $row->state;
        $row->fill(['suspended_from' => null, 'suspended_from_reason' => null, 'state' => D::RETIRED, 'state_reason' => $reason, 'state_at' => now()]);
        $this->count($row);
        $handed = [];

        foreach ($managed as $one) {
            $handed[(int) $one->id] = $successor === null || (int) $one->id === (int) $successor->id
                ? ['manager_user_id' => $row->manager_user_id, 'manager_deployment_id' => $row->manager_deployment_id] : ['manager_user_id' => null, 'manager_deployment_id' => $successor->id];
        }

        foreach ($reviewed as $one) {
            $handed[(int) $one->id] = ['reviewer_user_id' => null, 'reviewer_deployment_id' => $successor?->id] + ($handed[(int) $one->id] ?? []);
        }

        $told = [];

        foreach ($handed as $id => $place) {
            $one = D::query()->findOrFail($id);
            $was = StaffPlaces::of($one);
            $after = StaffPlaces::after($was, $place);

            if ($this->places->problems($office, $after, $id, array_keys($place)) !== []) {
                return ['successor_cannot_take_over'];
            }

            $one->fill($after);
            $this->count($one);
            $this->requests->renew($office, $one);
            // Each of them reads in its own history whose place was taken over, and why.
            $told[] = StaffEvents::placed($one, $was, $by, because: 'employee_retired');
        }

        $led = WorkforceDepartment::query()->where('office_id', $office->id)->where('lead_deployment_id', $row->id);
        $told = [...$told, ...($successor === null ? [] : (clone $led)->orderBy('id')->pluck('id')->map(static fn (int $one): OfficeEvent => StaffEvents::leads((int) $successor->id, $one, true, $by, 'employee_retired'))->all())];
        $led->update(['lead_deployment_id' => $successor?->id, 'lock_version' => DB::raw('lock_version + 1')]);
        // With each goes the yes it waited for: nobody could give it any more.
        V::query()->where('office_id', $office->id)->where('deployment_id', $row->id)->whereIn('state', [V::TESTING, V::IN_REVIEW])->get()->each(function (V $one) use ($office, $row, $by): void {
            $one->fill(['state' => V::REFUSED])->save();
            $this->requests->follow($office, $row, $one, $by);
        });
        $this->grants->leaves($office, $row, $by, $reason);
        $this->schedules->leaves($row);

        if (! D::query()->withoutGlobalScopes()->where('employee_id', $row->employee_id)->where('state', '<>', D::RETIRED)->exists()) {
            $employee->forceFill(['retired_at' => now()])->save();
        }

        $this->happened('workforce.employee.retired', $office, $row, $by, ['state' => ['from' => $from, 'to' => D::RETIRED], 'successor' => $successor?->id, 'handed_over' => array_keys($handed)], why: $reason,
            events: [$this->ofState($row, $from, Actor::person($by), $row->version?->number), ...$told]);

        if ($from === D::SUSPENDED) {
            $this->holds->ends($office, WorkforceHold::EMPLOYEE, (int) $row->id, $by, $reason);
        }

        return [];
    }

    /** @return list<string> */
    private function bringBack(D $row, WorkforceOffice $office, User $by, ?string $reason): array
    {
        $employee = WorkforceEmployee::query()->whateverTheOffice()->lockForUpdate()->findOrFail($row->employee_id);
        $place = StaffPlaces::of($row);
        $problems = [
            ...array_keys(array_filter([
                'is_here_already' => D::query()->where('office_id', $office->id)->where('employee_id', $row->employee_id)->where('state', '<>', D::RETIRED)->exists(),
            ])),
            ...$this->whyNotInThisOffice($office, $employee->only(array_keys(self::WORDS)), $employee->officer, $employee->for_user_id, (int) $employee->id),
        ];

        if ($problems !== []) {
            return $problems;
        }

        // Whoever or whatever is not there any more is left open, and is asked for before it is handed in.
        foreach ([['department_id'], ['manager_user_id', 'manager_deployment_id'], ['reviewer_user_id', 'reviewer_deployment_id'], ['responsible_user_id'], ['from_on', 'until_on']] as $keys) {
            if ($this->places->problems($office, array_replace(array_fill_keys(StaffPlaces::KEYS, null), array_intersect_key($place, array_flip($keys))), (int) $row->id) !== []) {
                $place = array_replace($place, array_fill_keys($keys, null));
            }
        }

        if ($this->places->problems($office, $place, (int) $row->id) !== []) {
            $place = array_replace($place, ['reviewer_user_id' => null, 'reviewer_deployment_id' => null]);
        }

        $row->fill($place + ['state' => D::DRAFT, 'state_reason' => null, 'state_at' => now()]);
        $last = $this->last($row);
        $version = $last?->state === V::DRAFT ? $last : $this->nextVersion($row, ($row->version ?? $last)?->terms ?? [], $row->version ?? $last, $by);
        $this->count($row);
        $employee->forceFill(['retired_at' => null])->save();
        $this->happened('workforce.employee.brought_back', $office, $row, $by, ['version' => $version->number], $this->ofState($row, D::RETIRED, Actor::person($by), $version->number), $reason);

        return [];
    }

    /** @param  V|null  $over  the version whose words it goes on from */
    private function nextVersion(D $row, array $terms, ?V $over, User $by): V
    {
        return V::query()->create([
            'office_id' => $row->office_id, 'deployment_id' => $row->id, 'number' => 1 + (int) V::query()->where('deployment_id', $row->id)->max('number'),
            'terms' => Terms::whole($terms), 'made_by' => $by->id, 'written_by' => array_values(array_unique([(int) $by->id, ...($over?->writersUnapproved() ?? [])])),
        ])->refresh();
    }

    /**
     * @param  array<string, list<string>>  $moves
     * @return list<string>
     */
    private function whyNoMove(array $moves, string $from, string $to, WorkforceOffice $office, ?User $by, ?string $reason, ?string $before = null): array
    {
        return match (true) {
            ! in_array($to, $moves[$from] ?? [], true) => ['no_such_move'],
            $by === null && $to !== D::SUSPENDED => ['not_permitted'],
            $by !== null && ! array_any(StaffMoves::takes($from, $to, $before), static fn (string $one): bool => OfficesInReach::holdsFor($by, $one, $office)) => ['not_permitted'],
            StaffMoves::isExplained($from, $to, $before) && trim((string) $reason) === '' => ['say_why'],
            default => [],
        };
    }

    /**
     * What keeps this person from approving a version in its review, before they say so. Inside its office.
     *
     * @param  string|null  $seen  the digest they read
     * @return list<string>
     */
    public function whyNotToBeApproved(V $version, WorkforceOffice $office, User $by, ?string $seen): array
    {
        $no = $this->whyNoMove(StaffMoves::OF_A_VERSION, $version->state, V::APPROVED, $office, $by, null);

        return $no !== [] ? $no : array_values(array_unique($this->whyNotInOrder($version, $office, $by, $seen, $this->trial($version))));
    }

    /** @return list<string> */
    private function whyNotInOrder(V $version, WorkforceOffice $office, User $by, ?string $seen, Trial $trial): array
    {
        return [...$this->whyNotApproved($version, $office, $by, $seen), ...$this->missing($version), ...self::whyNotPassed($trial)];
    }

    /** @return list<string> */
    private function whyNotApproved(V $version, WorkforceOffice $office, User $by, ?string $seen): array
    {
        $field = $this->approvers->whyNot($version, $office, $by);

        return array_keys(array_filter([
            'level_is_given_by_who_governs' => ! self::mayGiveItsLevel($version, $office, $by),
            ...($field === null ? [] : [$field => true]),
            'not_ones_own' => in_array((int) $by->id, $version->writers(), true),
            'say_which_version' => $seen === null,
            'version_is_another' => $seen !== null && ! hash_equals((string) $version->digest, $seen),
            'skill_has_changed' => $this->terms->withVersions($version->terms)['skills'] != $version->terms['skills'],
        ]));
    }

    /** @return list<string> */
    private static function whyNotPassed(Trial $trial): array
    {
        return match (true) {
            $trial->passed === null => ['not_tested'],
            ! $trial->passed && $trial->covers === [] => ['tests_not_passed'],
            default => [],
        };
    }

    /** Everybody may ask for an assistant of their own, as the catalogue has it. Whoever staffs the office tests and approves it like any other. */
    private static function isTheirOwnAssistant(EmployeeDraft $draft, User $by, WorkforceOffice $office): bool
    {
        return $draft->kind === WorkforceEmployee::PERSONAL && $draft->forUser === (int) $by->id && $draft->terms === [] && TemplateCatalogue::get($draft->template)?->forOnePerson === true
            && OfficesInReach::holdsFor($by, Permissions::WORKFORCE_USE_AI, $office);
    }

    /**
     * @param  array<string, mixed>  $place
     * @param  array<string, mixed>  $terms
     * @return list<string>
     */
    private function missingInItsPlace(D $row, array $place, array $terms): array
    {
        return array_keys(array_filter([
            'name_a_department' => $place['department_id'] === null && $row->employee?->kind !== WorkforceEmployee::PERSONAL,
            'name_who_answers' => $place['responsible_user_id'] === null,
            'name_a_reviewer' => $place['reviewer_user_id'] === null && $place['reviewer_deployment_id'] === null && in_array('reviewer', Terms::whole($terms)['review'], true),
        ]));
    }

    /** The version its place is judged by: the one on its way, or the one in force. */
    private function inQuestion(D $row): ?V
    {
        return $row->version ?? $this->last($row);
    }

    /** @return list<string> */
    private function whyNoSuchEmployee(WorkforceOffice $office, EmployeeDraft $draft, ?Template $template): array
    {
        return array_keys(array_filter([
            'kind_is_not_for_this_office' => ! in_array($draft->kind, WorkforceEmployee::KINDS, true) || ($draft->kind === WorkforceEmployee::GROUP) !== $office->isOfAGroup() && in_array($draft->kind, [WorkforceEmployee::GROUP, WorkforceEmployee::DEDICATED], true),
            'say_whose_assistant' => ($draft->kind === WorkforceEmployee::PERSONAL) !== ($draft->forUser !== null) || ($draft->kind !== WorkforceEmployee::PERSONAL && ($template?->forOnePerson ?? false)),
            'look_not_known' => $draft->look !== null && ! TemplateCatalogue::isALook($draft->look),
        ]));
    }

    /**
     * What an employee has to meet in whichever office it comes to stand in, made there, shared or brought back: one
     * officer for each center, one assistant for each person who reaches the office, and a name nobody else has.
     *
     * @param  array<string, string|null>  $words
     * @param  int|null  $for  the person whose assistant it is
     * @return list<string>
     */
    private function whyNotInThisOffice(WorkforceOffice $office, array $words, ?string $officer, ?int $for, ?int $employee = null): array
    {
        $another = static fn (string $column, mixed $value): bool => $value !== null && D::query()->where('office_id', $office->id)->where('state', '<>', D::RETIRED)
            ->whereHas('employee', static fn (Builder $one): Builder => $one->where($column, $value)->when($employee !== null, static fn (Builder $other): Builder => $other->whereKeyNot($employee)))->exists();

        return [
            ...array_keys(array_filter([
                'person_is_not_here' => $for !== null && $this->here->named($for, $office) === null,
                'has_an_assistant_already' => $another('for_user_id', $for),
                'officer_is_here_already' => $another('officer', $officer),
            ])),
            ...$this->wrongWords($office, $words, $employee),
        ];
    }

    /**
     * Names in both languages. One that was given in one language is called the same in the other.
     *
     * @param  array<string, string|null>  $given
     * @return array<string, string|null>
     */
    private function words(array $given, ?Template $template): array
    {
        $words = array_map(static fn (string $key): ?string => trim((string) ($given[$key] ?? '')) ?: null, array_combine(array_keys(self::WORDS), array_keys(self::WORDS)));
        $usual = $template === null ? [] : [
            'name' => $template->name, 'title' => ['en' => $template->title['en'], 'ar' => $template->name['title_ar']], 'about' => $template->about,
        ];

        foreach (['name', 'title', 'about'] as $what) {
            // A word of one's own in one language is not mixed with that of the role in the other.
            [$en, $ar] = $words[$what.'_en'] === null && $words[$what.'_ar'] === null ? [$usual[$what]['en'] ?? null, $usual[$what]['ar'] ?? null] : [$words[$what.'_en'], $words[$what.'_ar']];
            $words[$what.'_en'] = $en ?? $ar;
            $words[$what.'_ar'] = $ar ?? $en;
        }

        return $words;
    }

    /**
     * @param  array<string, string|null>  $words
     * @return list<string>
     */
    private function wrongWords(WorkforceOffice $office, array $words, ?int $employee = null): array
    {
        $names = array_unique(array_filter([$words['name_en'], $words['name_ar']]));
        $folded = static fn (?string $name): string => mb_strtolower(trim(Folded::text((string) $name)));
        $taken = static fn (iterable $others): bool => array_intersect(array_map($folded, $names), array_map($folded, [...$others])) !== [];

        return array_keys(array_filter([
            'name_it' => $words['name_en'] === null || $words['title_en'] === null,
            'words_too_long' => array_any(array_keys(self::WORDS), static fn (string $key): bool => mb_strlen((string) $words[$key]) > self::WORDS[$key]),
            'a_secret_in_the_words' => TermsCheck::holdsASecret(implode("\n", array_filter($words))),
            'words_give_no_right' => WordsThatGive::in(implode("\n", array_filter($words))),
            // Nobody is to take an employee for a colleague, nor one employee for another.
            'name_of_a_colleague' => $names !== [] && $taken(WorkforcePerson::query()->where('office_id', $office->id)->with('user:id,name')->get()->pluck('user.name')),
            'name_is_taken' => $names !== [] && $taken(WorkforceEmployee::query()->when($employee !== null, static fn (Builder $one): Builder => $one->whereKeyNot($employee))
                ->whereIn('id', D::query()->select('employee_id')->where('office_id', $office->id)->where('state', '<>', D::RETIRED))->get(['name_en', 'name_ar'])->flatMap(static fn (WorkforceEmployee $one): array => [$one->name_en, $one->name_ar])),
        ]));
    }

    /**
     * Where somebody of this role usually stands: its department, under whoever leads it, looked over by the one who
     * audits. Whoever makes the draft answers for it until somebody else is named. What was named goes before.
     *
     * @return array<string, mixed>
     */
    private function firstPlace(WorkforceOffice $office, ?Template $template, User $by, EmployeeDraft $draft): array
    {
        $department = $template === null || isset($draft->place['department_id']) ? null : WorkforceDepartment::query()->where('office_id', $office->id)->where('key', $template->department)->whereNull('archived_at')->first();
        $department = isset($draft->place['department_id']) ? WorkforceDepartment::query()->where('office_id', $office->id)->find($draft->place['department_id']) : $department;
        $auditor = $template?->department === 'audit' ? null : D::query()->where('office_id', $office->id)->where('state', '<>', D::RETIRED)->whereHas('employee', static fn (Builder $one): Builder => $one->where('template_key', 'chief_auditor'))->orderBy('id')->value('id');

        $usual = [
            'department_id' => $department?->id,
            'manager_deployment_id' => $department?->lead_deployment_id,
            'manager_user_id' => $department?->lead_deployment_id === null ? $department?->manager_user_id : null,
            'reviewer_deployment_id' => $auditor !== null && $auditor !== $department?->lead_deployment_id ? $auditor : null,
            'responsible_user_id' => $draft->forUser ?? (int) $by->id,
        ];
        $place = StaffPlaces::after($usual, $draft->place);

        // One who was named for one of the two lines is not put into the other by custom.
        foreach (['reviewer', 'manager'] as $line) {
            $same = ($place['manager_deployment_id'] !== null && $place['manager_deployment_id'] == $place['reviewer_deployment_id']) || ($place['manager_user_id'] !== null && $place['manager_user_id'] == $place['reviewer_user_id']);

            if ($same && ! isset($draft->place[$line.'_user_id']) && ! isset($draft->place[$line.'_deployment_id'])) {
                $place = array_replace($place, [$line.'_user_id' => null, $line.'_deployment_id' => null]);
            }
        }

        return $place;
    }

    /** The version of this very employee, held. */
    private function ofThis(D $row, V $version): V
    {
        return V::query()->where('deployment_id', $row->id)->lockForUpdate()->findOrFail($version->id);
    }

    private function last(D $row): ?V
    {
        return V::query()->where('deployment_id', $row->id)->orderByDesc('number')->first();
    }

    private function count(D $row): void
    {
        $row->lock_version++;
        $row->save();
    }

    private function ofState(D $row, string $from, Actor $actor, ?int $version): OfficeEvent
    {
        return new OfficeEvent(EventType::DeploymentStage, $actor, deployment: (int) $row->id, department: self::number($row->department_id), facts: ['from' => $from, 'to' => $row->state, 'version' => $version] + (StaffEvents::isAKey($row->state_reason) ? ['why' => $row->state_reason] : []));
    }

    private function ofVersion(V $version, ?string $from, Actor $actor): OfficeEvent
    {
        return new OfficeEvent(EventType::VersionStage, $actor, deployment: (int) $version->deployment_id, facts: ['from' => $from, 'to' => $version->state ?? V::DRAFT, 'number' => (int) $version->number]);
    }

    /** The trail, the desks, and last the events, which hold the row of the office. */
    private function happened(string $action, WorkforceOffice $office, D $row, ?User $by, array $changes, OfficeEvent|array $events = [], ?string $why = null): void
    {
        $this->trail->write($action, $office, $row, $by, $changes);

        $events = is_array($events) ? $events : [$events];

        if ($events !== []) {
            $this->seats->settle($office, 'deployment_'.$row->state);
        }

        foreach ($events as $at => $event) {
            // Said once, with the first of what came of one act.
            $this->events->tell($office, $event, $at === 0 ? $why : null);
        }
    }

    /**
     * One decision about an employee, held against everybody else who decides about the staff of this office.
     *
     * @param  Closure(D, WorkforceOffice): list<string>  $act
     * @param  bool  $stopsWork  the work of the office is held then, before any row is
     * @return list<string>
     */
    private function on(D $deployment, Closure $act, bool $stopsWork = false): array
    {
        $office = $deployment->office()->with('members')->firstOrFail();
        [$row, $problems] = $this->made($office, function () use ($deployment, $office, $act, $stopsWork): array {
            $stopsWork && HoldBook::holdTheWorkUnder($office);
            $row = D::query()->lockForUpdate()->findOrFail($deployment->id);
            $problems = $row->lock_version !== $deployment->lock_version ? ['changed_meanwhile'] : $act($row, $office);

            return [$problems === [] ? $row : null, $problems];
        });

        if ($row !== null) {
            // Whoever asked goes on with what stands now.
            $deployment->setRawAttributes($row->getAttributes(), true)->unsetRelations();
        }

        return $problems;
    }

    /**
     * @template T
     *
     * @param  Closure(): array{0: T, 1: list<string>}  $act
     * @return array{0: T|null, 1: list<string>}
     */
    private function made(WorkforceOffice $office, Closure $act): array
    {
        try {
            return DB::transaction(static function () use ($office, $act): array {
                StaffPlaces::oneAtATime($office);
                [$made, $problems] = $act();

                // Nothing is half done: what was written before something stood in the way goes with it.
                return $problems === [] ? [$made, []] : throw new NothingDone(array_values(array_unique($problems)));
            });
        } catch (NothingDone $stopped) {
            return [null, $stopped->problems];
        }
    }

    private static function number(mixed $id): ?int
    {
        return $id === null ? null : (int) $id;
    }
}
