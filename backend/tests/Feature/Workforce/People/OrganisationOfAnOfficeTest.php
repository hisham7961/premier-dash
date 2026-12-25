<?php

declare(strict_types=1);

namespace Tests\Feature\Workforce\People;

use App\Domain\Access\Permissions as P;
use App\Domain\Workforce\Offices\OfficeClock;
use App\Models\User;
use App\Models\WorkforceDepartment;
use App\Models\WorkforceDeployment as D;
use App\Models\WorkforceOffice;
use App\Models\WorkforcePerson;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\WorkforceWorld;
use Tests\TestCase;

/** Who works for whom in an office, told as it is: named lines, lines by the department, and places nobody has. */
class OrganisationOfAnOfficeTest extends TestCase
{
    use RefreshDatabase;
    use WorkforceWorld;

    protected function setUp(): void
    {
        parent::setUp();

        $this->openTheOffices([P::WORKFORCE_STAFF]);
    }

    #[Test]
    public function an_office_without_departments_has_its_owner_at_the_top_and_everybody_under_them(): void
    {
        $one = $this->employ($this->oursOffice);
        $tree = $this->tree();

        $this->assertSame([], $tree['departments']);
        $this->assertSame([null, 'to_the_top', 'ai'], [$tree['nodes']['d'.$one->id]['under'], $tree['nodes']['d'.$one->id]['line'], $tree['nodes']['d'.$one->id]['being']]);
        $this->assertSame([true, 'human'], [$tree['nodes']['u'.$this->owner->id]['is_an_owner'], $tree['nodes']['u'.$this->owner->id]['being']]);
        $this->assertSame([['nobody_reviews', 'd'.$one->id]], array_map(static fn (array $empty): array => [$empty['what'], $empty['who']['id']], $tree['empty']));
        $this->assertSame(0, $tree['former']['total']);
    }

    #[Test]
    public function the_line_to_a_manager_and_to_a_reviewer_are_two_and_whoever_has_no_manager_follows_the_department(): void
    {
        $finance = $this->department('finance');
        $tax = $this->department('tax', ['parent_id' => $finance->id]);
        $chief = $this->employ($this->oursOffice, as: ['name_en' => 'Chief', 'name_ar' => 'مديرة']);
        $clerk = $this->employ($this->oursOffice, as: ['name_en' => 'Clerk', 'name_ar' => 'كاتب']);
        $helper = $this->employ($this->oursOffice, as: ['name_en' => 'Helper', 'name_ar' => 'مساعد']);
        $this->pastTheDoors(function () use ($finance, $tax, $chief, $clerk, $helper): void {
            $chief->update(['department_id' => $finance->id]);
            $clerk->update(['department_id' => $finance->id, 'manager_user_id' => $this->insider->id, 'reviewer_deployment_id' => $chief->id]);
            $helper->update(['department_id' => $tax->id]);
            $finance->update(['lead_deployment_id' => $chief->id, 'manager_user_id' => $this->insider->id]);
        });
        $tree = $this->tree();
        $line = static fn (D $one): array => [$tree['nodes']['d'.$one->id]['under'], $tree['nodes']['d'.$one->id]['line'], $tree['nodes']['d'.$one->id]['reviewer']];

        $this->assertSame(['u'.$this->insider->id, 'named', 'd'.$chief->id], $line($clerk));
        // The lead stands under the person who manages the department, and a department without a lead under the one above it.
        $this->assertSame(['u'.$this->insider->id, 'by_the_department', null], $line($chief));
        $this->assertSame(['d'.$chief->id, 'by_the_department', null], $line($helper));
        $this->assertContains(['nobody_leads', 'Tax'], array_map(static fn (array $one): array => [$one['what'], $one['department']['name'] ?? null], $tree['empty']));
        $this->assertNotContains(['nobody_leads', 'Finance'], array_map(static fn (array $one): array => [$one['what'], $one['department']['name'] ?? null], $tree['empty']));
    }

    #[Test]
    public function a_line_that_nobody_drew_never_goes_round_in_a_circle(): void
    {
        $finance = $this->department('finance');
        [$lead, $other] = [$this->employ($this->oursOffice, as: ['name_en' => 'Lead', 'name_ar' => 'قائد']), $this->employ($this->oursOffice, as: ['name_en' => 'Other', 'name_ar' => 'آخر'])];
        $this->pastTheDoors(static function () use ($finance, $lead, $other): void {
            $lead->update(['department_id' => $finance->id, 'manager_deployment_id' => $other->id]);
            $other->update(['department_id' => $finance->id]);
            $finance->update(['lead_deployment_id' => $lead->id]);
        });
        $nodes = $this->tree()['nodes'];

        $this->assertSame(['d'.$other->id, null, 'to_the_top'], [$nodes['d'.$lead->id]['under'], $nodes['d'.$other->id]['under'], $nodes['d'.$other->id]['line']]);
    }

