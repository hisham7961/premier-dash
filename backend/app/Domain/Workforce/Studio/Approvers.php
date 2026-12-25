<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Studio;

use App\Domain\Access\Permissions;
use App\Domain\Workforce\Contracts\SkillCatalogue;
use App\Domain\Workforce\Offices\OfficesInReach;
use App\Domain\Workforce\Offices\OfficeTrail;
use App\Domain\Workforce\Staff\TemplateCatalogue;
use App\Models\User;
use App\Models\WorkforceApprover as A;
use App\Models\WorkforceDepartment;
use App\Models\WorkforceDeploymentVersion;
use App\Models\WorkforceOffice;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Who approves an employee whose mistakes weigh most: one of law and tax, of audit, or of finance that others rest on.
 * It is whoever the office named for that field, and while nobody is named, or none of them can come to the office any
 * more, whoever governs it. The field follows from what the employee is and holds, so that another name for a role is
 * no way past.
 */
final readonly class Approvers
{
    public const NOT_NAMED = 'approved_by_who_was_named_for_it';

    public const NOT_GOVERNING = 'approved_by_who_governs_or_is_named';

    private const MOST = 10;

    public function __construct(private SkillCatalogue $skills, private OfficeTrail $trail) {}

    /** The field of an employee, or null where whoever appoints is enough. */
    public function fieldOf(WorkforceDeploymentVersion $version): ?string
    {
        $row = $version->deployment;
        $role = TemplateCatalogue::get($row?->employee?->template_key);
        $department = $row?->department_id === null ? null : WorkforceDepartment::query()->whereKey($row->department_id)->value('key');

        return $this->fieldFor($role?->risk === 'sensitive', $role?->department, $department, $version->terms);
    }

    /** @param  array<string, mixed>  $terms */
    public function fieldFor(bool $isSensitive, ?string $ofTheRole, ?string $department, array $terms): ?string
    {
        // What a qualified person has to look at is about what is owed under the law.
        $isOfTheLaw = array_any($terms['skills'] ?? [], fn (array $one): bool => $this->skills->get((string) $one['key'])?->definition()->review === 'qualified');

        return match (true) {
            $isOfTheLaw, in_array('law', [$ofTheRole, $department], true) => A::LAW,
            in_array('audit', [$ofTheRole, $department], true) => A::AUDIT,
            $isSensitive => A::FINANCE,
            default => null,
        };
    }

    /** What keeps this person from approving it for its field, beside everything else. */
    public function whyNot(WorkforceDeploymentVersion $version, WorkforceOffice $office, User $by): ?string
    {
        $field = $this->fieldOf($version);
        $named = $field === null ? [] : $this->whoCan($office, $field);

        return match (true) {
            $field === null, in_array((int) $by->id, $named, true) => null,
            $named !== [] => self::NOT_NAMED,
            default => OfficesInReach::holdsFor($by, Permissions::WORKFORCE_GOVERN, $office) ? null : self::NOT_GOVERNING,
        };
    }

    /** @return Collection<int, A> */
    public function named(WorkforceOffice $office): Collection
    {
        return A::query()->where('office_id', $office->id)->whereNull('ended_at')->with(['person', 'namer'])->orderBy('id')->get();
    }

    /** @return array{0: A|null, 1: list<string>} */
    public function name(WorkforceOffice $office, string $field, int $person, string $because, User $by): array
    {
        return DB::transaction(function () use ($office, $field, $person, $because, $by): array {
            WorkforceOffice::query()->whateverTheOffice()->whereKey($office->id)->lockForUpdate()->first();
            $who = OfficesInReach::person($person, (int) $office->id);
            $now = A::query()->where(['office_id' => $office->id, 'field' => $field])->whereNull('ended_at')->get();
            $problems = array_keys(array_filter([
                'not_permitted' => ! OfficesInReach::holdsFor($by, Permissions::WORKFORCE_GOVERN, $office),
                'field_not_known' => ! in_array($field, A::FIELDS, true),
                'say_why' => trim($because) === '',
                'person_is_not_here' => $who === null,
                'may_not_appoint' => $who !== null && ! OfficesInReach::holdsFor($who, Permissions::WORKFORCE_APPOINT, $office),
                'is_named_already' => $now->contains('user_id', $person),
                'enough_are_named' => $now->count() >= self::MOST,
            ]));

            if ($problems !== []) {
                return [null, $problems];
            }

            $row = A::query()->create(['office_id' => $office->id, 'field' => $field, 'user_id' => $person, 'because' => trim($because), 'named_by' => $by->id, 'named_at' => now()]);
            $this->trail->write('workforce.approver.named', $office, $row, $by, ['field' => $field, 'person' => $person]);

            return [$row, []];
        });
    }

    /** @return list<string> */
    public function end(WorkforceOffice $office, A $approver, User $by): array
    {
        return DB::transaction(function () use ($office, $approver, $by): array {
            $row = A::query()->lockForUpdate()->findOrFail($approver->id);
            $problems = array_keys(array_filter([
                'not_permitted' => ! OfficesInReach::holdsFor($by, Permissions::WORKFORCE_GOVERN, $office),
                'is_not_named_any_more' => $row->ended_at !== null,
            ]));

            if ($problems === []) {
                $row->fill(['ended_by' => $by->id, 'ended_at' => now()])->save();
                $this->trail->write('workforce.approver.ended', $office, $row, $by, ['field' => $row->field, 'person' => $row->user_id]);
            }

            return $problems;
        });
    }

    /** @return list<int> those who were named and can still approve here */
    private function whoCan(WorkforceOffice $office, string $field): array
    {
        return A::query()->where(['office_id' => $office->id, 'field' => $field])->whereNull('ended_at')->pluck('user_id')->map(intval(...))
            ->filter(static fn (int $one): bool => ($who = OfficesInReach::person($one, (int) $office->id)) !== null && OfficesInReach::holdsFor($who, Permissions::WORKFORCE_APPOINT, $office))->values()->all();
    }
}
