<?php

declare(strict_types=1);

namespace Tests\Feature\Enterprise\Planning;

use App\Domain\Access\Permissions as P;
use App\Domain\Budgeting\Versions\HeldPlan;
use App\Domain\Budgeting\Versions\PlanSubject;
use App\Domain\Enterprise\Planning\BudgetDesk;
use App\Domain\Enterprise\Planning\Commitment;
use App\Domain\Enterprise\Planning\Commitments;
use App\Domain\Enterprise\Planning\Limits;
use App\Domain\Enterprise\Planning\PassedLimit;
use App\Domain\Enterprise\Planning\PlanReading;
use App\Models\BudgetVersion;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\EnterpriseWorld;
use Tests\Support\LooksForAFigure;
use Tests\Support\MirroredBooks;
use Tests\Support\PlansOfTheWorld;
use Tests\TestCase;

/** A budget beside what happened, what is bound already and where it is going, by one basis, one currency and with tax alike. */
final class APlanBesideWhatHappenedTest extends TestCase
{
    use EnterpriseWorld;
    use LooksForAFigure;
    use PlansOfTheWorld;
    use RefreshDatabase;

    private const array SEES = [
        P::ENTERPRISE_VIEW_TREASURY, P::ENTERPRISE_VIEW_OPERATIONS, P::ENTERPRISE_VIEW_TECHNOLOGY, P::ENTERPRISE_VIEW_COMMERCE, P::FINANCE_VIEW, P::FINANCE_VIEW_EXPENSES, P::FINANCE_VIEW_PAYABLES, P::FINANCE_VIEW_BANK_BALANCES, P::PURCHASES_VIEW, P::PURCHASES_VIEW_SUPPLIER_PRICING, P::FINANCE_VIEW_PAYROLL_EXPENSES,
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->openThePlans(more: self::SEES);
    }

    #[Test]
    public function fifty_were_planned_and_fifty_seven_spent_and_the_difference_is_told_apart_as_far_as_it_is_known(): void
    {
        $this->advertised($this->of['ads'], 'c-1', '2026-05-10', '2026-05-10', ['spend' => '57', 'clicks' => 120]);
        $this->planned(['total' => '600', 'pieces' => array_fill(0, 12, '100')]);
        $may = $this->sees('treasury.plan');
        $row = $may['blocks']['plans']['rows'][0]['cells'];

        $this->assertSame(['50', '57', '7', '14'], array_map(self::bare(...), [$row['planned'], $row['actual'], $row['difference'], $row['difference_percent']]));
        $this->assertSame('watch', $may['blocks']['plans']['rows'][0]['tone'], 'More than planned is bad of what is spent.');
        // 20 clicks more at the planned half dinar are 10, and each click was cheaper: 3 less.
        $parts = $may['blocks']['parts']['rows'][0]['cells'];
        $this->assertSame(['number' => '10', 'price' => '-3'], array_map(self::bare(...), array_diff_key($parts, ['budget' => 1, 'difference' => 1])));

        // Without the number of clicks that was meant nobody can say what it is made of, and it says so.
        $this->travel(1)->minutes();
        $this->planned(['total' => '600'], $this->ownBooks);
        $this->advertised($this->sources($this->ownBooks)['ads'], 'c-9', '2026-05-10', '2026-05-10', ['spend' => '57', 'clicks' => 120]);
        $this->assertSame(['not_explained' => '7'], array_map(self::bare(...), array_diff_key($this->sees('treasury.plan', $this->ownBooks)['blocks']['parts']['rows'][0]['cells'], ['budget' => 1, 'difference' => 1])));
    }

