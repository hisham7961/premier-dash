<?php

declare(strict_types=1);

namespace Tests\Feature\Workforce\Office;

use App\Domain\Workforce\Contracts\Seats;
use App\Domain\Workforce\Offices\OfficeContext;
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

/** Four employees begin in one office at the same moment, and each has a desk of its own in one house. */
final class ManyBeginAtOnceTest extends TestCase
{
    use WorkersOfTheirOwn;

    #[Test]
    public function of_four_who_begin_at_once_each_has_a_desk_and_there_is_one_house(): void
    {
        $owner = User::factory()->create(['is_owner' => true]);
        $company = LegalEntity::query()->withoutGlobalScopes()->create(['name' => 'Rosalie Trading', 'country_code' => 'KW', 'kind' => LegalEntity::KIND_PLANNED, 'status' => 'draft', 'created_by' => $owner->id]);
        $ids = app(OfficeContext::class)->upkeep(static function () use ($company, $owner): array {
            $office = WorkforceOffice::query()->create(['kind' => 'company', 'legal_entity_id' => $company->id, 'companies_count' => 1, 'state' => 'on']);
            WorkforceOfficeMember::query()->create(['office_id' => $office->id, 'legal_entity_id' => $company->id]);

            return array_map(static function (int $n) use ($office, $owner): int {
                $employee = WorkforceEmployee::query()->create(['kind' => 'dedicated', 'home_office_id' => $office->id, 'name_en' => 'Layla '.$n, 'name_ar' => 'ليلى '.$n, 'title_en' => 'Analyst', 'title_ar' => 'محللة', 'look' => [], 'created_by' => $owner->id]);
                $one = WorkforceDeployment::query()->create(['office_id' => $office->id, 'employee_id' => $employee->id, 'responsible_user_id' => $owner->id]);
                $version = WorkforceDeploymentVersion::query()->create(['office_id' => $office->id, 'deployment_id' => $one->id, 'number' => 1, 'state' => 'approved', 'terms' => [], 'digest' => str_repeat('a', 64), 'made_by' => $owner->id, 'approved_by' => $owner->id, 'approved_at' => now(), 'effective_at' => now()]);
                $one->forceFill(['state' => 'approved', 'version_id' => $version->id])->save();

                return (int) $one->id;
            }, range(1, 4));
        });

        $said = $this->atOnce(self::class, array_map(static fn (int $id): array => [(string) $id], $ids));

        $this->assertSame([false, false, false, false], array_column($said, 'behind'));
        $this->assertCount(4, array_unique(DB::table('workforce_seats')->whereNull('left_at')->pluck('seat')->all()));
        $this->assertSame(1, DB::table('workforce_layouts')->where('state', 'current')->count());
        $numbers = DB::table('workforce_layouts')->orderBy('number')->pluck('number')->all();
        $this->assertSame(range(1, count($numbers)), $numbers);
        $this->assertSame(4, DB::table('workforce_events')->where('type', 'seat.changed')->count());
    }

    /** @return array{behind: bool} */
    public static function work(string ...$with): array
    {
        return app(OfficeContext::class)->upkeep(static function () use ($with): array {
            $office = DB::transaction(static function () use ($with): WorkforceOffice {
                $one = WorkforceDeployment::query()->findOrFail((int) $with[0]);
                $one->forceFill(['state' => WorkforceDeployment::ACTIVE])->save();
                $office = WorkforceOffice::query()->with('members')->findOrFail($one->office_id);
                app(Seats::class)->settle($office, 'deployment_active');

                return $office;
            });

            // Whoever comes later sees those who were quicker, so at the end nobody is left out.
            return ['behind' => DB::table('workforce_seats')->where('office_id', $office->id)->where('deployment_id', (int) $with[0])->whereNull('left_at')->doesntExist()];
        });
    }
}
