<?php

declare(strict_types=1);

namespace Tests\Feature\Intelligence;

use App\Domain\Access\Permissions;
use App\Domain\Approvals\ApprovalOperation;
use App\Models\Approval;
use App\Models\AppSetting;
use App\Models\AuditLog;
use App\Models\CashFlowAssumption;
use App\Models\Company;
use App\Models\Product;
use App\Models\ReorderDecision;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\SignsInAfresh;
use Tests\TestCase;

/**
 * Planned cash and what to buy are decided on the gate every approval passes.
 *
 * What the two decisions do is pinned in `CashFlowPlanningAssumptionTest` and `ReorderDecisionTest`, which
 * were written before. Here is what the gate adds: a second person where the business asks for one, an
 * answer that holds only for what was asked, and what was decided before there was a gate.
 *
 * The product is the one of `ReorderDecisionTest`: with fifty on the shelf 46.774 are recommended, and with
 * ten on the shelf forty more.
 */
final class PlansAndPurchasesOnTheGateTest extends TestCase
{
    use RefreshDatabase;
    use SignsInAfresh;

    private const PLANS = '/api/v1/analytics/cash-flow/assumptions';

    private const BUY = '/api/v1/analytics/reorder/decisions';

    private const NEEDS = [
        Permissions::DASHBOARD_VIEW, Permissions::FINANCE_VIEW, Permissions::FINANCE_PLAN_CASH,
        Permissions::INVENTORY_VIEW, Permissions::SALES_VIEW, Permissions::INVENTORY_DECIDE_REORDER, Permissions::LEGAL_VIEW,
    ];

    private Company $company;

    private Company $other;

    private User $asks;

    private User $answers;