    #[Test]
    public function a_report_of_may_says_after_the_revision_of_june_what_it_said_before(): void
    {
        $this->advertised($this->of['ads'], 'c-1', '2026-05-10', '2026-05-10', ['spend' => '57']);
        $this->planned(['total' => '600']);
        $before = array_diff_key($this->sees('treasury.plan')['blocks']['plans']['rows'][0]['cells'], ['budget' => 1]);
        $this->travel(1)->days();
        $this->planned(['total' => '1200', 'why' => 'A second line of goods.']);

        $this->assertSame($before, array_diff_key($this->sees('treasury.plan')['blocks']['plans']['rows'][0]['cells'], ['budget' => 1]));
        $this->assertSame('100', self::bare($this->sees('treasury.plan', with: ['start' => '2026-06-01', 'end' => '2026-06-30'])['blocks']['plans']['rows'][0]['cells']['planned']));
    }

    #[Test]
    public function an_order_that_becomes_a_bill_counts_once(): void
    {
        $books = new MirroredBooks($this->books['ours'], 70000);
        $mill = $books->partner('Invented mill');
        $order = $books->purchase('P00077', '2026-06-01', [['ordered' => '10', 'subtotal' => '100.000']], ['partner' => $mill, 'date_planned' => '2026-06-20']);
        $this->assertSame([['order', '100']], $this->bound());

        DB::table('purchase_order_items')->where('purchase_order_id', $order->id)->update(['qty_invoiced' => '4']);
        $books->bill('BILL/2026/0009', '2026-06-05', ['untaxed' => '40.000', 'partner' => $mill, 'invoice_origin' => 'P00077', 'invoice_date_due' => '2026-06-25']);
        $this->assertSame([['bill', '40'], ['order', '60']], $this->bound());

        // One that only a source tells of, until the books have a bill with its number.
        $this->takeIn($this->of['store'], 'supplies', [['key' => 'S-5', 'number' => 'S-5', 'supplier_key' => 's-1', 'supplier_name' => 'Invented mill', 'state' => 'ordered', 'ordered_on' => '2026-06-02', 'promised_on' => '2026-06-22', 'currency' => 'KWD', 'children' => ['supply_lines' => [['key' => 'a', 'sku' => 'ABC', 'quantity' => 100, 'received' => 0, 'unit_price' => '0.300']]]]]);
        $this->assertSame([['bill', '40'], ['order', '30'], ['order', '60']], $this->bound());
        $books->bill('BILL/2026/0010', '2026-06-08', ['untaxed' => '30.000', 'partner' => $mill, 'ref' => 'S-5']);
        $this->assertSame([['bill', '30'], ['bill', '40'], ['order', '60']], $this->bound());

        // On the page of what is bound each has its paper, and whoever may not see what suppliers cost is told that a kind is missing.
        $this->assertCount(3, $this->sees('treasury.committed')['blocks']['commitments']['rows']);
        $clerk = $this->userWith([P::ENTERPRISE_VIEW, P::STRATEGY_VIEW, P::ENTERPRISE_VIEW_TREASURY, P::FINANCE_VIEW, P::FINANCE_VIEW_PAYABLES], [$this->books['ours']->id]);
        $told = $this->sees('treasury.due', by: $clerk);
        $this->assertSame(['bill', 'bill'], array_map(static fn (array $one): string => explode(':', $one['key'])[0], $told['blocks']['due']['rows']));
        $this->assertStringContainsString('Orders to suppliers', (string) json_encode($told['blocks']['to_know']));
        self::assertFigureNowhere('60', $told['blocks']['due']['rows']);
    }

