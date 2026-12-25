<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Staff;

use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\Permissions;
use App\Domain\Business\Profiles\BusinessProfile;
use App\Domain\Workforce\Actor;
use App\Domain\Workforce\Contracts\Seats;
use App\Domain\Workforce\Events\EventType;
use App\Domain\Workforce\Events\OfficeEvent;
use App\Domain\Workforce\Events\OfficeEvents;
use App\Domain\Workforce\Governance\VersionRequests;
use App\Domain\Workforce\Offices\OfficeClock;
use App\Domain\Workforce\Offices\OfficesInReach;
use App\Domain\Workforce\Offices\OfficeTrail;
use App\Domain\Workforce\Studio\Approvers;
use App\Models\User;
use App\Models\WorkforceDepartment;
use App\Models\WorkforceDeployment;
use App\Models\WorkforceOffice;
use App\Models\WorkforcePerson;
use Closure;
use Illuminate\Support\Facades\DB;

/**
 * The only writer of departments: opened from the roles that fit the company or by a name of one's own, renamed,
 * moved, given a lead, and closed. A closed one is kept with everybody who was in it. To lead one gives no right.
 *
 * Every call gives back what stood in the way, in the keys of `workforce_staff.problems`. The department handed in is
 * the one its reader saw: one that was read before somebody else changed it is refused with `changed_meanwhile`.
 */