    #[Test]
    public function a_manager_who_left_is_told_as_gone_and_their_place_as_one_to_fill(): void
    {
        $gone = $this->userWith([P::STRATEGY_VIEW, P::WORKFORCE_VIEW], [$this->books['ours']->id]);
        $one = $this->employ($this->oursOffice);
        $other = $this->employ($this->oursOffice, as: ['name_en' => 'Other', 'name_ar' => 'آخر']);
        $this->pastTheDoors(function () use ($one, $other, $gone): void {
            $one->update(['manager_user_id' => $gone->id, 'reviewer_user_id' => $this->insider->id]);
            $other->update(['reviewer_user_id' => $gone->id]);
            WorkforcePerson::query()->create(['office_id' => $this->oursOffice->id, 'user_id' => $gone->id, 'part' => 'manager', 'title_en' => 'Head of accounts', 'title_ar' => 'رئيس الحسابات']);
        });
        $this->assertTrue($this->tree()['nodes']['u'.$gone->id]['reaches_the_office']);
        $this->assertSame([], $this->tree()['empty']);

        DB::table('user_company_access')->where('user_id', $gone->id)->delete();
        $tree = $this->tree();

        $this->assertFalse($tree['nodes']['u'.$gone->id]['reaches_the_office']);
        $this->assertSame('u'.$gone->id, $tree['nodes']['d'.$one->id]['under']);
        $this->assertSame(['manager_is_gone', 'reviewer_is_gone'], array_column($tree['empty'], 'what'));

        // After their last day they are among those who were here, and the place that names them still says so.
        $this->pastTheDoors(static fn () => WorkforcePerson::query()->where('user_id', $gone->id)->update(['until_on' => '2020-01-31']));
        $tree = $this->tree();
        $this->assertSame([1, 'Head of accounts', '2020-01-31'], [$tree['former']['total'], $tree['former']['people'][0]['title'], $tree['former']['people'][0]['until_on']]);
    }

    #[Test]
    public function the_last_day_of_whoever_retired_is_told_by_the_clock_of_the_office(): void
    {
        $one = $this->employ($this->oursOffice);
        // Half past ten in the evening in UTC is the next day where this company is.
        $this->travelTo(CarbonImmutable::parse('2027-03-10 22:30:00', 'UTC'));
        $this->assertSame('2027-03-11', app(OfficeClock::class)->today($this->oursOffice)->toDateString());
        $this->pastTheDoors(static fn () => $one->update(['state' => 'retired', 'state_at' => now(), 'state_reason' => 'Another role']));

        $this->assertSame('2027-03-11', $this->tree()['former']['employees'][0]['until_on']);
    }

    #[Test]
    public function sixty_employees_cost_no_more_questions_than_two(): void
    {
        $finance = $this->department('finance');
        $some = fn (int $from, int $to) => array_map(fn (int $i) => $this->pastTheDoors(fn () => $this->employ($this->oursOffice, as: ['name_en' => 'N'.$i, 'name_ar' => 'ن'.$i])->update(['department_id' => $finance->id, 'manager_user_id' => $this->insider->id])), range($from, $to));
        $asked = function (): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->tree();
            DB::disableQueryLog();

            return count(DB::getQueryLog());
        };
        $some(1, 2);
        $asked();
        $few = $asked();
        $some(3, 60);

        $this->assertSame($few, $asked());
        $this->assertCount(60, array_filter($this->tree()['nodes'], static fn (array $one): bool => $one['being'] === 'ai'));
    }

    #[Test]
    public function the_tree_tells_of_its_own_office_alone_and_is_closed_to_whoever_the_office_is_closed_to(): void
    {
        $theirs = $this->employ($this->theirsOffice);
        $this->assertArrayNotHasKey('d'.$theirs->id, $this->tree()['nodes']);
        $at = "/api/v1/workforce/offices/{$this->oursOffice->id}/organisation";

        $this->callAs($this->stranger, 'GET', $at)->assertNotFound();
        $this->callAs($this->userWith([P::STRATEGY_VIEW], [$this->books['ours']->id]), 'GET', $at)->assertForbidden();
    }

    /** @return array<string, mixed> */
    private function tree(?User $reader = null, ?WorkforceOffice $office = null): array
    {
        $told = $this->callAs($reader ?? $this->insider, 'GET', '/api/v1/workforce/offices/'.($office ?? $this->oursOffice)->id.'/organisation')->assertOk()->json('data');

        return [...$told, 'nodes' => array_column($told['nodes'], null, 'id')];
    }

    /** @param  array<string, mixed>  $as */
    private function department(string $key, array $as = []): WorkforceDepartment
    {
        return $this->pastTheDoors(fn (): WorkforceDepartment => WorkforceDepartment::query()->create($as + ['office_id' => $this->oursOffice->id, 'key' => $key, 'name_en' => ucfirst($key), 'name_ar' => 'قسم '.$key, 'position' => 1])->refresh());
    }
}