    #[Test]
    public function what_is_rented_by_the_month_is_bound_until_it_ends_and_taken_off_what_is_free(): void
    {
        $this->takeIn($cloud = $this->giveSource($this->accountOf($this->ours, 'invented_cloud', ['name' => 'Invented teller']), $this->ours, 'system', 'cloud-1'), 'resources', [['key' => 'srv-1', 'at' => '2026-06-01', 'kind' => 'server', 'name' => 'Invented server', 'state' => 'on', 'price_month' => '30', 'currency' => 'KWD', 'renews_on' => '2026-06-20', 'ends_on' => '2026-07-31']]);
        $this->assertSame([], $this->takeIn($cloud, 'cost_lines', [['key' => 'm-5', 'on_day' => '2026-05-31', 'service' => 'Invented hosting', 'category' => 'compute', 'kind' => 'fixed', 'amount' => '20', 'currency' => 'KWD']])->refused);
        $this->planned(['measure' => 'service_cost', 'total' => '1200']);
        $row = $this->sees('treasury.plan', with: ['start' => '2026-05-01', 'end' => '2026-08-31'])['blocks']['plans']['rows'][0]['cells'];

        // Four months of 100, 20 spent, 30 on 20 June and 30 on 20 July. It ends then.
        $this->assertSame(['400', '20', '60', '320'], array_map(self::bare(...), [$row['planned'], $row['actual'], $row['committed'], $row['free']]));
        $this->assertSame('estimated', $row['committed']['state'], 'Nobody signed the second month yet.');
    }

    #[Test]
    public function what_a_payer_still_owes_stands_in_the_list_and_is_taken_off_no_budget(): void
    {
        $this->takeIn($this->of['gateway'], 'payouts', [['key' => 'po-1', 'state' => 'on_the_way', 'made_on' => '2026-06-08', 'expected_on' => '2026-06-15', 'amount' => '294', 'currency' => 'KWD', 'reference' => 'PAY-1']]);
        $this->planned(['measure' => 'paid_from_bank', 'total' => '1200']);

        $told = $this->sees('treasury.committed')['blocks'];
        $this->assertArrayNotHasKey('commitments', $told, 'Nothing is owed.');
        $this->assertSame([['2026-06-15', '294']], array_map(static fn (array $one): array => [$one['cells']['day'], self::bare($one['cells']['amount'])], $told['comes_in']['rows']));
        $this->assertSame('0', self::bare($this->sees('treasury.plan', with: ['start' => '2026-06-01', 'end' => '2026-06-30'])['blocks']['plans']['rows'][0]['cells']['committed']));
    }

    #[Test]
    public function what_nobody_told_of_is_unknown_and_so_is_what_is_free(): void
    {
        $this->planned(['measure' => 'service_cost', 'total' => '1200']);
        $row = $this->sees('treasury.plan')['blocks']['plans']['rows'][0]['cells'];

        $this->assertSame(['100', 'unavailable', 'unavailable', 'unavailable'], array_map(self::bare(...), [$row['planned'], $row['actual'], $row['free'], $row['difference']]));
        $this->assertSame([], $this->limits(), 'And no limit is passed or kept by it.');
    }

    #[Test]
    public function two_companies_of_which_one_plans_in_dollars_are_added_at_a_rate_that_is_named(): void
    {
        (new MirroredBooks($this->books['ours'], 70000))->rate('USD', '2026-04-30', '4');
        $this->planned(['total' => '600']);
        $this->planned(['total' => '1200', 'currency' => 'USD'], $this->ownBooks);
        $told = $this->sees('treasury.plan', [$this->ours, $this->ownBooks], ['currency' => 'KWD']);

        $this->assertSame(['50 KWD', '100 USD'], array_map(static fn (array $one): string => self::bare($one['cells']['planned']).' '.$one['cells']['planned']['currency'], $told['blocks']['plans']['rows']));
        $group = $told['blocks']['group']['rows'][0]['cells'];
        $this->assertSame('75', self::bare($group['planned']));
        $this->assertSame('unavailable', $group['between']['state'], 'What the two have with each other is unknown, and it is said.');
        $this->assertStringContainsString('1 USD is 0.25 KWD', (string) json_encode($told['blocks']['group_says']));
    }

