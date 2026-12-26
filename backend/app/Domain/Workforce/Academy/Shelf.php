<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Academy;

use App\Domain\Access\Permissions;
use App\Domain\Workforce\Offices\OfficeContext;
use App\Domain\Workforce\Offices\OfficesInReach;
use App\Domain\Workforce\Offices\OfficeTrail;
use App\Domain\Workforce\Staff\TemplateCatalogue;
use App\Models\User;
use App\Models\WorkforceDepartment;
use App\Models\WorkforceDeployment;
use App\Models\WorkforceOffice;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * How everything the academy keeps is written: by somebody who may, on the state they saw, one after the other, with a
 * line on the trail. What is meant for a role, a department or one employee is looked up in the same office.
 */
final readonly class Shelf
{
    public function __construct(private OfficeContext $offices, private OfficeTrail $trail, private TemplateCatalogue $templates) {}

    public function may(User $by, WorkforceOffice $office, string $right = Permissions::WORKFORCE_TRAIN): bool
    {
        return OfficesInReach::holdsFor($by, $right, $office);
    }

    /**
     * Whoever wrote what employees are taught by or tested on does not say yes to it themselves. Only the owner may, who
     * answers for everything there, and then it is said that one person did both.
     */
    public static function waitsForAnother(Model $one, User $by): bool
    {
        return (int) $one->getAttribute('made_by') === (int) $by->id && ! $by->actsAsOwner();
    }

    /**
     * @template T of Model
     *
     * @param  Closure(): T  $make
     * @return T
     */
    public function make(WorkforceOffice $office, User $by, string $act, Closure $make): Model
    {
        return DB::transaction(function () use ($office, $by, $act, $make): Model {
            $one = $make();
            $this->trail->write($act, $office, $one, $by, ['number' => (int) $one->getKey()]);

            return $one->refresh();
        });
    }

    /**
     * @template T of Model
     *
     * @param  T  $one
     * @param  int|null  $seen  the state somebody looked at when they decided; null for what follows from another act
     * @param  Closure(T): list<string>  $do  changes the row it is given, or says why not
     * @return list<string>
     */
    public function change(Model $one, ?int $seen, User $by, string $act, Closure $do, string $right = Permissions::WORKFORCE_TRAIN): array
    {
        $office = $this->offices->office() ?? WorkforceOffice::query()->findOrFail($one->getAttribute('office_id'));

        if (! $this->may($by, $office, $right)) {
            return ['not_permitted'];
        }

        try {
            DB::transaction(function () use ($one, $seen, $by, $act, $do, $office): void {
                $row = $one->newQuery()->lockForUpdate()->findOrFail($one->getKey());
                $was = $row->getAttribute('state');
                $problems = $seen !== null && $row->getAttribute('lock_version') !== $seen ? ['changed_meanwhile'] : $do($row);
                $problems === [] || throw new NotWritten($problems);

                $row->setAttribute('lock_version', $row->getAttribute('lock_version') + 1);
                $row->save();
                $this->trail->write($act, $office, $row, $by, ['number' => (int) $row->getKey(), 'from' => $was, 'to' => $row->getAttribute('state')]);
                $one->setRawAttributes($row->refresh()->getAttributes(), true);
            });
        } catch (NotWritten $why) {
            return $why->problems;
        }

        return [];
    }

    /**
     * Whom something is meant for: one employee, a role, a department, or everybody here where none is said.
     *
     * @param  array<string, mixed>  $says
     * @return array{0: array{department_id: int|null, role: string|null, deployment_id: int|null}, 1: list<string>}
     */
    public function whose(array $says): array
    {
        [$department, $role, $employee] = [$says['department_id'] ?? null, $says['role'] ?? null, $says['deployment_id'] ?? null];

        return [
            ['department_id' => $department === null ? null : (int) $department, 'role' => $role, 'deployment_id' => $employee === null ? null : (int) $employee],
            array_keys(array_filter([
                'for_one_of_them' => count(array_filter([$department, $role, $employee], static fn (mixed $one): bool => $one !== null)) > 1,
                'department_not_here' => $department !== null && ! WorkforceDepartment::query()->whereKey($department)->whereNull('archived_at')->exists(),
                'role_not_known' => $role !== null && $this->templates->get((string) $role) === null,
                'employee_not_here' => $employee !== null && ! WorkforceDeployment::query()->whereKey($employee)->where('state', '!=', WorkforceDeployment::RETIRED)->exists(),
            ])),
        ];
    }
}
