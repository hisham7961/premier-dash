<?php

declare(strict_types=1);

namespace Tests\Feature\Workforce\Offices;

use App\Domain\Access\AuthorityCeiling;
use App\Domain\Access\CompanyContext;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\Permissions as P;
use App\Domain\Workforce\ActingFor;
use App\Domain\Workforce\Offices\OfficeContext;
use App\Domain\Workforce\Offices\OfficeIsClosed;
use App\Domain\Workforce\Offices\OfficesInReach;
use App\Models\Task;
use App\Models\User;
use App\Models\WorkforceDepartment;
use App\Models\WorkforceDeployment;
use App\Models\WorkforceDeploymentVersion;
use App\Models\WorkforceEmployee;
use App\Models\WorkforceOffice;
use App\Models\WorkforceOfficeMember;
use App\Models\WorkforceOrder;
use App\Models\WorkforcePerson;
use Closure;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use LogicException;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\WorkforceWorld;
use Tests\TestCase;

/** Nothing of one office is there in another, in a request, in a job and in the database itself. */
final class OfficeIsolationTest extends TestCase
{
    use RefreshDatabase;
    use WorkforceWorld;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheOffices();
    }

    #[Test]
    public function with_no_office_in_scope_there_is_no_record_of_any(): void
    {
        $this->order($this->oursOffice, $this->employ($this->oursOffice));

        foreach ([WorkforceOffice::class, WorkforceOfficeMember::class, WorkforceEmployee::class, WorkforceDeployment::class, WorkforceDeploymentVersion::class, WorkforceOrder::class] as $model) {
            $this->assertSame(0, $model::query()->count(), $model);
            $this->assertGreaterThan(0, $this->pastTheDoors(static fn (): int => $model::query()->count()), $model);
        }
    }

    #[Test]
    public function an_employee_of_the_same_name_and_look_is_somebody_else_in_the_office_of_another_owner(): void
    {
        $ours = $this->employ($this->oursOffice);
        $theirs = $this->employ($this->theirsOffice);

        $this->assertSame([$ours->employee_id], $this->inOffice($this->oursOffice, $this->insider, static fn (): array => WorkforceEmployee::query()->pluck('id')->all()));
        $this->assertSame([$theirs->employee_id], $this->inOffice($this->theirsOffice, $this->stranger, static fn (): array => WorkforceEmployee::query()->pluck('id')->all()));
    }

    #[Test]
    public function a_shared_employee_shows_in_one_office_nothing_of_another(): void
    {
        $here = $this->employ($this->oursOffice, as: ['kind' => WorkforceEmployee::SHARED]);
        $shared = $this->pastTheDoors(static fn (): WorkforceEmployee => WorkforceEmployee::query()->findOrFail($here->employee_id));
        $there = $this->employ($this->twoBooksOffice, employee: $shared);
        $this->order($this->twoBooksOffice, $there);

        $seen = $this->inOffice($this->oursOffice, $this->insider, static fn (): array => WorkforceEmployee::query()->with('deployments.orders', 'deployments.versions')->sole()->toArray());

        $this->assertSame([$here->id], array_column($seen['deployments'], 'id'));
        $this->assertSame([], $seen['deployments'][0]['orders']);
        $this->assertCount(1, $seen['deployments'][0]['versions']);
        // In an office it was never sent to there is no such person.
        $this->assertSame(0, $this->inOffice($this->ownBooksOffice, $this->insider, static fn (): int => WorkforceEmployee::query()->count()));
    }

    #[Test]
    public function an_employee_of_one_office_is_not_deployed_in_another_and_a_deployment_does_not_move(): void
    {
        $one = $this->employ($this->oursOffice);
        $employee = $this->pastTheDoors(static fn (): WorkforceEmployee => WorkforceEmployee::query()->findOrFail($one->employee_id));

        $this->refused(fn () => $this->employ($this->theirsOffice, employee: $employee), 'only a shared employee');
        $this->refused(fn () => $this->employ($this->oursOffice, employee: $employee), 'workforce_deployments_once_in_an_office');
        $this->refused(fn () => DB::table('workforce_deployments')->where('id', $one->id)->update(['office_id' => $this->theirsOffice->id]), 'only a shared employee');
        $this->refused(fn () => DB::table('workforce_employees')->where('id', $employee->id)->update(['home_office_id' => $this->theirsOffice->id]), 'stays whose it was made for');
    }

    #[Test]
    public function the_database_ties_no_record_to_one_of_another_office(): void
    {
        $ours = $this->employ($this->oursOffice);
        $theirs = $this->employ($this->theirsOffice);
        $order = $this->order($this->oursOffice, $ours);
        $foreign = $this->order($this->theirsOffice, $theirs, by: $this->stranger);
        $department = $this->pastTheDoors(fn (): WorkforceDepartment => WorkforceDepartment::query()->create(['office_id' => $this->theirsOffice->id, 'key' => 'finance', 'name_en' => 'Finance', 'name_ar' => 'المالية']));

        foreach ([
            ['workforce_orders', $order->id, ['deployment_id' => $theirs->id, 'version_id' => null]],
            ['workforce_orders', $order->id, ['parent_id' => $foreign->id, 'depth' => 1]],
            ['workforce_deployments', $ours->id, ['manager_deployment_id' => $theirs->id]],
            ['workforce_deployments', $ours->id, ['department_id' => $department->id]],
            ['workforce_deployments', $ours->id, ['version_id' => $theirs->version_id]],
            ['tasks', $order->task_id, ['assigned_to' => null, 'assigned_deployment_id' => $theirs->id]],
        ] as [$table, $id, $change]) {
            $this->refused(static fn () => DB::table($table)->where('id', $id)->update($change), 'foreign key');
        }

        $this->refused(fn () => DB::table('workforce_order_needs')->insert(['office_id' => $this->oursOffice->id, 'order_id' => $order->id, 'needs_order_id' => $foreign->id, 'created_at' => now(), 'updated_at' => now()]), 'foreign key');
    }

    #[Test]
    public function a_job_enters_on_the_authority_its_person_has_at_that_moment_and_leaves_as_it_came(): void
    {
        $this->employ($this->oursOffice);
        $work = fn (): mixed => $this->inOffice($this->oursOffice, $this->half, static fn (): array => [
            app(OfficeContext::class)->ids(), app(LegalEntityContext::class)->ids(), app(CompanyContext::class)->ids(), WorkforceDeployment::query()->count(),
        ]);

        $this->assertSame([[$this->oursOffice->id], [$this->ours->id], [$this->books['ours']->id], 1], $work());
        $this->assertSame([], app(OfficeContext::class)->ids());
        $this->assertNull(app(OfficeContext::class)->reader());

        // Their company was taken from them while the job waited.
        DB::table('user_company_access')->where('user_id', $this->half->id)->where('company_id', $this->books['ours']->id)->delete();
        $this->closed(OfficesInReach::NOT_THERE, $work);

        // And an account that was closed is nobody's authority.
        $this->insider->forceFill(['is_active' => false])->save();
        $this->closed(OfficesInReach::NOT_THERE, fn () => $this->inOffice($this->twoBooksOffice, $this->insider, static fn (): bool => true));
    }

    #[Test]
    public function what_was_in_scope_comes_back_also_after_a_fault(): void
    {
        $this->inOffice($this->oursOffice, $this->insider, function (): void {
            try {
                $this->inOffice($this->twoBooksOffice, $this->insider, static fn () => throw new LogicException('Invented'));
            } catch (LogicException) {
            }

            $this->assertSame([(int) $this->oursOffice->id], app(OfficeContext::class)->ids());
            $this->assertSame([(int) $this->ours->id], app(LegalEntityContext::class)->ids());
            $this->closed(OfficesInReach::NOT_THERE, fn () => $this->inOffice($this->theirsOffice, $this->insider, static fn (): bool => true));
        });
    }

    #[Test]
    public function a_sweep_over_one_office_finds_that_one_and_has_nobody_behind_it(): void
    {
        $ours = $this->employ($this->oursOffice);
        $this->employ($this->theirsOffice);

        app(OfficeContext::class)->upkeep(function () use ($ours): void {
            $this->assertSame([$ours->id], WorkforceDeployment::query()->pluck('id')->all());
            $this->assertNull(app(OfficeContext::class)->reader());
            $this->assertFalse(app(OfficeContext::class)->isUpkeepOfAll());
        }, $this->oursOffice);
    }

    #[Test]
    public function work_that_rests_on_more_than_the_door_is_there_for_whoever_holds_that_for_every_company_of_the_office(): void
    {
        $this->order($this->groupOffice, order: ['needs' => [P::FINANCE_VIEW_PROFIT]]);
        $open = $this->order($this->groupOffice);
        $seen = fn (User $by): array => $this->inOffice($this->groupOffice, $by, static fn (): array => WorkforceOrder::query()->orderBy('id')->pluck('id')->all());
        $held = [$this->books['ours']->id, $this->books['gulf']->id, $this->books['riyadh']->id];

        $this->assertSame([$open->id], $seen($this->insider));
        $this->assertCount(2, $seen($this->owner));
        $this->assertCount(2, $seen($this->userWith([P::WORKFORCE_VIEW, P::WORKFORCE_VIEW_GROUP, P::REPORTS_VIEW_COMBINED, P::FINANCE_VIEW, P::FINANCE_VIEW_PROFIT], $held)));

        // Held for one of its companies only.
        $some = $this->userWith([P::WORKFORCE_VIEW, P::WORKFORCE_VIEW_GROUP, P::REPORTS_VIEW_COMBINED, P::FINANCE_VIEW], $held);
        DB::table('user_company_permissions')->insert(['user_id' => $some->id, 'company_id' => $this->books['ours']->id, 'permission_id' => DB::table('permissions')->where('key', P::FINANCE_VIEW_PROFIT)->value('id'),
            'purpose' => 'Invented', 'starts_at' => now()->subDay(), 'granted_by' => $this->owner->id, 'created_at' => now(), 'updated_at' => now()]);
        $this->assertSame([$open->id], $seen($some->refresh()));

        $this->expectException(LogicException::class);
        $this->order($this->oursOffice, order: ['needs' => ['finance.view_everything']]);
    }

    #[Test]
    public function what_an_employee_may_at_most_know_holds_for_the_owner_it_works_for_and_for_work_with_nobody_behind_it(): void
    {
        $profit = $this->order($this->groupOffice, order: ['needs' => [P::FINANCE_VIEW_PROFIT]]);
        $open = $this->order($this->groupOffice);
        $read = static fn (): array => WorkforceOrder::query()->orderBy('id')->pluck('id')->all();
        $under = static fn (array $ceiling): Closure => static fn (): array => app(AuthorityCeiling::class)->within([P::WORKFORCE_VIEW, P::WORKFORCE_VIEW_GROUP, P::REPORTS_VIEW_COMBINED, ...$ceiling], $read);

        foreach ([fn (Closure $work): array => $this->inOffice($this->groupOffice, $this->owner, $work), fn (Closure $work): array => app(OfficeContext::class)->upkeep($work, $this->groupOffice)] as $inside) {
            $this->assertSame([$open->id], $inside($under([])));
            $this->assertSame([$profit->id, $open->id], $inside($under([P::FINANCE_VIEW, P::FINANCE_VIEW_PROFIT])));
            $this->assertSame([$profit->id, $open->id], $inside($read));
        }
    }

    #[Test]
    public function an_employee_acts_in_the_office_of_its_group_as_the_person_behind_it_stands_and_sees_no_group_from_another_office(): void
    {
        // Its terms name what it does. That its office is of a group is said nowhere in them.
        $under = static fn (array $ceiling, Closure $work): Closure => static fn (): mixed => app(AuthorityCeiling::class)->within($ceiling, $work);
        $why = fn (): ?string => OfficesInReach::whyNot($this->owner, (int) $this->groupOffice->id);

        $this->assertNull($this->inOffice($this->groupOffice, $this->owner, $under([P::WORKFORCE_VIEW], $why)));
        $this->assertSame(OfficesInReach::NOT_PERMITTED, $this->inOffice($this->groupOffice, $this->owner, $under([P::FINANCE_VIEW], $why)));
        $this->assertSame(OfficesInReach::NOT_PERMITTED, $this->inOffice($this->oursOffice, $this->owner, $under([P::WORKFORCE_VIEW], $why)));

        // Somebody else is asked of their own rights: whoever holds one company alone is nobody there.
        $this->assertNotNull($this->inOffice($this->groupOffice, $this->owner, $under([P::WORKFORCE_VIEW], fn (): ?string => OfficesInReach::whyNot($this->stranger, (int) $this->groupOffice->id))));
    }

    #[Test]
    public function work_of_a_group_is_on_the_board_for_whoever_its_office_is_open_to(): void
    {
        $task = (int) $this->order($this->groupOffice)->task_id;
        $board = fn (User $by): bool => $this->readingAs($by, static fn (): bool => Task::query()->whereKey($task)->exists());

        $this->assertTrue($board($this->insider));
        $this->assertFalse($board($this->half));
        $this->assertFalse($board($this->stranger));
        $this->assertFalse($board($this->adviser));

        $this->turnTheWorkforce(false);
        $this->assertFalse($board($this->insider));
    }

    #[Test]
    public function who_is_named_for_an_office_is_somebody_who_reaches_it(): void
    {
        $this->assertTrue(OfficesInReach::person($this->insider->id, (int) $this->groupOffice->id)?->is($this->insider));

        foreach ([$this->half, $this->stranger, $this->adviser] as $other) {
            $this->assertNull(OfficesInReach::person($other->id, (int) $this->groupOffice->id));
        }

        $this->assertNull(OfficesInReach::person(null, (int) $this->groupOffice->id));
    }

    #[Test]
    public function nobody_acts_in_one_office_with_a_record_of_another_or_for_somebody_the_work_does_not_name(): void
    {
        $ours = $this->employ($this->oursOffice);
        $order = $this->order($this->oursOffice, $ours);
        $acting = ActingFor::employee($ours, $this->insider, $this->oursOffice, [P::FINANCE_VIEW, P::FINANCE_VIEW], $order);

        $this->assertSame([[P::FINANCE_VIEW], 'employee', $ours->id], [$acting->ceiling, $acting->actor()->kind, $acting->actor()->id]);
        $this->assertNull(ActingFor::person($this->insider, $this->oursOffice)->ceiling);

        foreach ([
            fn () => ActingFor::employee($ours, $this->insider, $this->twoBooksOffice, []),
            fn () => ActingFor::employee($ours, $this->owner, $this->oursOffice, [], $order),
            fn () => ActingFor::person($this->insider, $this->twoBooksOffice, $order),
        ] as $wrong) {
            try {
                $wrong();
                $this->fail('It was let.');
            } catch (LogicException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    #[Test]
    public function a_colleague_is_in_the_office_they_were_named_in_and_that_opens_nothing(): void
    {
        $this->pastTheDoors(fn () => WorkforcePerson::query()->create(['office_id' => $this->theirsOffice->id, 'user_id' => $this->insider->id, 'part' => 'manager']));

        $this->assertSame(OfficesInReach::NOT_THERE, OfficesInReach::whyNot($this->insider, (int) $this->theirsOffice->id));
        $this->assertSame(0, $this->inOffice($this->oursOffice, $this->insider, static fn (): int => WorkforcePerson::query()->count()));
    }

    private function closed(string $why, Closure $work): void
    {
        try {
            $work();
            $this->fail('The office was open.');
        } catch (OfficeIsClosed $closed) {
            $this->assertSame($why, $closed->why);
        }
    }

    private function refused(Closure $work, string $why): void
    {
        try {
            DB::transaction($work);
            $this->fail('It was written.');
        } catch (QueryException $refused) {
            $this->assertStringContainsString($why, $refused->getMessage());
        }
    }
}