    #[Test]
    public function only_budgets_over_the_same_days_are_added_for_a_group(): void
    {
        $this->advertised($this->of['ads'], 'c-1', '2026-05-02', '2026-05-02', ['spend' => '50']);
        $this->planned(['total' => '1200']);
        $this->planned(['total' => '1200', 'period_type' => 'year'], $this->ownBooks);
        $may = $this->sees('treasury.plan', [$this->ours, $this->ownBooks], ['currency' => 'KWD'])['blocks'];
        $this->assertCount(2, $may['plans']['rows'], 'Side by side they stand.');
        $this->assertArrayNotHasKey('group', $may);
        $this->assertStringContainsString('Spent on advertising, budgets: 2.', (string) json_encode($may['group_says']));

        // Asked for the whole year both have the same days, and the row says which.
        $year = $this->sees('treasury.plan', [$this->ours, $this->ownBooks], ['currency' => 'KWD', 'start' => '2026-01-01', 'end' => '2026-12-31'])['blocks'];
        $row = $year['group']['rows'][0]['cells'];
        $this->assertSame(['2400', '50', '2026-01-01', '2026-12-31'], [self::bare($row['planned']), self::bare($row['actual']), $row['begins'], $row['ends']]);
        $this->assertArrayNotHasKey('group_says', $year);
    }

    #[Test]
    public function what_a_source_tells_of_a_company_with_two_books_is_spent_and_bound_once(): void
    {
        $this->turnTheEnterprise(true, $this->twoBooks);
        $this->advertised($this->sources($this->twoBooks)['ads'], 'c-1', '2026-05-02', '2026-05-02', ['spend' => '50']);
        $this->planned(['total' => '600'], $this->twoBooks);
        $this->planned(['total' => '600'], $this->ownBooks);
        $row = $this->sees('treasury.plan', [$this->twoBooks, $this->ownBooks], ['currency' => 'KWD'])['blocks']['group']['rows'][0]['cells'];
        $this->assertSame(['100', '50'], [self::bare($row['planned']), self::bare($row['actual'])]);

        $this->takeIn($this->giveSource($this->accountOf($this->twoBooks, 'invented_cloud', ['name' => 'Invented teller']), $this->twoBooks, 'system', 'cloud-1'), 'resources', [['key' => 'srv-1', 'at' => '2026-06-01', 'kind' => 'server', 'name' => 'Invented server', 'state' => 'on', 'price_month' => '30', 'currency' => 'KWD', 'renews_on' => '2026-06-20', 'ends_on' => '2026-06-30']]);
        $budget = $this->planned(['measure' => 'paid_from_bank', 'total' => '1200'], $this->twoBooks);
        $june = ['start' => '2026-06-01', 'end' => '2026-06-30'];
        $bank = $this->sees('treasury.plan', $this->twoBooks, $june)['blocks']['plans']['rows'][1]['cells'];
        $this->assertSame(['100', '30'], [self::bare($bank['planned']), self::bare($bank['committed'])]);

        // Written while the company had one set of books: a service that names none is not said to be of these.
        $held = BudgetDesk::heldBy($budget);
        $ofOneBook = new HeldPlan($held->key, new PlanSubject((int) $this->twoBooks->id, (int) $this->books['gulf']->id, 'paid_from_bank', 'company', (string) $this->books['gulf']->id), $held->label, null, 'month', $held->startsOn, $held->endsOn, 'KWD', 80, true, null, [], $held->periods, $held->version, 1, $held->decidedOn);
        $line = app(PlanReading::class)->line($this->twoBooks, $ofOneBook, $june['start'], $june['end'], static fn (): bool => true);
        $this->assertSame(['0', 1, true], [self::plain($line->committed->money()->toDecimalString()), $line->unplaced, $line->committed->isEstimated()]);
    }

    #[Test]
    public function the_pages_of_advertising_and_of_clouds_measure_against_the_same_budget(): void
    {
        $this->advertisesDaily('2026-06-01', '2026-06-05', account: $this->sources($this->ownBooks)['ads']);
        $this->planned(['total' => '1200'], $this->ownBooks);
        $this->planned(['measure' => 'service_cost', 'total' => '2400'], $this->ownBooks);

        $tiles = array_column($this->sees('marketing.budget', $this->ownBooks, ['start' => '2026-06-01', 'end' => '2026-06-30'])['blocks']['pace']['tiles'], null, 'key');
        $this->assertSame('100', self::bare($tiles['planned']['value']), 'A company without books here has its budget on the page of advertising, too.');
        $this->assertSame(['200'], array_map(static fn (array $one): string => self::bare($one['cells']['budget']), $this->sees('technology.clouds', $this->ownBooks)['blocks']['budgets']['rows']));
    }

