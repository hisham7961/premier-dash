<?php

declare(strict_types=1);

namespace App\Http\Resources\Workforce;

use App\Domain\Access\Permissions as P;
use App\Domain\Workforce\Academy\Trial;
use App\Domain\Workforce\Contracts\Schedules;
use App\Domain\Workforce\Contracts\SkillCatalogue;
use App\Domain\Workforce\Offices\OfficeClock;
use App\Domain\Workforce\Offices\OfficesInReach;
use App\Domain\Workforce\Staff\Foreseen;
use App\Domain\Workforce\Staff\Handover;
use App\Domain\Workforce\Staff\StaffDesk;
use App\Domain\Workforce\Staff\StaffMoves;
use App\Domain\Workforce\Staff\Template;
use App\Domain\Workforce\Staff\TemplateCatalogue;
use App\Domain\Workforce\Staff\Terms;
use App\Domain\Workforce\Staff\WorksToday;
use App\Domain\Workforce\Studio\Comparison;
use App\Http\Support\Refusal;
use App\Models\User;
use App\Models\WorkforceDepartment;
use App\Models\WorkforceDeployment;
use App\Models\WorkforceDeploymentVersion;
use App\Models\WorkforceEmployee;
use App\Models\WorkforceOffice;
use App\Models\WorkforcePerson;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Lang;

/**
 * How the staff of an office is told: a person as a person and an employee as an employee, everywhere in the same
 * shape. Rows of lists are read with {@see ROW}, so that a list costs the same however long it is.
 */
