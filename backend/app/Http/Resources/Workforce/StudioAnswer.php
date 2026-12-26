<?php

declare(strict_types=1);

namespace App\Http\Resources\Workforce;

use App\Domain\Access\Permissions;
use App\Domain\Support\ReadOnce;
use App\Domain\Workforce\Contracts\SkillCatalogue;
use App\Domain\Workforce\Offices\OfficesInReach;
use App\Domain\Workforce\Skills\SkillStandings;
use App\Domain\Workforce\Staff\TemplateCatalogue;
use App\Domain\Workforce\Staff\Terms;
use App\Domain\Workforce\Studio\Approvers;
use App\Domain\Workforce\Studio\Builder;
use App\Domain\Workforce\Studio\Comparison;
use App\Domain\Workforce\Studio\RolesHere;
use App\Domain\Workforce\Studio\Templates;
use App\Domain\Workforce\Studio\TermsInWords;
use App\Http\Support\Refusal;
use App\Models\User;
use App\Models\WorkforceApprover;
use App\Models\WorkforceDepartment;
use App\Models\WorkforceDeployment;
use App\Models\WorkforceDeploymentVersion;
use App\Models\WorkforceEmployee;
use App\Models\WorkforceOffice;
use App\Models\WorkforceStaffingProposal;
use App\Models\WorkforceTemplate;
use App\Models\WorkforceTemplateVersion;
use Illuminate\Support\Collection;