    #[Test]
    public function a_budget_with_tax_and_one_without_stand_apart_and_say_which_they_are(): void
    {
        $this->planned(['measure' => 'store_sales', 'total' => '1200']);
        $this->planned(['measure' => 'store_sales_net', 'total' => '1200'], $this->ownBooks);
        $told = $this->sees('treasury.plan', [$this->ours, $this->ownBooks]);

        $this->assertCount(2, $told['blocks']['plans']['rows']);
        $this->assertNotSame(...array_map(static fn (array $one): string => (string) json_encode($one['cells']['counted']), $told['blocks']['plans']['rows']));
        $this->assertArrayNotHasKey('group', $told['blocks'], 'What has tax in it and what has not is never added.');
    }

    #[Test]
    public function what_a_reader_may_not_see_is_counted_and_not_shown(): void
    {
        $this->planned(['measure' => 'operating_expenses', 'scope' => 'expense_category', 'member' => 'payroll', 'total' => '92400']);
        $this->assertSame('7700', self::bare($this->sees('treasury.plan')['blocks']['plans']['rows'][0]['cells']['planned']));

        $clerk = $this->userWith([P::ENTERPRISE_VIEW, P::STRATEGY_VIEW, P::ENTERPRISE_VIEW_TREASURY, P::FINANCE_VIEW, P::FINANCE_VIEW_EXPENSES], [$this->books['ours']->id]);
        $told = $this->sees('treasury.plan', by: $clerk);
        $this->assertArrayNotHasKey('plans', $told['blocks']);
        self::assertFigureNowhere('7700', $told);
        $this->assertStringContainsString('1', (string) json_encode($told['blocks']['to_know']['sentences']));
        $this->actingAs($this->stranger)->getJson('/api/v1/enterprise/views/treasury.plan?companies='.$this->ours->id)->assertNotFound();
    }

    #[Test]
    public function only_what_was_approved_is_a_limit_and_the_most_telling_one_is_told(): void
    {
        $draft = $this->writes(['total' => '1200', 'alert_at_percent' => 80, 'minds_the_pace' => true])->json('data');
        $this->advertised($this->of['ads'], 'c-1', '2026-06-02', '2026-06-02', ['spend' => '30']);
        $this->assertSame([], $this->limits());
        $this->assertArrayNotHasKey('plans', $this->sees('treasury.plan', with: ['start' => '2026-06-01', 'end' => '2026-06-30'])['blocks'], 'A plan nobody approved is measured against nothing.');

        $this->asksFor($draft)->assertOk();
        $this->answers($this->owner)->assertOk();
        // Ten of thirty days have passed: 30 of 100 are no faster than the days, 40 are.
        $this->assertSame([], $this->limits());
        $spent = fn (string $much) => $this->advertised($this->of['ads'], 'c-1', '2026-06-02', '2026-06-02', ['spend' => $much, 'at' => now()->toIso8601String()]);

        foreach (['40' => PassedLimit::PACE, '80' => PassedLimit::NEAR, '100' => PassedLimit::FULL] as $much => $limit) {
            $this->travel(1)->minutes();
            $spent((string) $much);
            $this->assertSame([$limit], $this->limits(), (string) $much);
        }
    }

