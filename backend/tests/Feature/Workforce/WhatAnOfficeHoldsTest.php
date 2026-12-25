<?php

declare(strict_types=1);

namespace Tests\Feature\Workforce;

use App\Models\Task;
use App\Models\WorkforceDeployment;
use App\Models\WorkforceDeploymentVersion;
use App\Models\WorkforceEmployee;
use App\Models\WorkforceOrder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\WorkforceWorld;
use Tests\TestCase;

/** What the tables of the workforce hold to, whoever writes into them, and that the older board is as it was. */
final class WhatAnOfficeHoldsTest extends TestCase
{
    use RefreshDatabase;
    use WorkforceWorld;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheOffices();
    }

    #[Test]
    public function a_version_that_was_approved_is_never_rewritten_and_never_removed(): void
    {
        $deployment = $this->employ($this->oursOffice, ['autonomy' => 'drafts']);
        $version = DB::table('workforce_deployment_versions')->where('id', $deployment->version_id);

        $this->refused(static fn () => $version->clone()->update(['terms' => '{"autonomy":"publishes"}']));
        $this->refused(static fn () => $version->clone()->update(['number' => 7]));
        $this->refused(static fn () => $version->clone()->update(['state' => WorkforceDeploymentVersion::DRAFT]));
        $this->refused(static fn () => $version->clone()->delete());

        // It is replaced when the next one takes its place.
        $this->assertSame(1, $version->clone()->update(['state' => WorkforceDeploymentVersion::REPLACED]));
    }

    #[Test]
    public function nobody_is_at_work_without_a_version_and_a_responsible_person(): void
    {
        $deployment = $this->employ($this->oursOffice);

        $this->refused(static fn () => DB::table('workforce_deployments')->where('id', $deployment->id)->update(['version_id' => null]));
        $this->refused(static fn () => DB::table('workforce_deployments')->where('id', $deployment->id)->update(['responsible_user_id' => null]));
        $this->refused(static fn () => DB::table('workforce_deployments')->where('id', $deployment->id)->update(['state' => 'dancing']));
    }

    #[Test]
    public function a_task_is_with_a_person_or_with_an_employee_and_never_with_both(): void
    {
        $task = (int) $this->order($this->oursOffice, $this->employ($this->oursOffice))->task_id;

        $this->refused(fn () => DB::table('tasks')->where('id', $task)->update(['assigned_to' => $this->insider->id]));
        $this->refused(static fn () => DB::table('tasks')->where('id', $task)->update(['workforce_office_id' => null]));
        $this->assertSame(1, DB::table('tasks')->where('id', $task)->update(['assigned_to' => $this->insider->id, 'assigned_deployment_id' => null]));
    }

    #[Test]
    public function an_order_is_worked_once_for_each_reason_and_not_twice_for_one_task(): void
    {
        $order = $this->order($this->oursOffice, order: ['dedupe_key' => 'digest:2027-07-01']);

        $this->refused(fn () => $this->order($this->oursOffice, order: ['dedupe_key' => 'digest:2027-07-01']));
        $this->refused(fn () => $this->pastTheDoors(fn () => WorkforceOrder::query()->create(['office_id' => $this->oursOffice->id, 'task_id' => $order->task_id, 'kind' => 'direct', 'asked_by_user_id' => $this->insider->id, 'on_behalf_of' => $this->insider->id, 'purpose' => 'Again'])));
        // The same day in another office is other work.
        $this->assertNotNull($this->order($this->twoBooksOffice, order: ['dedupe_key' => 'digest:2027-07-01'])->id);
    }

    #[Test]
    public function work_waits_for_work_of_its_own_office_and_never_for_itself(): void
    {
        [$first, $second] = [$this->order($this->oursOffice), $this->order($this->oursOffice)];
        $needs = fn (int $one, int $other) => DB::table('workforce_order_needs')->insert(['office_id' => $this->oursOffice->id, 'order_id' => $one, 'needs_order_id' => $other, 'created_at' => now(), 'updated_at' => now()]);

        $needs((int) $second->id, (int) $first->id);
        $this->refused(static fn () => $needs((int) $second->id, (int) $first->id));
        $this->refused(static fn () => $needs((int) $second->id, (int) $second->id));
    }

    #[Test]
    public function the_older_board_and_its_tasks_know_nothing_of_an_office(): void
    {
        $task = Task::query()->create(['kind' => Task::GENERAL, 'title' => 'Call the bank', 'scope_kind' => Task::SCOPE_GLOBAL, 'state' => Task::OPEN, 'origin' => Task::BY_A_PERSON, 'created_by' => $this->insider->id])->refresh();

        $this->assertSame([null, null, null], [$task->workforce_office_id, $task->assigned_deployment_id, $task->completed_by_deployment_id]);
        $this->turnTheWorkforce(false);
        $this->assertTrue($this->readingAs($this->insider, static fn (): bool => Task::query()->whereKey($task->id)->exists()));
    }

    #[Test]
    public function an_employee_who_was_retired_is_still_named_in_what_they_did(): void
    {
        $deployment = $this->employ($this->oursOffice);
        $order = $this->order($this->oursOffice, $deployment);
        DB::table('workforce_deployments')->where('id', $deployment->id)->update(['state' => WorkforceDeployment::RETIRED]);

        $this->refused(static fn () => DB::table('workforce_employees')->where('id', $deployment->employee_id)->delete());
        $this->assertSame('Layla', $this->inOffice($this->oursOffice, $this->insider, static fn (): ?string => WorkforceEmployee::query()->find(
            WorkforceDeployment::query()->find(WorkforceOrder::query()->findOrFail($order->id)->deployment_id)?->employee_id,
        )?->name_en));
    }

    #[Test]
    public function an_order_keeps_how_it_is_to_be_done_where_it_came_from_and_why_it_rests(): void
    {
        $deployment = $this->employ($this->oursOffice, as: ['template_key' => 'finance.analyst', 'template_version' => 2, 'about_en' => 'Reads the margin.', 'about_ar' => 'تقرأ الهامش.']);
        $input = ['from' => '2027-06-01', 'to' => '2027-06-30'];
        $order = $this->order($this->oursOffice, $deployment, [
            'kind' => 'scheduled', 'asked_by_user_id' => null, 'came_from' => 'schedule', 'came_from_id' => 12, 'skill_key' => 'profit.margin', 'playbook_key' => 'finance.month',
            'input' => $input, 'input_digest' => hash('sha256', (string) json_encode($input)), 'expected_outcome' => 'One table', 'stage' => 'blocked', 'stage_reason' => 'costs_are_missing', 'stage_note' => 'Two products',
        ]);

        $this->assertEquals([$input, 'profit.margin', 'finance.month', 12, 'One table', 'costs_are_missing', 'Two products'], [
            $order->input, $order->skill_key, $order->playbook_key, $order->came_from_id, $order->expected_outcome, $order->stage_reason, $order->stage_note,
        ]);
        $this->assertSame(['finance.analyst', 2, 'تقرأ الهامش.'], $this->pastTheDoors(static function () use ($deployment): array {
            $employee = WorkforceEmployee::query()->findOrFail($deployment->employee_id);

            return [$employee->template_key, $employee->template_version, $employee->about_ar];
        }));

        // Work that rests without a reason, and an order that came from nowhere, are not kept.
        $this->refused(static fn () => DB::table('workforce_orders')->where('id', $order->id)->update(['stage_reason' => null]));
        $this->refused(static fn () => DB::table('workforce_orders')->where('id', $order->id)->update(['came_from_id' => null]));
        $this->refused(fn () => $this->order($this->oursOffice, $deployment, ['asked_by_user_id' => null]));
    }

    private function refused(\Closure $work): void
    {
        try {
            DB::transaction($work);
            $this->fail('It was written.');
        } catch (QueryException) {
            $this->addToAssertionCount(1);
        }
    }
}