/** How the studio is told: every key with its words in both languages. */
final readonly class StudioAnswer
{
    public const WORDS = 'workforce_studio';

    public function __construct(private Builder $builder, private StaffAnswer $staff, private SkillCatalogue $skills, private TermsInWords $words, private Approvers $approvers) {}

    /**
     * @param  array<string, int|string>  $with
     * @return array{key: string, name: string, name_ar: string}
     */
    public static function said(string $group, string $key, array $with = []): array
    {
        return ['key' => $key, 'name' => (string) __(self::WORDS.'.'.$group.'.'.$key, $with, 'en'), 'name_ar' => (string) __(self::WORDS.'.'.$group.'.'.$key, $with, 'ar')];
    }

    /** @return array<string, mixed> the version as it is written, step by step */
    public function builder(WorkforceDeploymentVersion $version, WorkforceOffice $office, User $reader): array
    {
        $told = $this->builder->of($version, $office, $reader);
        $row = $version->deployment()->with(StaffAnswer::ROW)->firstOrFail();
        $terms = Terms::whole($version->terms);

        return [
            'employee' => $this->staff->row($row, $office, $reader), 'version' => $this->staff->versionRow($version, $office, $reader),
            'begun_from' => $this->begunFrom($row),
            'steps' => array_map(static fn (array $one): array => self::said('steps', $one['key']) + $one, $told['steps']),
            'names' => $this->names($terms),
            'next' => $this->nextInWords($told['next']),
            'way' => array_map(static fn (array $one): array => self::said('way', $one['key']) + $one, $told['way']),
            'trial' => StaffAnswer::trial($this->staff->trialOf($version)),
            'role' => $told['role'],
            'approved_by' => $told['approved_by']['field'] === null ? null : ['field' => self::said('fields', $told['approved_by']['field']), 'named' => User::query()->whereKey($told['approved_by']['named'])->orderBy('id')->get()->map(StaffAnswer::person(...))->all()],
            'has_instructions' => $told['has_instructions'], 'kept_from_you' => $told['kept_from_you'],
        ];
    }

    /** The next stage of somebody on the way, for a list of them. @return array<string, mixed>|null */
    public function nextOf(WorkforceDeploymentVersion $version, WorkforceDeployment $row, WorkforceOffice $office, User $reader): ?array
    {
        return $this->nextInWords($this->builder->next($version, $row, $office, $reader));
    }

    /**
     * @param  array<string, mixed>|null  $next
     * @return array<string, mixed>|null
     */
    private function nextInWords(?array $next): ?array
    {
        return $next === null ? null : [
            ...$next, 'takes' => array_map(SkillStandings::right(...), $next['takes']),
            'in_the_way' => Refusal::sentences($next['in_the_way'], StaffAnswer::WORDS),
        ];
    }

    /**
     * What stands in the lists of its terms, in words.
     *
     * @param  array<string, mixed>  $terms
     * @return array<string, list<array<string, mixed>>>
     */
    private function names(array $terms): array
    {
        return array_map(fn (string $term): array => array_map(fn (mixed $one): array => $this->words->entry($term, $one), $terms[$term]), array_combine($lists = ['skills', 'permissions', 'sources', 'may_begin', 'schedules', 'results', 'activities', 'brands'], $lists));
    }

    /** @return array<string, mixed>|null */
    private function begunFrom(WorkforceDeployment $row): ?array
    {
        $from = $row->begun_from;

        if ($from === null) {
            return null;
        }

        $of = match ($from['what']) {
            'role' => ($role = TemplateCatalogue::get($from['key'])) === null ? null : ['name' => $role->title['en'], 'name_ar' => $role->title['ar']],
            'template' => ($template = WorkforceTemplate::query()->find($from['id'])) === null ? null : ['name' => $template->title_en, 'name_ar' => $template->title_ar],
            'copy' => ($copied = WorkforceDeployment::query()->with('employee')->find($from['id'])) === null ? null : ['name' => $copied->employee->name_en, 'name_ar' => $copied->employee->name_ar],
            default => null,
        };

        return ['what' => self::said('begun_from', $from['what']), 'of' => $of === null ? null : $of + ['id' => $from['id'] ?? $from['key'], 'version' => $from['version']]];
    }

    /** @return array<string, mixed> */
    public static function template(WorkforceTemplate $one, WorkforceOffice $office, User $reader): array
    {
        $department = TemplateCatalogue::DEPARTMENTS[$one->department_key] ?? null;
        $role = TemplateCatalogue::get($one->role_key);

        return [
            'id' => (int) $one->id, 'title' => $one->title_en, 'title_ar' => $one->title_ar, 'about' => $one->about_en, 'about_ar' => $one->about_ar, 'version' => $one->version,
            'department' => $department === null ? null : ['key' => $one->department_key, 'name' => $department['en'], 'name_ar' => $department['ar']],
            'role' => $role === null ? null : ['key' => $role->key, 'name' => $role->title['en'], 'name_ar' => $role->title['ar']],
            'made_by' => StaffAnswer::person($one->maker), 'changed_at' => $one->updated_at?->toIso8601String(), 'closed_at' => $one->archived_at?->toIso8601String(), 'lock_version' => $one->lock_version,
            'may' => match (true) {
                ! OfficesInReach::holdsFor($reader, Permissions::WORKFORCE_STAFF, $office) => [],
                default => $one->archived_at === null ? ['change', 'close', 'begin'] : ['reopen'],
            },
        ];
    }

    /** @return array<string, mixed> */
    public function wholeTemplate(WorkforceTemplate $one, WorkforceOffice $office, User $reader): array
    {
        $terms = Templates::termsOf($one);
        $reads = Comparison::readsInstructions($office, $reader);

        return [
            ...self::template($one, $office, $reader), 'terms' => ['instructions' => $reads ? $terms['instructions'] : null] + Terms::whole($terms), 'has_instructions' => $terms['instructions'] !== null, 'names' => $this->names(Terms::whole($terms)),
            'here' => RolesHere::in($office, $reader)->of($one->role_key, array_column($terms['skills'], 'key')),
            'versions' => $one->versions()->with('maker')->limit(50)->get()->map(static fn (WorkforceTemplateVersion $version): array => ['number' => $version->number, 'made_by' => StaffAnswer::person($version->maker), 'at' => $version->created_at?->toIso8601String()])->all(),
            'employees' => WorkforceDeployment::query()->where('begun_from->what', 'template')->where('begun_from->id', $one->id)->where('state', '<>', WorkforceDeployment::RETIRED)->with('employee')->orderBy('id')->get()->map(StaffAnswer::employee(...))->all(),
        ];
    }

    /**
     * The employees some proposals name, looked up together before each of them is told.
     *
     * @param  list<int>  $ids
     * @return Collection<int, WorkforceDeployment> in their order
     */
    public static function staff(array $ids): Collection
    {
        return collect(ReadOnce::among('employee of a proposal ', array_map(intval(...), $ids), static fn (array $of): array => WorkforceDeployment::query()->whereKey($of)->with('employee')->get()->keyBy('id')->all()))->filter()->sortKeys();
    }

    /**
     * @param  array<string, mixed>  $one
     * @return array<string, mixed>
     */
    public function proposal(array $one): array
    {
        $role = TemplateCatalogue::get($one['role']);
        $skill = fn (string $key): array => ($names = $this->skills->get($key)?->definition()->names) === null ? ['key' => $key, 'name' => null, 'name_ar' => null] : ['key' => $key, 'name' => $names['en'], 'name_ar' => $names['ar']];
        $employees = static fn (array $these): array => self::staff($these)->map(StaffAnswer::employee(...))->values()->all();

        return [
            'key' => $one['key'], 'kind' => self::said('kinds', $one['kind']),
            'role' => $role === null ? null : ['key' => $role->key, 'name' => $role->title['en'], 'name_ar' => $role->title['ar'], 'about' => $role->about['en'], 'about_ar' => $role->about['ar'], 'department' => ['key' => $role->department] + ['name' => TemplateCatalogue::DEPARTMENTS[$role->department]['en'], 'name_ar' => TemplateCatalogue::DEPARTMENTS[$role->department]['ar']]],
            'employees' => $employees($one['deployments']), 'skill' => $one['skill'] === null ? null : $skill($one['skill']),
            'reasons' => array_map(static fn (array $why): array => self::said('reasons', $why['key'], ['count' => $why['count']]) + $why, $one['reasons']),
            'skills' => array_map($skill, $one['skills']), 'lacks' => $one['lacks'],
            'level' => $one['level'], 'risk' => $one['risk'] === null ? null : self::said('risks', $one['risk']),
            'cost' => $one['cost'] + ['said' => __(self::WORDS.'.cost.'.$one['cost']['state'], [], 'en'), 'said_ar' => __(self::WORDS.'.cost.'.$one['cost']['state'], [], 'ar')],
            'instead' => ['here' => $employees($one['instead']['here']), 'shared' => $one['instead']['shared'] === [] ? [] : WorkforceEmployee::query()->whateverTheOffice()->whereKey($one['instead']['shared'])->orderBy('id')->get()->map(StaffAnswer::shared(...))->all()],
        ];
    }

    /** What was put aside, without the counts of then: they may rest on what this reader may not see. @return array<string, mixed> */
    public static function aside(WorkforceStaffingProposal $one, bool $may): array
    {
        $role = TemplateCatalogue::get($one->said['role'] ?? null);

        return [
            'id' => (int) $one->id, 'key' => $one->key, 'kind' => self::said('kinds', $one->said['kind']), 'role' => $role === null ? null : ['key' => $role->key, 'name' => $role->title['en'], 'name_ar' => $role->title['ar']],
            'because' => $one->because, 'by' => StaffAnswer::person($one->answerer), 'at' => $one->answered_at->toIso8601String(), 'may' => $may ? ['take_back'] : [],
        ];
    }

    /** @return array<string, mixed> */
    public function approvers(WorkforceOffice $office, User $reader): array
    {
        $governs = OfficesInReach::holdsFor($reader, Permissions::WORKFORCE_GOVERN, $office);
        $named = $this->approvers->named($office);

        return [
            'fields' => array_map(static fn (string $field): array => self::said('fields', $field) + ['people' => $named->where('field', $field)->map(static fn (WorkforceApprover $one): array => [
                'id' => (int) $one->id, 'person' => StaffAnswer::person($one->person), 'because' => $one->because, 'named_by' => StaffAnswer::person($one->namer), 'named_at' => $one->named_at->toIso8601String(),
                // Somebody who was named and can no longer approve here counts as not named.
                'can' => OfficesInReach::reaches($one->person, $office) && OfficesInReach::holdsFor($one->person, Permissions::WORKFORCE_APPOINT, $office), 'may' => $governs ? ['end'] : [],
            ])->values()->all()], WorkforceApprover::FIELDS),
            'may' => $governs ? ['name'] : [],
        ];
    }

    /** Which departments a template can be of. @return list<array{key: string, name: string, name_ar: string, open: bool, id: int|null}> */
    public static function departments(): array
    {
        $open = WorkforceDepartment::query()->whereNull('archived_at')->pluck('id', 'key')->all();

        return array_map(static fn (string $key): array => ['key' => $key, 'name' => TemplateCatalogue::DEPARTMENTS[$key]['en'], 'name_ar' => TemplateCatalogue::DEPARTMENTS[$key]['ar'], 'open' => isset($open[$key]), 'id' => isset($open[$key]) ? (int) $open[$key] : null], array_keys(TemplateCatalogue::DEPARTMENTS));
    }
}