final readonly class DepartmentDesk
{
    public const MOST = 40;

    public function __construct(private OfficeTrail $trail, private StaffEvents $events, private Seats $seats, private OfficeClock $clock, private StillHere $here, private Approvers $approvers, private VersionRequests $requests) {}

    /** What the companies of an office do, as far as somebody said. @return list<string> */
    public function activities(WorkforceOffice $office): array
    {
        $books = array_merge(...array_map(CompanyAuthority::companiesBehind(...), $office->companyIds()));

        return $books === [] ? [] : BusinessProfile::forCompanies(array_values(array_unique($books)))->enabled()->map(static fn (object $one): string => $one->key)->values()->all();
    }

    /**
     * Departments of the catalogue, by key. One that was closed is opened again and not made twice.
     *
     * @param  list<string>  $keys
     * @return list<string>
     */
    public function open(WorkforceOffice $office, array $keys, User $by): array
    {
        return $this->deciding($office, $by, function () use ($office, $keys, $by): array {
            if ($keys === [] || array_diff($keys, array_keys(TemplateCatalogue::DEPARTMENTS)) !== []) {
                return ['department_not_known'];
            }

            foreach (array_intersect(array_keys(TemplateCatalogue::DEPARTMENTS), $keys) as $key) {
                $names = TemplateCatalogue::DEPARTMENTS[$key];
                $department = WorkforceDepartment::query()->firstOrCreate(['office_id' => $office->id, 'key' => $key], ['name_en' => $names['en'], 'name_ar' => $names['ar'], 'position' => $this->next($office)]);

                if ($department->wasRecentlyCreated || $department->archived_at !== null) {
                    $department->update(['archived_at' => null] + ($department->wasRecentlyCreated ? [] : ['lock_version' => $department->lock_version + 1]));
                    $this->happened('opened', $office, $department, $by);
                }
            }

            return $this->tooMany($office);
        });
    }

    /**
     * A department by a name of one's own.
     *
     * @return array{0: WorkforceDepartment|null, 1: list<string>}
     */
    public function add(WorkforceOffice $office, ?string $nameEn, ?string $nameAr, ?int $under, User $by): array
    {
        $department = null;
        $problems = $this->deciding($office, $by, function () use ($office, $nameEn, $nameAr, $under, $by, &$department): array {
            [$en, $ar] = self::names($nameEn, $nameAr);
            $problems = array_keys(array_filter([
                'name_it' => $en === null,
                'name_is_taken' => $en !== null && $this->isTaken($office, $en, $ar),
                'department_is_not_here' => $under !== null && ! $this->here($office, $under),
            ]));

            if ($problems !== []) {
                return $problems;
            }

            $department = WorkforceDepartment::query()->create([
                'office_id' => $office->id, 'key' => 'own_'.(1 + (int) WorkforceDepartment::query()->where('office_id', $office->id)->max('id')), 'name_en' => $en, 'name_ar' => $ar, 'parent_id' => $under, 'position' => $this->next($office),
            ]);
            $this->happened('opened', $office, $department, $by);

            return $this->tooMany($office);
        });

        return [$problems === [] ? $department : null, $problems];
    }

    /**
     * Another name, place in the order or under another one, another lead or manager.
     *
     * @param  array{name_en?: string|null, name_ar?: string|null, parent_id?: int|null, position?: int, lead_deployment_id?: int|null, manager_user_id?: int|null}  $given  what is not named stays
     * @param  string|null  $why  kept in the history of whoever leads it from now on
     * @return list<string>
     */
    public function change(WorkforceDepartment $department, array $given, User $by, ?string $why = null): array
    {
        $office = $department->office()->with('members')->firstOrFail();

        return $this->deciding($office, $by, function () use ($department, $office, $given, $by, $why): array {
            $now = WorkforceDepartment::query()->lockForUpdate()->findOrFail($department->id);
            $led = $now->lead_deployment_id;

            if ($now->lock_version !== $department->lock_version) {
                return ['changed_meanwhile'];
            }

            $names = array_intersect_key($given, ['name_en' => true, 'name_ar' => true]);

            if ($names !== []) {
                [$given['name_en'], $given['name_ar']] = self::names(...array_replace(['name_en' => $now->name_en, 'name_ar' => $now->name_ar], $names));
            }

            [$under, $lead, $manager] = [$given['parent_id'] ?? null, $given['lead_deployment_id'] ?? null, $given['manager_user_id'] ?? null];
            $problems = array_keys(array_filter([
                'department_is_closed' => $now->archived_at !== null,
                'name_it' => $names !== [] && $given['name_en'] === null,
                'name_is_taken' => $names !== [] && $given['name_en'] !== null && $this->isTaken($office, $given['name_en'], $given['name_ar'], (int) $now->id),
                'department_is_not_here' => $under !== null && ! $this->here($office, (int) $under),
                'departments_go_round_in_a_circle' => $under !== null && $this->isUnder($office, (int) $under, (int) $now->id),
                // Whoever leads a department works in it.
                'lead_is_not_in_the_department' => $lead !== null && ! WorkforceDeployment::query()->where('office_id', $office->id)->where('department_id', $now->id)->where('state', '<>', WorkforceDeployment::RETIRED)->whereKey($lead)->exists(),
                'person_is_not_here' => $manager !== null && $this->here->named($manager, $office) === null,
            ]));

            if ($problems === []) {
                $now->fill(array_intersect_key($given, array_flip(['name_en', 'name_ar', 'parent_id', 'position', 'lead_deployment_id', 'manager_user_id'])));
                $changed = array_keys($now->getDirty());

                if ($changed !== []) {
                    $now->lock_version++;
                    $now->save();
                    // Whoever leads it from now on and whoever does no longer each read so in their own history.
                    $leads = ! in_array('lead_deployment_id', $changed, true) ? [] : array_filter([
                        $lead === null ? null : StaffEvents::leads((int) $lead, (int) $now->id, true, $by), $led === null ? null : StaffEvents::leads((int) $led, (int) $now->id, false, $by),
                    ]);
                    $this->happened('changed', $office, $now, $by, ['changed' => $changed], array_values($leads), $why);
                }

                $department->setRawAttributes($now->getAttributes(), true);
            }

            return $problems;
        });
    }

    /**
     * Closes a department. Whoever works in it goes to another one that is named, with the departments under it;
     * those who left before stay in it, so what was is still read.
     *
     * @return list<string>
     */
    public function close(WorkforceDepartment $department, ?WorkforceDepartment $to, User $by): array
    {
        $office = $department->office()->with('members')->firstOrFail();

        return $this->deciding($office, $by, function () use ($department, $office, $to, $by): array {
            $now = WorkforceDepartment::query()->lockForUpdate()->findOrFail($department->id);

            if ($now->lock_version !== $department->lock_version) {
                return ['changed_meanwhile'];
            }

            $employees = WorkforceDeployment::query()->where('office_id', $office->id)->where('department_id', $now->id)->where('state', '<>', WorkforceDeployment::RETIRED);
            $day = $this->clock->today($office)->toDateString();
            $people = WorkforcePerson::query()->where('office_id', $office->id)->where('department_id', $now->id)->where(static fn ($one) => $one->whereNull('until_on')->orWhere('until_on', '>=', $day));
            $under = WorkforceDepartment::query()->where('office_id', $office->id)->where('parent_id', $now->id)->whereNull('archived_at');
            $moves = $employees->exists() || $people->exists() || $under->exists();
            $problems = array_keys(array_filter([
                'department_is_closed' => $now->archived_at !== null,
                'say_where_they_go' => $moves && $to === null,
                'department_is_not_here' => $to !== null && ((int) $to->id === (int) $now->id || ! $this->here($office, (int) $to->id)),
                'departments_go_round_in_a_circle' => $to !== null && $this->isUnder($office, (int) $to->id, (int) $now->id),
                // To move somebody at work is for whoever appoints.
                'not_permitted' => (clone $employees)->whereNotIn('state', [WorkforceDeployment::DRAFT, WorkforceDeployment::TESTING, WorkforceDeployment::IN_REVIEW])->exists() && ! OfficesInReach::holdsFor($by, Permissions::WORKFORCE_APPOINT, $office),
            ]));

            // Whoever comes into a field of its own by it is taken in there by whoever approves for that field.
            foreach ($problems === [] ? (clone $employees)->whereNotNull('version_id')->with('version')->orderBy('id')->get() : [] as $one) {
                $problems = [...$problems, ...(StaffMoves::hasTerms($one->state) ? $this->approvers->whyNotInto($one->version, (int) $now->id, (int) $to?->id, $office, $by) : [])];
            }

            if ($problems !== []) {
                return array_values(array_unique($problems));
            }

            $led = $now->lead_deployment_id;
            $moved = (clone $employees)->orderBy('id')->pluck('id')->map(intval(...))->all();
            $employees->update(['department_id' => $to?->id, 'lock_version' => DB::raw('lock_version + 1'), 'updated_at' => now()]);
            WorkforceDeployment::query()->whereKey($moved)->orderBy('id')->get()->each(fn (WorkforceDeployment $one) => $this->requests->renew($office, $one));
            $people->update(['department_id' => $to?->id, 'lock_version' => DB::raw('lock_version + 1'), 'updated_at' => now()]);
            $under->update(['parent_id' => $to?->id, 'lock_version' => DB::raw('lock_version + 1'), 'updated_at' => now()]);
            $now->update(['archived_at' => now(), 'lead_deployment_id' => null, 'lock_version' => $now->lock_version + 1]);
            $department->setRawAttributes($now->getAttributes(), true);
            $this->happened('closed', $office, $now, $by, ['to' => $to?->id, 'moved' => $moved], array_map(static fn (int $one): OfficeEvent => StaffEvents::place($one, $now->id, $to?->id, $by, ['leads' => $one === (int) $led ? false : null]), $moved));

            return [];
        });
    }

    /** @return list<string> */
    public function reopen(WorkforceDepartment $department, User $by): array
    {
        $office = $department->office()->with('members')->firstOrFail();

        return $this->deciding($office, $by, function () use ($department, $office, $by): array {
            $now = WorkforceDepartment::query()->lockForUpdate()->findOrFail($department->id);

            if ($now->lock_version !== $department->lock_version) {
                return ['changed_meanwhile'];
            }

            if ($now->archived_at === null) {
                return [];
            }

            if ($this->isTaken($office, $now->name_en, $now->name_ar, (int) $now->id)) {
                return ['name_is_taken'];
            }

            $now->update(['archived_at' => null, 'parent_id' => $now->parent_id !== null && $this->here($office, (int) $now->parent_id) ? $now->parent_id : null, 'lock_version' => $now->lock_version + 1]);
            $department->setRawAttributes($now->getAttributes(), true);
            $this->happened('opened', $office, $now, $by);

            return $this->tooMany($office);
        });
    }

    /** @return array{0: string|null, 1: string|null} */
    private static function names(?string $name_en, ?string $name_ar): array
    {
        [$en, $ar] = [trim((string) $name_en) ?: null, trim((string) $name_ar) ?: null];

        return [$en ?? $ar, $ar ?? $en];
    }

    private function here(WorkforceOffice $office, int $id): bool
    {
        return WorkforceDepartment::query()->where('office_id', $office->id)->whereNull('archived_at')->whereKey($id)->exists();
    }

    private function isTaken(WorkforceOffice $office, string $en, string $ar, ?int $but = null): bool
    {
        return WorkforceDepartment::query()->where('office_id', $office->id)->whereNull('archived_at')->when($but !== null, static fn ($others) => $others->whereKeyNot($but))
            ->where(static fn ($one) => $one->whereRaw('lower(name_en) = ?', [mb_strtolower($en)])->orWhere('name_ar', $ar))->exists();
    }

    /** Whether the first is the second or stands anywhere under it. */
    private function isUnder(WorkforceOffice $office, int $one, int $other): bool
    {
        $parents = WorkforceDepartment::query()->where('office_id', $office->id)->pluck('parent_id', 'id');
        $seen = [];

        while ($one !== $other) {
            $seen[] = $one;

            if (($parents[$one] ?? null) === null || in_array((int) $parents[$one], $seen, true)) {
                return false;
            }

            $one = (int) $parents[$one];
        }

        return true;
    }

    private function next(WorkforceOffice $office): int
    {
        return 1 + (int) WorkforceDepartment::query()->where('office_id', $office->id)->max('position');
    }

    /** @return list<string> */
    private function tooMany(WorkforceOffice $office): array
    {
        return WorkforceDepartment::query()->where('office_id', $office->id)->whereNull('archived_at')->count() > self::MOST ? ['too_many_departments'] : [];
    }

    /**
     * @param  array<string, mixed>  $changes
     * @param  list<OfficeEvent>  $besides  told first, and the first of them with why
     */
    private function happened(string $what, WorkforceOffice $office, WorkforceDepartment $department, User $by, array $changes = [], array $besides = [], ?string $why = null): void
    {
        $this->trail->write(match ($what) {
            'opened' => 'workforce.department.opened',
            'closed' => 'workforce.department.closed',
            default => 'workforce.department.changed',
        }, $office, $department, $by, $changes);
        $this->seats->settle($office, 'department_'.$what);

        foreach ([...$besides, new OfficeEvent(EventType::DepartmentChanged, Actor::person($by), department: (int) $department->id, facts: ['what' => $what])] as $at => $event) {
            $this->events->tell($office, $event, $at === 0 && $besides !== [] ? $why : null);
        }
    }

    /**
     * @param  Closure(): list<string>  $act
     * @return list<string>
     */
    private function deciding(WorkforceOffice $office, User $by, Closure $act): array
    {
        if (! OfficesInReach::holdsFor($by, Permissions::WORKFORCE_STAFF, $office)) {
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
