<?php

declare(strict_types=1);

namespace Tests\Feature\Workforce\Costs;

use App\Domain\Access\Permissions as P;
use App\Domain\Ai\Budget\BudgetKeeper;
use App\Domain\Workforce\Costs\Division;
use App\Domain\Workforce\Costs\WhyNot;
use App\Models\AuditLog;
use App\Models\User;
use App\Models\WorkforceDepartment;
use App\Models\WorkforceOffice;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\PaysForTheWorkforce;
use Tests\TestCase;

/** What a page of cost says of limits, budgets, bills and counts is what calls are held to at that moment. */
final class ThePagesOfCostSayWhatHoldsTest extends TestCase
{
    use PaysForTheWorkforce;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2027-03-20 09:00:00');
        $this->openTheBooksOfCost();
    }

    #[Test]
    public function only_an_owner_enters_a_bill_that_gives_room_back_and_a_wrong_one_is_put_right_with_both_on_record(): void
    {
        $this->budget($this->oursOffice, '1');
        $acting = $this->employeeFor($this->oursOffice, $this->employ($this->oursOffice));
        $row = app(BudgetKeeper::class)->settle($this->held($acting), null, 1_000_000, 0, 'x');
        $bill = fn (User $who, string $amount, string $receipt): TestResponse => $this->at($who, 'PUT', "entries/{$row->id}/bill", ['amount' => $amount, 'receipt' => $receipt]);

        $bill($this->insider, '0', 'Bill 1')->assertStatus(422)->assertJsonPath('problems', ['less_is_for_an_owner']);
        $this->refused(fn () => $this->held($acting));
        self::assertSame([['bill'], ['bill', 'bill_less']], [$this->at($this->insider, 'GET', 'entries')->json('meta.may'), $this->at($this->owner, 'GET', 'entries')->json('meta.may')]);

        $bill($this->insider, '900000', 'Bill 1')->assertOk()->assertJsonPath('data.takes_a_bill', true);
        $bill($this->insider, '0.9', 'Bill 1')->assertStatus(422);
        $bill($this->owner, '0.25', 'Bill 1')->assertOk()->assertJsonPath('data.amount', '0.250000');
        self::assertEquals([['from' => null, 'to' => '900000'], ['from' => '900000.000000', 'to' => '0.25']],
            AuditLog::query()->where('action', 'workforce.cost.billed')->orderBy('id')->get()->map(static fn (AuditLog $one): array => $one->changes['actual_cost'])->all());
        $this->held($acting, 750_000);

        // What the gateway measured is no bill of anybody, and stands.
        $measured = $this->paid($acting, '0', 0);
        $this->at($this->owner, 'PUT', "entries/{$measured->id}/bill", ['amount' => '1', 'receipt' => 'Bill 2'])->assertStatus(422)->assertJsonPath('problems', ['not_waiting_for_a_bill']);
    }

    #[Test]
    public function an_order_an_employee_and_a_run_show_the_limits_that_stand_on_them(): void
    {
        $this->budget($this->oursOffice, '50', ['limits' => ['tokens' => ['month' => 1_000_000]]]);
        $layla = $this->employ($this->oursOffice, ['budget' => ['month' => '2', 'run' => '1', 'currency' => 'USD'], 'limits' => ['pages' => 6]]);
        $whole = $this->order($this->oursOffice, $layla, ['limits' => ['money' => '0.5', 'currency' => 'USD', 'pages' => 4, 'seconds' => 600]]);
        $hidden = $this->order($this->oursOffice, $layla, ['limits' => ['tokens' => 900], 'needs' => [P::FINANCE_PLAN_CASH]]);
        $piece = $this->order($this->oursOffice, $layla, ['parent_id' => $whole->id, 'depth' => 1]);
        $other = $this->order($this->oursOffice, $layla, ['parent_id' => $hidden->id, 'depth' => 1]);
        $this->paid($this->employeeFor($this->oursOffice, $layla, $piece), '0.45', 400_000);

        $of = fn (string $what, User $who): array => array_map(static fn (array $one): array => [$one['name'], $one['window'], $one['unit'], $one['limit'], $one['taken'], $one['left'], $one['state']], $this->at($who, 'GET', 'of/'.$what)->assertOk()->json('data.limits'));
        self::assertSame([
            ['This task', 'whole', 'money', '0.500000', '0.450000', '0.050000', 'near'], ['This task', 'whole', 'pages', 4, 0, 4, 'room'], ['This task', 'run', 'seconds', 600, null, null, 'for_each_run'],
        ], $of('order/'.$whole->id, $this->insider));
        self::assertSame([
            ['The task it is a part of: Look at the margin', 'whole', 'money', '0.500000', '0.450000', '0.050000', 'near'], ['The task it is a part of: Look at the margin', 'whole', 'pages', 4, 0, 4, 'room'],
        ], $of('order/'.$piece->id, $this->insider));
        self::assertSame([
            ['This employee', 'month', 'money', '2.000000', '0.450000', '1.550000', 'room'], ['This employee', 'run', 'money', '1.000000', null, null, 'for_each_run'], ['This employee', 'run', 'pages', 6, null, null, 'for_each_run'],
        ], $of('deployment/'.$layla->id, $this->insider));

        // Whoever may not read the whole learns that it holds, and neither its name nor its figures.
        self::assertSame([['The task it is a part of', 'whole', 'money', null, null, null, 'not_shown']], $of('order/'.$other->id, $this->insider));
        self::assertSame([['The task it is a part of: Look at the margin', 'whole', 'tokens', 900, 0, 900, 'room']], $of('order/'.$other->id, $this->owner));

        $inForce = $this->at($this->insider, 'GET', '')->json('data.limits');
        self::assertSame([['money', '49.550000'], ['tokens', 600_000]], array_map(static fn (array $one): array => [$one['unit'], $one['left']], $inForce));
    }

    #[Test]
    public function a_budget_whose_last_day_is_over_is_told_as_such_and_one_that_waits_is_offered_to_nobody(): void
    {
        $this->budget($this->oursOffice, '5', ['until' => '2027-03-22']);
        $this->at($this->insider, 'POST', 'budgets', $this->says('4', ['until' => '2027-03-22', 'provider' => 'invented']))->assertCreated();
        $this->travelTo('2027-03-22 20:59:00');
        self::assertSame(['in_force'], array_column($this->at($this->insider, 'GET', 'budgets')->json('data.in_force'), 'state'));

        // Midnight in the office is nine in the evening by the clock of the ledger.
        $this->travelTo('2027-03-22 21:00:00');
        $told = $this->at($this->owner, 'GET', 'budgets')->json('data');
        self::assertSame([[], ['ran_out'], [[]], [['refuse', 'withdraw']]], [$told['in_force'], array_column($told['before'], 'state'), array_column($told['before'], 'standing'), array_column($told['waiting'], 'may')]);
        self::assertNotEmpty($told['waiting'][0]['cannot_begin']['ar']);
        self::assertNotContains('end', $told['before'][0]['may']);
    }

    #[Test]
    public function a_whole_whose_pieces_were_paid_for_is_no_work_without_a_model(): void
    {
        $this->budget($this->oursOffice, '100');
        $layla = $this->employ($this->oursOffice);
        $done = ['stage' => 'completed', 'stage_at' => now()];
        $whole = $this->order($this->oursOffice, $layla, $done);
        $this->paid($this->employeeFor($this->oursOffice, $layla, $this->order($this->oursOffice, $layla, ['parent_id' => $whole->id, 'depth' => 1])), '1');
        $this->order($this->oursOffice, $layla, $done);

        $savings = $this->at($this->insider, 'GET', '')->json('data.savings');
        self::assertSame([2, 1], [$savings['orders_done'], $savings['orders_without_a_model']]);
    }

    #[Test]
    public function a_budget_is_approved_as_it_was_asked_for_also_where_its_department_is_called_otherwise_by_then(): void
    {
        $department = $this->pastTheDoors(fn () => WorkforceDepartment::query()->create(['office_id' => $this->oursOffice->id, 'name_en' => 'Finance', 'name_ar' => 'المالية', 'key' => 'invented_finance']));
        $asked = $this->at($this->insider, 'POST', 'budgets', $this->says('6', ['scope' => 'department', 'target' => (int) $department->id]))->assertCreated()->json('data');
        $this->pastTheDoors(static fn () => $department->update(['name_ar' => 'قسم المالية']));
        $this->priced->provider()->update(['name_ar' => 'اسم آخر']);

        $this->at($this->owner, 'POST', "budgets/{$asked['id']}/approve", ['digest' => $asked['approval']['digest']])->assertOk()->assertJsonPath('data.state', 'in_force')->assertJsonPath('data.name_ar', 'القسم: قسم المالية');
    }

    #[Test]
    public function a_rule_for_a_later_day_begins_on_that_day_and_is_shown_before(): void
    {
        [$ours, $two] = $this->groupOffice->companyIds();
        $decide = fn (array $says) => self::assertSame([], $this->inOffice($this->groupOffice, $this->owner, fn (): array => app(Division::class)->decide($this->groupOffice, $says + ['because' => 'Invented'], $this->owner))[1]);
        $decide(['how' => 'by_parts', 'parts' => [$ours => 1, $two => 3], 'from_on' => '2027-04-01']);
        $decide(['how' => 'equal', 'from_on' => '2027-03-20']);
        $rule = fn (string $day): ?string => $this->inOffice($this->groupOffice, $this->owner, fn (): ?string => app(Division::class)->ruleOn($this->groupOffice, $day)?->how);

        self::assertSame([null, 'equal', 'equal', 'by_parts'], array_map($rule, ['2027-03-19', '2027-03-20', '2027-03-31', '2027-04-01']));
        $division = $this->at($this->owner, 'GET', '', office: $this->groupOffice)->json('data.division');
        self::assertSame(['equal', [['by_parts', '2027-04-01']]], [$division['rule']['how'], array_map(static fn (array $one): array => [$one['how'], $one['from_on']], $division['ahead'])]);

        // One written later for the same first day takes its place.
        $decide(['how' => 'undivided', 'from_on' => '2027-04-01']);
        self::assertSame(['undivided'], array_column($this->at($this->owner, 'GET', '', office: $this->groupOffice)->assertOk()->json('data.division.ahead'), 'how'));
        self::assertSame('undivided', $rule('2027-04-02'));
    }

    #[Test]
    public function what_waits_for_a_budget_is_counted_in_full_and_a_count_says_whether_there_may_be_more(): void
    {
        $layla = $this->employ($this->oursOffice);
        $waits = ['stage' => 'waiting', 'stage_reason' => WhyNot::NO_BUDGET];

        for ($i = 0; $i < 52; $i++) {
            $this->order($this->oursOffice, $layla, $waits);
        }

        $this->order($this->oursOffice, $layla, $waits + ['needs' => [P::FINANCE_PLAN_CASH]]);

        foreach (['load', ''] as $page) {
            [$insider, $owner] = [$this->at($this->insider, 'GET', $page)->json('data'), $this->at($this->owner, 'GET', $page)->json('data')];
            self::assertSame([[50, 52, true], [50, 53, false]], array_map(static fn (array $one): array => [count($one['waits_for_a_budget']), $one['waits_for_a_budget_in_all'], $one['may_be_more']], [$insider, $owner]));
        }
    }

    /** @param  array<string, mixed>  $body */
    private function at(User $who, string $method, string $address, array $body = [], ?WorkforceOffice $office = null): TestResponse
    {
        $office ??= $this->oursOffice;

        return $this->callAs($who, $method, rtrim("/api/v1/workforce/offices/{$office->id}/costs/".$address, '/'), $body, true);
    }

    /**
     * @param  array<string, mixed>  $more
     * @return array<string, mixed>
     */
    private function says(string $month, array $more = []): array
    {
        return $more + ['scope' => 'office', 'currency' => 'USD', 'month_money' => $month, 'paid_sources' => ['invented'], 'limits' => [], 'when_near' => 'go_on', 'because' => 'Paid analysis'];
    }
}