final readonly class StaffAnswer
{
    public const WORDS = 'workforce_staff';

    /** What a row of employees needs beside itself. @var list<string> */
    public const ROW = [
        'employee.assistantOf', 'department', 'managerEmployee.employee', 'reviewerEmployee.employee', 'version',
        // Whoever is named is asked whether they still reach the office.
        'managerPerson.role', 'managerPerson.permissionOverrides', 'reviewerPerson.role', 'reviewerPerson.permissionOverrides', 'responsible.role', 'responsible.permissionOverrides',
    ];

    public function __construct(private StaffDesk $desk, private SkillCatalogue $skills, private Schedules $schedules, private OfficeClock $clock, private WorksToday $today) {}

    /** @return array{kind: string, id: int, name: string, name_ar: string, title: null, title_ar: null}|null */
    public static function person(?User $person): ?array
    {
        return $person === null ? null : ['kind' => 'person', 'id' => (int) $person->id, 'name' => $person->name, 'name_ar' => $person->name, 'title' => null, 'title_ar' => null];
    }

    /** Somebody who has a part with an employee, and whether they still reach the office. @return array<string, mixed>|null */
    private static function stands(?User $person, WorkforceOffice $office): ?array
    {
        return $person === null ? null : [...self::person($person), 'reaches_the_office' => OfficesInReach::reaches($person, $office)];
    }

    /** What a person wrote is told as they wrote it. The platform gives a word of its own, which is told in both languages. @return array{state_reason: string|null, state_reason_ar: string|null} */
    private static function why(?string $reason): array
    {
        $told = static fn (string $language): ?string => $reason !== null && preg_match('/^[a-z_]+$/D', $reason) === 1 && Lang::has($key = self::WORDS.'.reasons.'.$reason, $language, false) ? (string) __($key, [], $language) : $reason;

        return ['state_reason' => $told('en'), 'state_reason_ar' => $told('ar')];
    }

    /** @return array<string, mixed>|null by the number of the deployment, which is what an address takes */
    public static function employee(?WorkforceDeployment $deployment): ?array
    {
        $employee = $deployment?->employee;

        return $employee === null ? null : [
            'kind' => 'employee', 'id' => (int) $deployment->id, 'name' => $employee->name_en, 'name_ar' => $employee->name_ar, 'title' => $employee->title_en, 'title_ar' => $employee->title_ar, 'look' => (object) $employee->look,
        ];
    }

    /** @return array{id: int, name: string, name_ar: string}|null */
    public static function named(?WorkforceDepartment $department): ?array
    {
        return $department === null ? null : ['id' => (int) $department->id, 'name' => $department->name_en, 'name_ar' => $department->name_ar];
    }

    /** @return array<string, mixed> */
    public function row(WorkforceDeployment $one, WorkforceOffice $office, User $reader): array
    {
        $employee = $one->employee;

        return [
            'id' => (int) $one->id, 'employee_id' => (int) $one->employee_id, 'kind' => $employee->kind,
            'name' => $employee->name_en, 'name_ar' => $employee->name_ar, 'title' => $employee->title_en, 'title_ar' => $employee->title_ar, 'look' => (object) $employee->look,
            'role' => $employee->template_key, 'specialist' => $employee->specialist, 'officer' => $employee->officer, 'assistant_of' => self::person($employee->assistantOf),
            'department' => self::named($one->department),
            'manager' => self::stands($one->managerPerson, $office) ?? self::employee($one->managerEmployee),
            'reviewer' => self::stands($one->reviewerPerson, $office) ?? self::employee($one->reviewerEmployee),
            'responsible' => self::stands($one->responsible, $office),
            'level' => $one->level, 'at_once' => $one->at_once,
            'state' => $one->state, ...self::why($one->state_reason), 'state_at' => $one->state_at?->toIso8601String(),
            // Set to work, and still not at work today: which of its days it is, or that nobody answers for it any more.
            'held_back' => $one->isSetToWork() ? Refusal::sentences($this->today->whyNot($one, $office), self::WORDS) : [],
            'version' => StaffMoves::hasTerms($one->state) ? $one->version?->number : null,
            'from_on' => $one->from_on?->toDateString(), 'until_on' => $one->until_on?->toDateString(),
            'lock_version' => $one->lock_version, 'may' => $this->desk->may($one, $office, $reader),
        ];
    }

    /** Everything a page about one employee needs from the registry. @return array<string, mixed> */
    public function whole(WorkforceDeployment $one, WorkforceOffice $office, User $reader): array
    {
        $one->load([...self::ROW, 'employee', 'version.maker', 'version.approver']);
        $last = $one->versions()->with(['maker', 'approver'])->first();
        $open = $last !== null && $this->desk->isOpen($last) ? $last : null;
        $force = StaffMoves::hasTerms($one->state) ? $one->version : null;
        $others = static fn (string $column): array => WorkforceDeployment::query()->where($column, $one->id)->where('state', '<>', WorkforceDeployment::RETIRED)->with('employee')->orderBy('id')->get()->map(self::employee(...))->all();
        $held = $force ?? $open ?? $last;

        return [
            ...$this->row($one, $office, $reader),
            'about' => $one->employee->about_en, 'about_ar' => $one->employee->about_ar,
            'in_force' => $force === null ? null : $this->version($force, $office, $reader),
            'open_version' => $open === null ? null : $this->version($open, $office, $reader),
            'skills' => $held === null ? [] : $this->holds(Terms::read($held->terms), $office),
            'leads' => WorkforceDepartment::query()->where('lead_deployment_id', $one->id)->orderBy('position')->get()->map(self::named(...))->all(),
            'manages' => $others('manager_deployment_id'), 'reviews' => $others('reviewer_deployment_id'),
            // What it reviews before it is finished goes to another one as well before it retires.
            'open_orders' => $this->desk->openOrders($one)->count(), 'in_hand' => Handover::inHandOf($one)->count(), 'to_review' => Handover::reviewedBy($one)->count(),
            'next_turn' => $one->isAtWork() ? $this->schedules->next($one)?->format(DATE_ATOM) : null,
        ];
    }

    /** One version in a list. @return array<string, mixed> */
    public function versionRow(WorkforceDeploymentVersion $one, WorkforceOffice $office, User $reader): array
    {
        return [
            'id' => (int) $one->id, 'number' => $one->number, 'state' => $one->state, 'state_reason' => $one->state_reason, 'digest' => $one->digest === null ? null : trim($one->digest),
            'made_by' => self::person($one->maker), 'made_at' => $one->created_at?->toIso8601String(),
            'approved_by' => self::person($one->approver), 'approved_at' => $one->approved_at?->toIso8601String(), 'effective_at' => $one->effective_at?->toIso8601String(),
            'may' => [
                ...($one->state === WorkforceDeploymentVersion::DRAFT && OfficesInReach::holdsFor($reader, P::WORKFORCE_STAFF, $office) ? ['write'] : []),
                ...($this->desk->mayGoOnFrom($one, $office, $reader) ? ['next_version'] : []),
                ...array_values(array_filter(StaffMoves::OF_A_VERSION[$one->state], fn (string $to): bool => array_any(StaffMoves::takes($one->state, $to), static fn (string $permission): bool => OfficesInReach::holdsFor($reader, $permission, $office))
                    // Whoever wrote in it, or may not give its level or approve in its field, is not offered to approve it.
                    && ($to !== WorkforceDeploymentVersion::APPROVED || (! in_array((int) $reader->id, $one->writers(), true) && $this->desk->mayApproveSuch($one, $office, $reader))))),
            ],
        ];
    }

    /** @return array<string, mixed> */
    public function version(WorkforceDeploymentVersion $one, WorkforceOffice $office, User $reader): array
    {
        $force = $one->deployment->version;
        $beside = $force !== null && (int) $force->id !== (int) $one->id && $this->desk->isOpen($one) ? $force : null;

        return [
            ...$this->versionRow($one, $office, $reader),
            'terms' => $this->terms($one->terms, $office, $reader),
            // What is different from the version in force, and which of it had to be tested and approved anew.
            'beside_the_one_in_force' => $beside === null ? null : Terms::between($beside->terms, $one->terms),
            'missing' => $one->state === WorkforceDeploymentVersion::DRAFT ? Refusal::sentences($this->desk->missing($one), self::WORDS) : [],
            'trial' => self::trial($this->desk->trial($one)),
        ];
    }

    /**
     * The terms, with instructions for whoever writes or approves them. That there are some is told to everybody.
     *
     * @param  array<string, mixed>  $stored
     * @return array<string, mixed>
     */
    private function terms(array $stored, WorkforceOffice $office, User $reader): array
    {
        $terms = Terms::whole($stored);
        $reads = Comparison::readsInstructions($office, $reader);

        return array_replace($terms, [
            'instructions' => $reads ? $terms['instructions'] : null, 'has_instructions' => $terms['instructions'] !== null,
            // As they hold today: a version never goes above what the installation allows.
            'limits' => Terms::read($stored)->limits,
        ]);
    }

    /** @return list<array<string, mixed>> */
    private function holds(Terms $terms, WorkforceOffice $office): array
    {
        return array_map(function (string $key) use ($terms, $office): array {
            $skill = $this->skills->get($key);
            $standing = $skill?->standing($office);
            $definition = $skill?->definition();

            return [
                'key' => $key, 'name' => $definition?->names['en'], 'name_ar' => $definition?->names['ar'], 'version' => $terms->skills[$key],
                'ready' => $standing?->ready ?? false, 'why' => $standing === null ? 'skill_is_not_there' : $standing->why, 'missing' => $standing?->missing ?? [],
            ];
        }, array_keys($terms->skills));
    }

    public function trialOf(WorkforceDeploymentVersion $one): Trial
    {
        return $this->desk->trial($one);
    }

    /** @return array{passed: bool|null, covers: list<string>, at: string|null, why: string|null} */
    public static function trial(Trial $trial): array
    {
        return ['passed' => $trial->passed, 'covers' => $trial->covers, 'at' => $trial->at?->format(DATE_ATOM), 'why' => $trial->why];
    }

    /** @return array<string, mixed> */
    public function foreseen(Foreseen $told): array
    {
        return [
            'problems' => $told->problems, 'details' => Refusal::sentences($told->problems, self::WORDS), 'open_orders' => $told->openOrders,
            'changes' => array_map(fn (array $one): array => ['what' => $one['what'], 'from' => $this->inNames($one['what'], $one['from']), 'to' => $this->inNames($one['what'], $one['to'])], $told->changes),
        ];
    }

    private function inNames(string $what, mixed $value): mixed
    {
        $employees = static fn (array $ids): array => WorkforceDeployment::query()->whereKey($ids)->with('employee')->orderBy('id')->get()->map(self::employee(...))->all();

        return match ($what) {
            'department' => $value === null ? null : self::named(WorkforceDepartment::query()->find($value)),
            'leads' => WorkforceDepartment::query()->whereKey($value)->orderBy('id')->get()->map(self::named(...))->all(),
            'manages', 'reviews' => $employees($value),
            'responsible' => self::person(User::query()->find($value)),
            'manager', 'reviewer' => $value === null ? null : (str_starts_with($value, 'person:') ? self::person(User::query()->find((int) substr($value, 7))) : $employees([(int) substr($value, 9)])[0] ?? null),
            default => $value,
        };
    }

    /**
     * @param  Collection<int, int>  $employees  how many work in each, by its number
     * @param  Collection<int, int>  $people
     * @return array<string, mixed>
     */
    public static function department(WorkforceDepartment $one, Collection $employees, Collection $people, bool $staffs): array
    {
        return [
            ...self::named($one), 'key' => $one->key, 'under' => $one->parent_id === null ? null : (int) $one->parent_id, 'position' => $one->position,
            'lead' => self::employee($one->lead), 'manager' => self::person($one->manager),
            'employees' => (int) ($employees[$one->id] ?? 0), 'people' => (int) ($people[$one->id] ?? 0),
            'closed_at' => $one->archived_at?->toIso8601String(), 'lock_version' => $one->lock_version, 'may' => ! $staffs ? [] : ($one->archived_at === null ? ['change', 'close'] : ['reopen']),
        ];
    }

    /**
     * @param  bool  $behind  whether something is still theirs, which is asked of one and not of a list
     * @return array<string, mixed>
     */
    public function colleague(WorkforcePerson $one, WorkforceOffice $office, User $reader, bool $behind = false): array
    {
        $today = $this->clock->today($office)->toDateString();
        $here = $one->isHereOn($today);
        $left = $one->hasLeftBy($today);
        $stands = $here ? $one->standsAs() : null;

        return [
            'id' => (int) $one->id, 'person' => self::person($one->user), 'part' => $one->part, 'title' => $one->title_en, 'title_ar' => $one->title_ar, 'look' => (object) $one->look,
            'department' => self::named($one->department), 'manager' => self::person($one->manager),
            // Said by themselves, or not known.
            'standing' => $stands, 'standing_until' => $stands === null || $stands === 'available' ? null : $one->standing_until?->toIso8601String(), 'standing_at' => $stands === null ? null : $one->standing_at?->toIso8601String(),
            'from_on' => $one->from_on?->toDateString(), 'until_on' => $one->until_on?->toDateString(), 'here' => $here, 'begins_later' => ! $here && ! $left,
            // Whoever lost a book since still stands in the list, and may no longer be given anything.
            'reaches_the_office' => OfficesInReach::reaches($one->user, $office),
            'lock_version' => $one->lock_version,
            'may' => array_keys(array_filter([
                'stand' => $here && (int) $one->user_id === (int) $reader->id,
                'change' => ! $left && OfficesInReach::holdsFor($reader, P::WORKFORCE_STAFF, $office),
                'leave' => ($here || ($left && $behind)) && OfficesInReach::holdsFor($reader, P::WORKFORCE_APPOINT, $office),
            ])),
        ];
    }

    /** @return array<string, mixed> */
    public static function template(Template $one): array
    {
        $words = static fn (string $kind, array $keys): array => array_map(static fn (string $key): array => ['key' => $key, 'name' => (string) __(self::WORDS.".{$kind}.{$key}", [], 'en'), 'name_ar' => (string) __(self::WORDS.".{$kind}.{$key}", [], 'ar')], $keys);
        $department = TemplateCatalogue::DEPARTMENTS[$one->department];

        return [
            'key' => $one->key, 'version' => $one->version, 'department' => ['key' => $one->department, 'name' => $department['en'], 'name_ar' => $department['ar']],
            'executive' => $one->executive, 'for_one_person' => $one->forOnePerson, 'title' => $one->title['en'], 'title_ar' => $one->title['ar'],
            'about' => $one->about['en'], 'about_ar' => $one->about['ar'], 'usual' => ['name' => $one->name['en'], 'name_ar' => $one->name['ar'], 'title' => $one->title['en'], 'title_ar' => $one->name['title_ar'], 'look' => $one->look],
            'duties' => $one->duties, 'goals' => $one->goals, 'specialist' => $one->specialist, 'officer' => $one->officer, 'skills' => $one->skills, 'level' => $one->level,
            'fits' => $one->fits, 'needs' => $words('needs', $one->needs), 'measures' => $words('measures', $one->measures()), 'rhythm' => $one->rhythm, 'risk' => $one->risk,
        ];
    }

    /** @return array<string, mixed> */
    public static function shared(WorkforceEmployee $one): array
    {
        return ['id' => (int) $one->id, 'name' => $one->name_en, 'name_ar' => $one->name_ar, 'title' => $one->title_en, 'title_ar' => $one->title_ar, 'about' => $one->about_en, 'about_ar' => $one->about_ar, 'look' => (object) $one->look, 'role' => $one->template_key];
    }
}
