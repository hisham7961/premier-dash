<?php

declare(strict_types=1);

namespace Tests\Feature\Workforce\Costs;

use App\Domain\Access\Permissions as P;
use App\Domain\Ai\Budget\BudgetKeeper;
use App\Domain\Workforce\Costs\OfficeDay;
use App\Models\AiBudget;
use App\Models\Approval;
use App\Models\AuditLog;
use App\Models\User;
use App\Models\WorkforceBudget;
use App\Models\WorkforceDepartment;
use App\Models\WorkforceOffice;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\JsonResponse;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\PaysForTheWorkforce;
use Tests\TestCase;

/** A budget is asked for by one and approved by another, and what an office spends is read in that office alone. */
final class BudgetsOfAnOfficeOverHttpTest extends TestCase
{
    use PaysForTheWorkforce;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheBooksOfCost();
    }

    #[Test]
    public function what_one_asks_for_another_approves_as_it_was_read_and_then_it_is_paid_from(): void
    {
        $asked = $this->at($this->insider, 'POST', 'budgets', $this->says('12.5'))->assertCreated()->json('data');
        self::assertSame(['waiting', '12.500000', ['withdraw']], [$asked['state'], $asked['in_dollars']['month'], array_values(array_diff($asked['may'], ['refuse']))]);
        $acting = $this->employeeFor($this->oursOffice, $this->employ($this->oursOffice));
        $this->refused(fn () => $this->held($acting));

        $answer = ['digest' => $asked['approval']['digest']];
        $this->at($this->insider, 'POST', "budgets/{$asked['id']}/approve", $answer)->assertStatus(422)->assertJsonPath('problems', ['asked_by_the_same']);
        $this->at($this->owner, 'POST', "budgets/{$asked['id']}/approve", ['digest' => str_repeat('0', 64)])->assertStatus(422);
        $this->at($this->owner, 'POST', "budgets/{$asked['id']}/approve", $answer, fresh: false)->assertForbidden();
        self::assertSame('in_force', $this->at($this->owner, 'POST', "budgets/{$asked['id']}/approve", $answer)->assertOk()->json('data.state'));
        $this->held($acting);
        $this->at($this->owner, 'POST', "budgets/{$asked['id']}/approve", $answer)->assertStatus(422)->assertJsonPath('problems', ['not_waiting']);

        $costs = $this->at($this->insider, 'GET', '')->assertOk()->json('data');
        self::assertSame(['1.000000', '1.000000', '0.000000'], [$costs['spent']['total'], $costs['spent']['held'], $costs['spent']['charged']]);
        self::assertSame(['12.500000', '1.000000', '11.500000', 'room'], [$costs['limits'][0]['limit'], $costs['limits'][0]['taken'], $costs['limits'][0]['left'], $costs['limits'][0]['state']]);
        self::assertSame(['ask', 'bill'], $costs['may']);
        self::assertStringContainsString('no model is asked', $costs['watching']['en']);
        self::assertTrue($costs['pays_for_something']);
    }

    #[Test]
    public function a_new_budget_takes_the_place_of_the_one_before_and_what_was_spent_counts_on(): void
    {
        $first = $this->budget($this->oursOffice, '2');
        $acting = $this->employeeFor($this->oursOffice, $this->employ($this->oursOffice));
        $this->paid($acting, '1');
        $second = $this->at($this->owner, 'POST', 'budgets/now', $this->says('1.5'))->assertCreated()->json('data');
        self::assertSame([2, 'in_force', '1.000000'], [$second['version'], $second['state'], $second['standing'][0]['taken']]);
        $this->refused(fn () => $this->held($acting));

        $all = $this->at($this->insider, 'GET', 'budgets')->assertOk()->json('data');
        self::assertSame([[$second['id']], [(int) $first->id], 'replaced'], [array_column($all['in_force'], 'id'), array_column($all['before'], 'id'), $all['before'][0]['state']]);
        self::assertSame(1, AiBudget::query()->where('is_enabled', true)->count());

        $this->at($this->insider, 'POST', "budgets/{$second['id']}/end")->assertOk()->assertJsonPath('data.state', 'ended');
        $this->at($this->insider, 'POST', "budgets/{$second['id']}/end")->assertStatus(422)->assertJsonPath('problems', ['not_in_force']);
        self::assertSame(BudgetKeeper::THE_OFFICE_PAYS_FOR_NOTHING['en'], $this->refused(fn () => $this->held($acting)));
        self::assertTrue(AuditLog::query()->where('action', 'workforce.budget.ended')->exists());
    }

    #[Test]
    public function asking_is_strict_and_says_what_is_wrong(): void
    {
        $elsewhere = (int) $this->employ($this->theirsOffice)->id;
        $wrong = [
            [['month_money' => '-1'], 'month_money'], [['month_money' => 5], 'month_money'], [['currency' => 'XXX'], 'currency'], [['scope' => 'company'], 'scope'], [['scope' => 'deployment'], 'target'],
            [['paid_sources' => ['nobody']], 'paid_sources.0'], [['limits' => ['wishes' => 3]], 'limits'], [['limits' => ['tokens' => ['week' => 3]]], 'limits.tokens'], [['because' => ''], 'because'],
        ];

        foreach ($wrong as [$says, $field]) {
            $this->at($this->insider, 'POST', 'budgets', $says + $this->says('5'))->assertStatus(422)->assertJsonValidationErrors($field);
        }

        foreach ([[['scope' => 'deployment', 'target' => $elsewhere], 'not_in_this_office'], [['scope' => 'project', 'target' => 9_999], 'not_in_this_office'], [['paid_sources' => []], 'nothing_to_pay_for'], [['until' => '2020-01-01'], 'until_is_past'], [['day_money' => '6'], 'more_than_the_month']] as [$says, $problem]) {
            self::assertContains($problem, $this->at($this->insider, 'POST', 'budgets', $says + $this->says('5'))->assertStatus(422)->json('problems'), $problem);
        }

        self::assertSame([0, 0], [Approval::query()->withoutGlobalScopes()->count(), AiBudget::query()->count()]);
    }

    #[Test]
    public function nobody_reaches_the_costs_of_an_office_that_is_not_theirs(): void
    {
        $budget = $this->budget($this->oursOffice, '5');
        $row = $this->paid($this->employeeFor($this->oursOffice, $layla = $this->employ($this->oursOffice)), '1');

        foreach ([$this->stranger, $this->adviser] as $person) {
            foreach (['', '/by/deployment', '/entries', '/load', '/budgets', "/of/deployment/{$layla->id}"] as $address) {
                self::assertContains($this->callAs($person, 'GET', "/api/v1/workforce/offices/{$this->oursOffice->id}/costs".$address)->status(), $person === $this->stranger ? [404] : [403, 404], $address);
            }
        }

        // From an office of one's own, the numbers of another are not there, before anything is read of the body.
        foreach ([['POST', "budgets/{$budget->id}/end"], ['POST', "budgets/{$budget->id}/approve"], ['PUT', "entries/{$row->id}/bill"], ['GET', "of/deployment/{$layla->id}"]] as [$method, $address]) {
            $this->at($this->owner, $method, $address, $address === "entries/{$row->id}/bill" ? ['amount' => '1', 'receipt' => 'Bill 1'] : ['digest' => str_repeat('0', 64)], office: $this->twoBooksOffice)->assertNotFound();
        }

        // Who holds one of the two books of an office is not let into it.
        self::assertContains($this->at($this->half, 'GET', '', office: $this->twoBooksOffice)->status(), [403, 404]);
        self::assertSame('0.000000', $this->at($this->insider, 'GET', '', office: $this->twoBooksOffice)->assertOk()->json('data.spent.total'));
        self::assertSame([], $this->at($this->insider, 'GET', 'entries', office: $this->twoBooksOffice)->assertOk()->json('data'));
        // Asked for a department or an employee of another office, the entries hold nothing and name nobody.
        $department = $this->pastTheDoors(fn (): WorkforceDepartment => WorkforceDepartment::query()->create(['office_id' => $this->oursOffice->id, 'key' => 'treasury', 'name_en' => 'Treasury', 'name_ar' => 'الخزينة']));
        foreach (['department' => $department->id, 'deployment' => $layla->id] as $what => $number) {
            $told = $this->at($this->insider, 'GET', "entries?{$what}={$number}", office: $this->twoBooksOffice)->assertOk();
            self::assertSame([[], 0], [$told->json('data'), $told->json('meta.total')], $what);
            self::assertStringNotContainsString($what === 'deployment' ? 'Layla' : 'Treasury', (string) $told->getContent());
        }
        // Its own approval is not among those of another either.
        self::assertSame(0, $this->pastTheDoors(fn () => Approval::query()->withoutGlobalScopes()->where('legal_entity_id', $this->theirs->id)->count()));
    }

    #[Test]
    public function reading_costs_and_setting_limits_are_two_permissions(): void
    {
        $reads = $this->userWith([P::WORKFORCE_VIEW, P::WORKFORCE_VIEW_COSTS], [$this->books['ours']->id]);
        $only = $this->userWith([P::WORKFORCE_VIEW], [$this->books['ours']->id]);
        self::assertSame([], $this->at($reads, 'GET', '')->assertOk()->json('data.may'));
        $this->at($reads, 'POST', 'budgets', $this->says('5'))->assertForbidden();
        $this->at($reads, 'POST', 'division', ['how' => 'equal', 'from_on' => '2030-01-01', 'because' => 'Invented'])->assertForbidden();
        $this->at($only, 'GET', '')->assertForbidden();
        $this->at($this->insider, 'POST', 'budgets', $this->says('5'), fresh: false)->assertForbidden();
        $this->at($this->insider, 'POST', 'budgets/now', $this->says('5'))->assertForbidden();
    }

    #[Test]
    public function the_budget_of_a_group_is_decided_in_its_own_office_and_is_no_secret_kept_from_its_companies(): void
    {
        $asked = $this->at($this->insider, 'POST', 'budgets', $this->says('9'), office: $this->groupOffice)->assertCreated()->json('data');
        $request = Approval::query()->withoutGlobalScopes()->findOrFail($asked['approval']['id']);
        self::assertSame(['office', (int) $this->groupOffice->id, null], [$request->scope_kind, (int) $request->workforce_office_id, $request->legal_entity_id]);
        // Nobody from outside the group reads it.
        self::assertNull($this->readingAs($this->stranger, static fn () => Approval::query()->find($request->id)));
        $this->at($this->owner, 'POST', "budgets/{$asked['id']}/approve", ['digest' => $asked['approval']['digest']], office: $this->groupOffice)->assertOk();
        self::assertSame(2, AuditLog::query()->withoutGlobalScopes()->where('action', 'legal.approval.granted')->whereNotNull('legal_entity_id')->distinct()->count('legal_entity_id'));

        $this->paid($this->employeeFor($this->groupOffice, $this->employ($this->groupOffice)), '0.9');
        $from = now($this->inOffice($this->groupOffice, $this->owner, fn (): string => app(OfficeDay::class)->zone($this->groupOffice)))->toDateString();
        $told = $this->at($this->insider, 'POST', 'division', ['how' => 'equal', 'from_on' => $from, 'because' => 'Both use it alike'], office: $this->groupOffice)->assertCreated()->json('data.division');
        self::assertSame(['0.900000', ['0.450000', '0.450000'], '0.000000'], [$told['total'], array_column($told['shares'], 'amount'), $told['undivided']]);
        $this->at($this->insider, 'POST', 'division', ['how' => 'equal', 'from_on' => $from, 'because' => 'Invented'])->assertStatus(422)->assertJsonPath('problems', ['only_a_group_divides']);
        self::assertNull($this->at($this->insider, 'GET', '')->json('data.division'));
    }

    #[Test]
    public function lines_are_narrowed_told_apart_and_billed_late(): void
    {
        $this->budget($this->oursOffice, '50');
        $layla = $this->employ($this->oursOffice);
        $acting = $this->employeeFor($this->oursOffice, $layla, $order = $this->order($this->oursOffice, $layla));
        $this->paid($acting, '0.25');
        $open = app(BudgetKeeper::class)->settle($this->held($acting), null, null, null);

        $lines = $this->at($this->insider, 'GET', 'entries?state=estimated&order='.$order->id)->assertOk();
        self::assertSame([1, (int) $open->id, 'estimated', '1.000000', 'Look at the margin', 'Layla, Financial Analyst'], [$lines->json('meta.total'), $lines->json('data.0.id'), $lines->json('data.0.state'), $lines->json('data.0.amount'), $lines->json('data.0.order.name'), $lines->json('data.0.deployment.name')]);
        $billed = $this->at($this->insider, 'PUT', "entries/{$open->id}/bill", ['amount' => '1.75', 'receipt' => 'Bill 7'])->assertOk()->json('data');
        self::assertSame(['charged', '1.750000', '1.000000', 'Bill 7'], [$billed['state'], $billed['amount'], $billed['expected'], $billed['receipt']]);
        $this->at($this->insider, 'PUT', "entries/{$open->id}/bill", ['amount' => '1.75', 'receipt' => 'Bill 7'])->assertStatus(422)->assertJsonPath('problems', ['not_waiting_for_a_bill']);
        self::assertTrue(AuditLog::query()->where('action', 'workforce.cost.billed')->exists());

        foreach (['department', 'deployment', 'role', 'project', 'order', 'run', 'model', 'provider', 'skill', 'source', 'purpose'] as $what) {
            self::assertSame('2.000000', $this->at($this->insider, 'GET', 'by/'.$what)->assertOk()->json('data.rows.0.spent.total'), $what);
        }

        self::assertSame(['2.000000', 2], [$this->at($this->insider, 'GET', 'of/order/'.$order->id)->assertOk()->json('data.spent.total'), $this->at($this->insider, 'GET', 'of/order/'.$order->id)->json('data.used.calls')]);
        $this->at($this->insider, 'GET', 'entries?wishes=3&order=abc')->assertStatus(422);
        $this->at($this->insider, 'GET', '?month=2027-13')->assertStatus(422);
        $this->at($this->insider, 'GET', 'by/company')->assertNotFound();
    }

    #[Test]
    public function lines_say_what_they_are_narrowed_to_and_no_name_of_another_office(): void
    {
        $this->budget($this->oursOffice, '50');
        $this->travelTo('2027-01-31 22:30:00');
        $this->paid($this->employeeFor($this->oursOffice, $layla = $this->employ($this->oursOffice)), '0.25');
        $this->travelTo('2027-03-20 09:00:00');
        $stranger = $this->employ($this->twoBooksOffice, as: ['name_en' => 'Omar']);

        // Half past ten in the evening in London is the first of February in Kuwait.
        $meta = $this->at($this->insider, 'GET', "entries?month=2027-02&deployment={$layla->id}")->assertOk()->json('meta');
        self::assertSame([1, 1, '2027-02', '2027-03'], [$meta['total'], $meta['last_page'], $meta['period']['first'], $meta['period']['now']]);
        self::assertSame([['what' => 'deployment', 'of' => (int) $layla->id, 'name' => 'Layla, Financial Analyst', 'name_ar' => $meta['narrowed'][0]['name_ar']]], $meta['narrowed']);
        self::assertSame('2027-02', $this->at($this->insider, 'GET', '')->json('data.period.first'));
        self::assertSame(['bill'], $meta['may']);

        $none = $this->at($this->insider, 'GET', "entries?deployment={$stranger->id}")->assertOk();
        self::assertSame([0, null], [$none->json('meta.total'), $none->json('meta.narrowed.0.name')]);
        self::assertStringNotContainsString('Omar', (string) $none->getContent());
    }

    #[Test]
    public function what_waits_is_told_with_the_most_pressing_first(): void
    {
        $layla = $this->employ($this->oursOffice);
        $this->order($this->oursOffice, $layla, ['stage' => 'waiting', 'stage_reason' => 'no_budget']);
        $urgent = $this->order($this->oursOffice, $layla, ['stage' => 'queued', 'priority' => 'urgent']);
        $this->order($this->oursOffice, $layla, ['stage' => 'running']);
        $load = $this->at($this->insider, 'GET', 'load')->assertOk()->json('data');
        self::assertSame([3, 2, (int) $urgent->id, 1, 2], [$load['open'], $load['waiting'], $load['next'][0]['order'], $load['employees'][0]['running'], $load['employees'][0]['waiting']]);
        self::assertSame([['no_budget'], ['Layla, Financial Analyst']], [array_column($load['waits_for_a_budget'], 'why'), array_column($load['waits_for_a_budget'], 'employee')]);
        $choices = $this->at($this->insider, 'GET', 'budgets/choices')->assertOk()->json('data');
        self::assertSame([[(int) $layla->id], ['invented', 'search_service']], [array_column($choices['deployments'], 'id'), array_values(array_intersect(array_column($choices['providers'], 'key'), ['invented', 'search_service']))]);
    }

    #[Test]
    public function what_waits_in_the_hands_of_a_colleague_names_them_and_is_due_on_the_day_that_was_set(): void
    {
        // The last moment of 17 March in Kuwait is 21:00 of that day by UTC, and the date a clock shows then is the next one.
        $theirs = $this->order($this->oursOffice, null, ['stage' => 'queued', 'due_on' => '2027-03-17', 'due_at' => '2027-03-17T21:00:00Z', 'due_zone' => 'Asia/Kuwait']);
        $this->pastTheDoors(fn () => $theirs->task()->withoutGlobalScopes()->first()->forceFill(['assigned_to' => $this->insider->id, 'assigned_by' => $this->owner->id, 'assigned_at' => now()])->save());
        $this->order($this->oursOffice, null, ['stage' => 'queued', 'due_on' => null]);
        $this->travelTo('2027-03-18T06:00:00Z');

        $next = $this->at($this->insider, 'GET', 'load')->assertOk()->json('data.next');

        self::assertSame([$this->insider->name, null], array_column($next, 'person'), 'nobody has the second one');
        self::assertSame([null, null], array_column($next, 'employee'));
        self::assertSame([['2027-03-17', true], [null, false]], array_map(static fn (array $one): array => [$one['due_on'], $one['is_overdue']], $next));
    }

    /**
     * @param  array<string, mixed>  $body
     * @return TestResponse<JsonResponse>
     */
    private function at(User $who, string $method, string $address, array $body = [], ?WorkforceOffice $office = null, bool $fresh = true): TestResponse
    {
        $office ??= $this->oursOffice;

        return $this->callAs($who, $method, rtrim("/api/v1/workforce/offices/{$office->id}/costs/".$address, '/'), $body, $fresh);
    }

    /** @return array<string, mixed> */
    private function says(string $month): array
    {
        return ['scope' => WorkforceBudget::OFFICE, 'currency' => 'USD', 'month_money' => $month, 'paid_sources' => ['invented'], 'limits' => [], 'when_near' => 'go_on', 'because' => 'Paid analysis of the margin'];
    }
}
