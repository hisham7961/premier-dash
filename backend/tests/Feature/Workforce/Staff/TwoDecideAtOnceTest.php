<?php

declare(strict_types=1);

namespace Tests\Feature\Workforce\Staff;

use App\Domain\Workforce\Offices\OfficeContext;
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

/** Four people who read the same thing suspend one employee at the same moment: one of them did, and three are told. */
final class TwoDecideAtOnceTest extends TestCase
{
    use WorkersOfTheirOwn;

    #[Test]
    public function of_several_who_decide_at_once_one_is_first_and_the_others_look_again(): void
    {
        $owner = User::factory()->create(['is_owner' => true]);
        $company = LegalEntity::query()->withoutGlobalScopes()->create(['name' => 'Rosalie Trading', 'country_code' => 'KW', 'kind' => LegalEntity::KIND_PLANNED, 'status' => 'draft', 'created_by' => $owner->id]);
        $id = app(OfficeContext::class)->upkeep(static function () use ($company, $owner): int {
            $office = WorkforceOffice::query()->create(['kind' => 'company', 'legal_entity_id' => $company->id, 'companies_count' => 1, 'state' => 'on']);
            WorkforceOfficeMember::query()->create(['office_id' => $office->id, 'legal_entity_id' => $company->id]);
            $employee = WorkforceEmployee::query()->create(['kind' => 'dedicated', 'home_office_id' => $office->id, 'name_en' => 'Layla', 'name_ar' => 'ليلى', 'title_en' => 'Analyst', 'title_ar' => 'محللة', 'look' => [], 'created_by' => $owner->id]);
            $one = WorkforceDeployment::query()->create(['office_id' => $office->id, 'employee_id' => $employee->id, 'responsible_user_id' => $owner->id]);
            $version = WorkforceDeploymentVersion::query()->create(['office_id' => $office->id, 'deployment_id' => $one->id, 'number' => 1, 'state' => 'approved', 'terms' => [], 'digest' => str_repeat('a', 64), 'made_by' => $owner->id, 'approved_by' => $owner->id, 'approved_at' => now(), 'effective_at' => now()]);
            $one->forceFill(['state' => 'active', 'version_id' => $version->id])->save();

            return (int) $one->id;
        });

        $said = $this->atOnce(self::class, array_fill(0, 4, [(string) $id, (string) $owner->id]));
        $answers = array_count_values(array_map(static fn (array $one): string => $one['problems'][0] ?? 'done', $said));
        ksort($answers);

        $this->assertSame(['changed_meanwhile' => 3, 'done' => 1], $answers);
        // Told once each: that it is suspended, and which desk it keeps.
        $this->assertEquals(['deployment.stage' => 1, 'seat.changed' => 1], DB::table('workforce_events')->where('deployment_id', $id)->groupBy('type')->selectRaw('type, count(*) as told')->pluck('told', 'type')->all());
    }

    /** @return array{problems: list<string>} */
    public static function work(string ...$with): array
    {
        return app(OfficeContext::class)->upkeep(static function () use ($with): array {
            $one = WorkforceDeployment::query()->findOrFail((int) $with[0]);
            // What each of them saw is the employee at work, as it was before any of them decided.
            $one->setAttribute('lock_version', 1);

            return ['problems' => app(StaffDesk::class)->move($one, WorkforceDeployment::SUSPENDED, User::query()->findOrFail((int) $with[1]), 'Invented')];
        });
    }
}