    private int $productId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(CarbonImmutable::parse('2026-07-15 09:00:00', 'Asia/Kuwait'));
        $this->seedPermissions();
        [, $this->company, $this->other] = $this->seedCompanies();
        $this->asks = $this->userWith(self::NEEDS, [$this->company->id]);
        $this->answers = $this->userWith(self::NEEDS, [$this->company->id]);
        $this->productId = $this->aProductWithSales();
    }

    // ── Planned cash ───────────────────────────────────────────────────────────────────────

    #[Test]
    public function one_person_decides_alone_where_nobody_else_is_asked_for(): void
    {
        $plan = $this->plan();

        self::assertSame(['pending', true, false], [$plan['waiting']['status'], $plan['waiting']['may_decide'], $plan['waiting']['needs_somebody_else']]);
        $this->answer($this->asks, $plan, 'approved')->assertOk()->assertJsonPath('data.waiting', null);

        $request = Approval::query()->findOrFail($plan['waiting']['id']);
        self::assertSame(['approved', $this->asks->id, 'planned_cash:'.$plan['id']], [$request->status, $request->decided_by, $request->consumption_reference]);
        self::assertSame(['approved', $request->id], [CashFlowAssumption::query()->findOrFail($plan['id'])->status, CashFlowAssumption::query()->findOrFail($plan['id'])->approval_id]);
        self::assertSame(1, AuditLog::query()->where('action', 'legal.approval.granted')->where('company_id', $this->company->id)->count());
    }

    #[Test]
    public function whoever_entered_a_plan_does_not_approve_it_where_two_people_are_asked_for(): void
    {
        $this->twoPeopleFor(ApprovalOperation::PLANNED_CASH_APPROVE);
        $plan = $this->plan();

        $this->answer($this->asks, $plan, 'approved')->assertUnprocessable()->assertJsonPath('problems', ['needs_a_second_person']);
        self::assertSame('proposed', CashFlowAssumption::query()->findOrFail($plan['id'])->status);

        $this->answer($this->answers, $plan, 'approved', ['note' => 'Agreed'])->assertOk()
            ->assertJsonPath('data.decided_by', $this->answers->name)->assertJsonPath('data.decision_note', 'Agreed');
    }

    #[Test]
    public function an_answer_to_other_figures_is_refused_with_both_fingerprints(): void
    {
        $plan = $this->plan();
        $seen = str_repeat('a', 64);

        $this->answer($this->answers, $plan, 'approved', ['seen_digest' => $seen])->assertUnprocessable()
            ->assertJsonPath('problems', ['digest_mismatch'])->assertJsonPath('seen_digest', $seen)
            ->assertJsonPath('payload_digest', $plan['waiting']['payload_digest']);

        // The plan changed under its request, which nothing on this platform does.
        DB::table('cash_flow_assumptions')->where('id', $plan['id'])->update(['amount' => '9000']);
        $this->answer($this->answers, $plan, 'approved')->assertUnprocessable()->assertJsonPath('problems', ['changed_since_it_was_asked']);
        self::assertSame('proposed', CashFlowAssumption::query()->findOrFail($plan['id'])->status);
    }

    #[Test]
    public function plans_from_before_the_gate_are_read_counted_and_decided_as_they_were(): void
    {
        [$counted, $open] = array_map(fn (string $status): CashFlowAssumption => CashFlowAssumption::query()->create([
            'company_id' => $this->company->id, 'direction' => 'outflow', 'label' => 'Loan', 'amount' => '500', 'currency' => 'KWD',
            'expected_on' => '2026-07-20', 'status' => $status, 'created_by' => $this->asks->id,
        ]), ['approved', 'proposed']);

        $rows = array_column($this->callAs($this->asks, 'GET', self::PLANS)->assertOk()->json('data'), null, 'id');
        self::assertSame([true, null], [$rows[$counted->id]['counted_in_the_statement'], $rows[$counted->id]['waiting']]);

        $this->callAs($this->asks, 'PATCH', self::PLANS.'/'.$open->id, ['status' => 'approved'])->assertOk()->assertJsonPath('data.counted_in_the_statement', true);
        $this->callAs($this->asks, 'PATCH', self::PLANS.'/'.$counted->id, ['status' => 'withdrawn'])->assertOk()->assertJsonPath('data.counted_in_the_statement', false);
    }

    // ── What to buy ────────────────────────────────────────────────────────────────────────

    #[Test]
    public function a_purchase_waits_for_the_second_person_and_is_approved_for_what_was_asked(): void
    {
        $this->twoPeopleFor(ApprovalOperation::REORDER_APPROVE);

        $first = $this->buy($this->asks, ['status' => 'approved'])->assertStatus(202)->assertJsonPath('data.decision', null)->json('data.waiting');
        self::assertSame('46.774', $first['asked']['quantity']);
        self::assertSame(0, ReorderDecision::query()->count(), 'nothing stands before somebody else has answered');

        // The shelf empties, and it is asked for again.
        DB::table('inventory_balances')->update(['quantity' => '10', 'available_quantity' => '10']);
        $second = $this->buy($this->asks, ['status' => 'approved'])->assertStatus(202)->json('data.waiting');
        self::assertSame(['86.774', 'superseded'], [$second['asked']['quantity'], Approval::query()->findOrFail($first['id'])->status]);

        $this->buy($this->answers, ['status' => 'approved', 'seen_digest' => $first['payload_digest']])->assertUnprocessable()
            ->assertJsonPath('seen_digest', $first['payload_digest'])->assertJsonPath('payload_digest', $second['payload_digest']);
        self::assertSame(0, ReorderDecision::query()->count());

        $this->buy($this->answers, ['status' => 'approved', 'seen_digest' => $second['payload_digest']])->assertCreated()
            ->assertJsonPath('data.decision.decided_against.quantity', '86.774')->assertJsonPath('data.decision.decided_by_name', $this->answers->name);
    }

    #[Test]
    public function an_approval_to_buy_is_used_once_and_for_its_own_quantity(): void
    {
        $this->twoPeopleFor(ApprovalOperation::REORDER_APPROVE);
        $asked = $this->buy($this->asks, ['status' => 'approved'])->json('data.waiting');
        $this->buy($this->answers, ['status' => 'approved', 'seen_digest' => $asked['payload_digest']])->assertCreated();

        // Of another quantity nobody else has said anything, and what stands is not used up by asking.
        DB::table('inventory_balances')->update(['quantity' => '10', 'available_quantity' => '10']);
        $this->buy($this->asks, ['status' => 'ordered', 'against_quantity' => '86.774'])->assertStatus(202)->assertJsonPath('data.decision.status', 'approved');
        $this->buy($this->asks, ['status' => 'cleared'])->assertOk()->assertJsonPath('data.decision.status', 'approved');

        $this->buy($this->asks, ['status' => 'ordered', 'reference' => 'LOCAL-1'])->assertCreated()->assertJsonPath('data.decision.decided_against.quantity', '46.774');
        self::assertSame('product:'.$this->productId, Approval::query()->findOrFail($asked['id'])->consumption_reference);

        // The second order rests on nothing yet.
        $this->buy($this->asks, ['status' => 'ordered'])->assertStatus(202);
        self::assertSame(['approved', 'ordered'], ReorderDecision::query()->orderBy('id')->pluck('status')->all());
    }

    #[Test]
    public function the_list_of_approvals_answers_what_the_page_asked(): void
    {
        $this->twoPeopleFor(ApprovalOperation::REORDER_APPROVE);
        $asked = $this->buy($this->asks, ['status' => 'approved'])->json('data.waiting');

        $this->callAs($this->answers, 'POST', "/api/v1/legal/approvals/{$asked['id']}/approval", ['seen_digest' => $asked['payload_digest']])->assertOk();

        self::assertSame([['approved', '46.774000', $asked['id']]], ReorderDecision::query()->get()->map(
            static fn (ReorderDecision $one): array => [$one->status, (string) $one->quantity, $one->approval_id],
        )->all());
    }

    // ── Whose they are ─────────────────────────────────────────────────────────────────────

    #[Test]
    public function nobody_answers_for_a_company_they_were_not_given(): void
    {
        $this->twoPeopleFor(ApprovalOperation::PLANNED_CASH_APPROVE, ApprovalOperation::REORDER_APPROVE);
        $stranger = $this->userWith(self::NEEDS, [$this->other->id]);
        $plan = $this->plan();
        $asked = $this->buy($this->asks, ['status' => 'approved'])->json('data.waiting');

        $this->answer($stranger, $plan, 'approved')->assertNotFound();
        $this->buy($stranger, ['status' => 'approved', 'seen_digest' => $asked['payload_digest']])->assertForbidden();
        $this->callAs($stranger, 'POST', "/api/v1/legal/approvals/{$asked['id']}/approval", ['seen_digest' => $asked['payload_digest']])->assertNotFound();

        self::assertSame(2, Approval::query()->withoutGlobalScopes()->where('status', Approval::PENDING)->count());
        self::assertSame(0, ReorderDecision::query()->count());
    }

    #[Test]
    public function a_plan_that_was_decided_is_answered_like_one_that_is_nobodys_business(): void
    {
        $plan = $this->plan();
        $this->answer($this->asks, $plan, 'approved')->assertOk();

        // A moment later than somebody else, and somebody of another company: neither can tell which it was.
        $late = $this->answer($this->answers, $plan, 'approved')->assertNotFound()->json();
        $stranger = $this->answer($this->userWith(self::NEEDS, [$this->other->id]), $plan, 'approved')->assertNotFound()->json();

        self::assertSame('This plan was not found, or it has been decided already.', $late['message']);
        self::assertSame($late, $stranger);
    }

    #[Test]
    public function a_reader_who_may_not_decide_sees_that_something_waits_and_not_what(): void
    {
        $this->twoPeopleFor(ApprovalOperation::REORDER_APPROVE);
        $this->buy($this->asks, ['status' => 'approved', 'note' => 'The price goes up in August'])->assertStatus(202);
        $reader = $this->userWith([Permissions::DASHBOARD_VIEW, Permissions::INVENTORY_VIEW], [$this->company->id]);

        $waiting = $this->callAs($reader, 'GET', '/api/v1/analytics/reorder?products[]='.$this->productId)->assertOk()->json('data.0.waiting');

        self::assertSame(['pending', null, null, false], [$waiting['status'], $waiting['asked'], $waiting['request_note'], $waiting['may_decide']]);
    }

    #[Test]
    public function either_decision_asks_for_the_password_again(): void
    {
        $plan = $this->plan();

        $this->callAs($this->asks, 'PATCH', self::PLANS.'/'.$plan['id'], ['status' => 'approved'], freshPassword: false)
            ->assertForbidden()->assertJsonPath('error', 'reauth_required');
        $this->callAs($this->asks, 'POST', self::BUY, ['company' => $this->company->id, 'product' => $this->productId, 'status' => 'approved'], freshPassword: false)
            ->assertForbidden()->assertJsonPath('error', 'reauth_required');

        self::assertSame(['proposed', 0], [CashFlowAssumption::query()->findOrFail($plan['id'])->status, ReorderDecision::query()->count()]);
    }

    // ── Fixture ────────────────────────────────────────────────────────────────────────────

    private function twoPeopleFor(string ...$operations): void
    {
        AppSetting::set(ApprovalOperation::SECOND_PERSON_SETTING, $operations, 'legal', false, $this->asks->id);
    }

    /** @return array<string, mixed> the plan as the page has it, with the request that waits */
    private function plan(): array
    {
        return $this->callAs($this->asks, 'POST', self::PLANS, [
            'company' => $this->company->id, 'direction' => 'outflow', 'label' => 'Loan instalment',
            'amount' => '5000', 'amount_currency' => 'KWD', 'expected_on' => '2026-07-20',
        ])->assertCreated()->json('data');
    }

    /**
     * @param  array<string, mixed>  $plan
     * @param  array<string, mixed>  $more
     */
    private function answer(User $by, array $plan, string $status, array $more = []): TestResponse
    {
        return $this->callAs($by, 'PATCH', self::PLANS.'/'.$plan['id'], ['status' => $status, 'seen_digest' => $plan['waiting']['payload_digest'], ...$more]);
    }

    /** @param  array<string, mixed>  $body */
    private function buy(User $by, array $body): TestResponse
    {
        // One after the other: what stands is the latest entry.
        $this->travel(1)->minutes();

        return $this->callAs($by, 'POST', self::BUY, ['company' => $this->company->id, 'product' => $this->productId, ...$body]);
    }

    private function aProductWithSales(): int
    {
        $of = ['odoo_connection_id' => $this->company->odoo_connection_id, 'synced_at' => now(), 'created_at' => now(), 'updated_at' => now()];
        $order = [...$of, 'company_id' => $this->company->id, 'currency_code' => 'KWD', 'company_currency_code' => 'KWD', 'amount_untaxed' => '0', 'amount_tax' => '0', 'amount_total' => '0'];
        $line = [...$of, 'company_id' => $this->company->id, 'currency_code' => 'KWD', 'name' => 'Line', 'discount' => '0', 'price_subtotal' => '0', 'price_total' => '0', 'price_tax' => '0'];

        $id = (int) Product::query()->create([
            'odoo_connection_id' => $this->company->odoo_connection_id, 'odoo_id' => 601, 'name' => 'Amoxicillin 500mg', 'product_type' => 'consu',
            'is_storable' => true, 'uom_name' => 'Units', 'list_price' => '3.000', 'standard_price' => '1.500', 'currency_code' => 'KWD', 'active' => true, 'synced_at' => now(),
        ])->id;

        DB::table('inventory_balances')->insert([
            ...$of, 'odoo_id' => 3001, 'company_id' => $this->company->id, 'product_id' => $id, 'product_odoo_id' => 601, 'location_odoo_id' => 8,
            'location_usage' => 'internal', 'quantity' => '50', 'reserved_quantity' => '0', 'available_quantity' => '50',
        ]);

        for ($month = 0; $month < 24; $month++) {
            $at = CarbonImmutable::parse('2026-06-01 10:00', 'Asia/Kuwait')->subMonthsNoOverflow($month)->toDateTimeString();
            $sale = DB::table('sales_orders')->insertGetId([
                ...$order, 'odoo_id' => 9000 + $month, 'name' => 'SO/'.$month, 'partner_odoo_id' => 500, 'commercial_partner_odoo_id' => 500, 'partner_name' => 'Clinic',
                'date_order' => $at, 'state' => 'sale', 'invoice_status' => 'invoiced', 'delivery_status' => 'full',
            ]);
            DB::table('sales_order_items')->insert([
                ...$line, 'odoo_id' => 90000 + $month, 'sales_order_id' => $sale, 'order_odoo_id' => 9000 + $month, 'product_id' => $id, 'product_odoo_id' => 601,
                'product_uom_qty' => '300', 'qty_delivered' => '300', 'qty_invoiced' => '300', 'price_unit' => '3.000', 'sequence' => 10, 'order_date' => $at,
            ]);
        }

        $supplier = DB::table('partners')->insertGetId([
            'odoo_connection_id' => $this->company->odoo_connection_id, 'odoo_id' => 700, 'name' => 'Wholesaler 700', 'is_company' => true, 'is_supplier' => true,
            'supplier_rank' => 2, 'active' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $purchase = DB::table('purchase_orders')->insertGetId([
            ...$order, 'odoo_id' => 4001, 'name' => 'PO/4001', 'partner_id' => $supplier, 'partner_odoo_id' => 700, 'partner_name' => 'Wholesaler 700',
            'date_order' => '2026-05-01 10:00:00', 'state' => 'purchase',
        ]);
        DB::table('purchase_order_items')->insert([
            ...$line, 'odoo_id' => 40010, 'purchase_order_id' => $purchase, 'order_odoo_id' => 4001, 'product_id' => $id, 'product_odoo_id' => 601,
            'product_qty' => '100', 'qty_received' => '100', 'qty_invoiced' => '100', 'price_unit' => '1.500', 'order_date' => '2026-05-01 10:00:00',
        ]);
        DB::table('shipments')->insert([
            ...$of, 'odoo_id' => 9001, 'company_id' => $this->company->id, 'name' => 'WH/IN/4001', 'picking_type_code' => 'incoming', 'state' => 'done',
            'scheduled_date' => '2026-05-01 10:00:00', 'date_done' => '2026-05-11 10:00:00', 'purchase_order_odoo_id' => 4001,
        ]);

        return $id;
    }
}