    #[Test]
    public function an_outlook_is_kept_with_its_day_and_never_written_over_the_budget(): void
    {
        $this->advertisesDaily('2025-01-01', '2025-05-31');
        $this->advertisesDaily('2025-06-01', '2025-09-30', '13');
        $this->advertisesDaily('2025-10-01', '2025-12-31', '8');
        $this->advertisesDaily('2026-01-01', '2026-05-31');
        $budget = $this->planned();
        $was = $this->onTheOlderPage();
        $now = $this->goesTo($budget);

        $kinds = array_map(static fn (array $one): string => (string) json_encode($one['cells']['told']), $now['periods']['rows']);
        $this->assertStringContainsString('Happened', $kinds[4]);
        $this->assertStringContainsString('Worked out ahead', $kinds[5]);
        $this->assertStringContainsString('Worked out ahead', $kinds[11]);
        $this->assertSame('310', self::bare($now['periods']['rows'][4]['cells']['seen']));
        $this->assertNotNull($now['periods']['rows'][5]['cells']['lowest'], 'What is worked out ahead has a range where the past allows one.');
        $this->assertSame('1510', self::bare(array_column($now['at_a_glance']['tiles'], 'value', 'key')['actual']));

        $kept = $this->postJson($this->at($budget->id.'/outlooks'), ['amounts' => [['start' => '2026-07-01', 'amount' => '500']], 'why' => 'A fair in July.'])->assertCreated()->json('data');
        $this->assertSame(['by_hand', '500'], [$kept['periods'][6]['kind'], rtrim(rtrim($kept['periods'][6]['amount'], '0'), '.')]);
        $this->assertSame('2026-06-10', $kept['made_on']);
        $this->postJson($this->at($budget->id.'/outlooks'), ['amounts' => [['start' => '2026-02-01', 'amount' => '1']]])->assertUnprocessable();

        $this->assertSame($was, $this->onTheOlderPage());
        $this->assertSame('3600.000000', (string) BudgetVersion::query()->withoutGlobalScopes()->find($budget->id)->total);
        $this->assertSame('2026-06-10', $this->sees('treasury.outlook')['blocks']['outlooks']['rows'][0]['cells']['kept_on']);
        self::assertFigureNowhere('500', DB::table('audit_logs')->where('action', 'enterprise.budget.outlook_kept')->get(['context', 'changes'])->toArray());
        $this->actingAs($this->stranger)->getJson($this->at($budget->id.'/outlooks'))->assertNotFound();

        $this->expectException(QueryException::class);
        DB::table('budget_outlook_periods')->where('budget_outlook_id', $kept['id'])->update(['amount' => '1']);
    }

    #[Test]
    public function with_too_few_months_nothing_is_worked_out_ahead_and_it_is_said(): void
    {
        $this->advertisesDaily('2026-05-01', '2026-05-31');
        $budget = $this->planned();
        $now = $this->goesTo($budget);

        $this->assertSame('unavailable', $now['periods']['rows'][7]['cells']['seen']['state']);
        $this->assertSame('unavailable', array_column($now['at_a_glance']['tiles'], 'value', 'key')['seen']['state']);
    }

    #[Test]
    public function the_page_of_operations_has_what_is_spent_and_not_what_is_earned(): void
    {
        $this->planned();
        $this->planned(['measure' => 'store_sales', 'total' => '1200']);

        $this->assertCount(2, $this->sees('treasury.plan')['blocks']['plans']['rows']);
        $this->assertCount(1, $this->sees('excellence.plans')['blocks']['plans']['rows']);
    }

    /** @return array<string, array<string, mixed>> the parts of the page of where a budget is going */
    private function goesTo(BudgetVersion $budget): array
    {
        return array_column($this->actingAs($this->insider)->getJson($this->at($budget->id.'/outlooks'))->assertOk()->json('data.blocks'), null, 'key');
    }

    /** @return list<array{string, string}> what is bound and goes out, by kind and amount */
    private function bound(): array
    {
        $all = array_map(static fn (Commitment $one): array => [$one->kind, self::plain($one->amount->toDecimalString())], app(Commitments::class)->of($this->ours, '2026-08-31'));
        sort($all);

        return $all;
    }

    /** @return list<string> */
    private function limits(): array
    {
        return array_map(static fn (PassedLimit $one): string => $one->kind, app(Limits::class)->passed($this->ours, static fn (): bool => true));
    }
}
