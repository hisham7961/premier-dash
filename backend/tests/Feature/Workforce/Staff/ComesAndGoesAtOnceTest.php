<?php

declare(strict_types=1);

namespace Tests\Feature\Workforce\Staff;

use App\Domain\Workforce\Offices\OfficeContext;
use App\Domain\Workforce\Staff\EmployeeDraft;
use App\Domain\Workforce\Staff\StaffDesk;
use App\Models\LegalEntity;
use App\Models\User;
use App\Models\WorkforceDeployment;
use App\Models\WorkforceDeploymentVersion;
use App\Models\WorkforceEmployee;
use App\Models\WorkforceOffice;
use App\Models\WorkforceOfficeMember;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\WorkersOfTheirOwn;
use Tests\TestCase;

/** A shared employee leaves its last office at the moment another office takes it in. */
final class ComesAndGoesAtOnceTest extends TestCase
{
    use WorkersOfTheirOwn;

    #[Test]
    public function a_shared_employee_that_stands_anywhere_is_never_marked_as_gone(): void
    {
        $owner = User::factory()->create(['is_owner' => true]);

        foreach (range(1, 3) as $time) {
            [$deployment, $employee, $other] = app(OfficeContext::class)->upkeep(static fn (): array => self::oneInTheFirstOfTwo($owner, $time));
            // Whoever retires it begins while the other still holds it. Who is first is not promised, and either way holds.
            $said = $this->atOnce(self::class, [['take', (string) $employee, (string) $other, (string) $owner->id], ['retire', (string) $deployment, '0', (string) $owner->id]]);

            $here = DB::table('workforce_deployments')->where('employee_id', $employee)->where('state', '<>', 'retired')->exists();
            $this->assertSame($here, DB::table('workforce_employees')->where('id', $employee)->value('retired_at') === null, (string) json_encode($said));
            $this->assertContains($said[0], [[], ['shared_employee_is_not_there']]);
            $this->assertSame([], $said[1]);
        }
    }

    /** @return list<string> */
    public static function work(string ...$with): array
    {
        return app(OfficeContext::class)->upkeep(static function () use ($with): array {
            $by = User::query()->findOrFail((int) $with[3]);

            if ($with[0] === 'retire') {
                usleep(150_000);

                return app(StaffDesk::class)->move(WorkforceDeployment::query()->findOrFail((int) $with[1]), WorkforceDeployment::RETIRED, $by, 'Invented');
            }

            return DB::transaction(static function () use ($with, $by): array {
                $problems = app(StaffDesk::class)->draft(WorkforceOffice::query()->with('members')->findOrFail((int) $with[2]), new EmployeeDraft(null, WorkforceEmployee::SHARED, shared: (int) $with[1]), $by)[1];
                usleep(600_000);

                return $problems;
            });
        });
    }

    /** @return array{0: int, 1: int, 2: int} the deployment, the employee and the other office */
    private static function oneInTheFirstOfTwo(User $owner, int $time): array
    {
        $offices = array_map(static function (string $name) use ($owner, $time): int {
            $company = LegalEntity::query()->withoutGlobalScopes()->create(['name' => $name.' '.$time, 'country_code' => 'KW', 'kind' => LegalEntity::KIND_PLANNED, 'status' => 'draft', 'created_by' => $owner->id]);
            $office = WorkforceOffice::query()->create(['kind' => 'company', 'legal_entity_id' => $company->id, 'companies_count' => 1, 'state' => 'on']);
            WorkforceOfficeMember::query()->create(['office_id' => $office->id, 'legal_entity_id' => $company->id]);

            return (int) $office->id;
        }, ['Rosalie Trading', 'Marjan Trading']);
        $employee = WorkforceEmployee::query()->create(['kind' => 'shared', 'name_en' => 'Layla', 'name_ar' => 'ليلى', 'title_en' => 'Analyst', 'title_ar' => 'محللة', 'look' => [], 'created_by' => $owner->id]);
        $one = WorkforceDeployment::query()->create(['office_id' => $offices[0], 'employee_id' => $employee->id, 'responsible_user_id' => $owner->id]);
        WorkforceDeploymentVersion::query()->create(['office_id' => $offices[0], 'deployment_id' => $one->id, 'number' => 1, 'terms' => [], 'made_by' => $owner->id]);

        return [(int) $one->id, (int) $employee->id, $offices[1]];
    }
}
