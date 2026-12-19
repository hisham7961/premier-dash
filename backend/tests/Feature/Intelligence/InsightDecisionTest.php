<?php

declare(strict_types=1);

namespace Tests\Feature\Intelligence;

use App\Domain\Access\Permissions;
use App\Models\InsightDecision;
use App\Models\Product;
use App\Models\SalesOrder;
use App\Models\SalesOrderItem;
use App\Models\SyncCheckpoint;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * V3 §39's decision workspace: *"Allow owners to dismiss, save, or mark insights for follow-up."*
 *
 * Insights are computed on every request and stored nowhere, which is what makes them
 * reproducible — and what makes a decision about one awkward. There is no row to attach a
 * dismissal to, so the decision attaches to the finding's *identity*: its kind, its subject, the
 * companies it was computed for and the period it covers. Everything here is about that identity
 * behaving the way an owner would expect:
 *
 * - dismissing this month's finding does not silence next month's;
 * - dismissing one customer's concentration says nothing about another's;
 * - one reader's decisions are invisible to the next, including the fact that they exist.
 *
 * The figures are deliberately not stored. A saved finding re-measures when it is opened, so a
 * screen can never show a number that was true in October under a heading that says December.
 */
final class InsightDecisionTest extends TestCase
{
    use RefreshDatabase;

    private int $connectionId;

    private int $companyId;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedPermissions();

        [$connection, $first] = $this->seedCompanies();
        $this->connectionId = $connection->id;
        $this->companyId = $first->id;

        $this->product = Product::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => 911,
            'company_id' => null,
            'name' => 'Saline 500ml',
            'default_code' => 'SKU-911',
            'product_type' => 'consu',
            'is_storable' => true,
            'uom_name' => 'Units',
            'list_price' => '5.000',
            'standard_price' => '3.000',
            'currency_code' => 'KWD',
            'active' => true,
            'synced_at' => now(),
        ]);
    }

    private function sales(string $date, string $net, int $partner = 501, string $name = 'Gulf Trading'): void
    {
        static $n = 0;
        $n++;

        $order = SalesOrder::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => 7000 + $n,
            'company_id' => $this->companyId,
            'name' => 'SO/'.(7000 + $n),
            'partner_odoo_id' => $partner,
            'commercial_partner_odoo_id' => $partner,
            'partner_name' => $name,
            'date_order' => $date.' 09:00:00',
            'state' => 'sale',
            'invoice_status' => 'invoiced',
            'delivery_status' => 'full',
            'currency_code' => 'KWD',
            'company_currency_code' => 'KWD',
            'amount_untaxed' => $net,
            'amount_tax' => '0',
            'amount_total' => $net,
            'synced_at' => now(),
        ]);

        SalesOrderItem::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => 80000 + $n,
            'sales_order_id' => $order->id,
            'order_odoo_id' => $order->odoo_id,
            'company_id' => $this->companyId,
            'product_id' => $this->product->id,
            'product_odoo_id' => $this->product->odoo_id,
            'name' => $this->product->name,
            'product_uom_qty' => '1',
            'qty_delivered' => '1',
            'qty_invoiced' => '1',
            'price_unit' => $net,
            'discount' => '0',
            'price_subtotal' => $net,
            'price_tax' => '0',
            'price_total' => $net,
            'purchase_price' => '3.000',
            'currency_code' => 'KWD',
            'sequence' => 10,
            'order_date' => $order->date_order,
            'synced_at' => now(),
        ]);
    }

    private function synced(string $when = '-10 minutes'): void
    {
        SyncCheckpoint::query()->updateOrCreate(
            ['odoo_connection_id' => $this->connectionId, 'company_id' => $this->companyId, 'step_key' => 'sale.order'],
            ['model' => 'sale.order', 'last_success_at' => now()->modify($when)],
        );
    }

    /** A fall in revenue and a single-customer concentration, both inside the window below. */
    private function aPeriodWithFindings(): void
    {
        $this->synced();
        $this->sales('2026-06-05', '1000.000');
        $this->sales('2026-06-15', '700.000');
    }

    private const WINDOW = '?start=2026-06-11&end=2026-06-20';

    /** @return array<string, mixed> */
    private function finding(string $kind, array $data): array
    {
        $found = collect($data)->firstWhere('kind', $kind);

        $this->assertNotNull($found, 'no '.$kind.' in '.json_encode(array_column($data, 'kind')));

        return $found;
    }

    // ------------------------------------------------------------------ the shape §39 asks for

    #[Test]
    public function a_finding_carries_the_eight_things_section_39_asks_for(): void
    {
        $this->aPeriodWithFindings();

        $response = $this->actingAs($this->userWithEverything([$this->companyId]))
            ->getJson('/api/v1/insights'.self::WINDOW)
            ->assertOk();

        $shift = $this->finding('revenue_shift', $response->json('data'));

        // 1. Company, by name and not only by id: a reader looking at a combined scope cannot
        //    check a figure they cannot attribute.
        $this->assertSame([['id' => $this->companyId, 'name' => 'First Company']], $shift['companies']);

        // 2. Connection. Two companies of one name on two Odoo databases are two businesses.
        $this->assertSame([['id' => $this->connectionId, 'name' => 'Test']], $shift['connections']);

        // 3. The relevant period, which here is the window that was asked for.
        $this->assertSame(['start' => '2026-06-11', 'end' => '2026-06-20'], $shift['period']);

        // 4. Measured evidence, with the arithmetic attached.
        $this->assertSame('700.000 KWD', $shift['figures']['current']);
        $this->assertSame('1,000.000 KWD', $shift['figures']['previous']);
        $this->assertNotNull($shift['method']);

        // 5. Severity.
        $this->assertSame('urgent', $shift['severity']);

        // 6. A possible management action - a next step, never a cause.
        $this->assertNotNull($shift['action']);
        $this->assertStringContainsString('sales over time', $shift['action']);

        // 7. The source report, resolved through the catalogue so the label is the report's own.
        $this->assertSame('sales_over_time', $shift['report']['id']);
        $this->assertNotEmpty($shift['report']['label']);

        // 8. What the finding cannot tell you, stated by the detector that knows.
        $this->assertNotEmpty($shift['limitations']);
        $this->assertStringContainsString('confirmed sales orders', implode(' ', $shift['limitations']));
    }

    #[Test]
    public function the_action_and_the_limitations_are_in_the_readers_language(): void
    {
        $this->aPeriodWithFindings();

        $response = $this->actingAs($this->userWithEverything([$this->companyId]))
            ->withHeader('X-Locale', 'ar')
            ->getJson('/api/v1/insights'.self::WINDOW)
            ->assertOk();

        $shift = $this->finding('revenue_shift', $response->json('data'));

        $this->assertMatchesRegularExpression('/\p{Arabic}/u', $shift['action']);
        $this->assertMatchesRegularExpression('/\p{Arabic}/u', $shift['limitations'][0]);
        $this->assertMatchesRegularExpression('/\p{Arabic}/u', $shift['report']['label']);
    }

    #[Test]
    public function a_concentration_finding_names_the_customer_as_its_subject(): void
    {
        $this->aPeriodWithFindings();

        $response = $this->actingAs($this->userWithEverything([$this->companyId]))
            ->getJson('/api/v1/insights'.self::WINDOW)
            ->assertOk();

        // The subject is what makes two findings of one kind two findings. Without it a reader
        // who files one customer's concentration has filed every customer's.
        $this->assertSame($this->connectionId.':501', $this->finding('customer_concentration', $response->json('data'))['subject']);
        $this->assertNull($this->finding('revenue_shift', $response->json('data'))['subject']);
    }

    // ------------------------------------------------------------------------- dismiss and undo

    /** @return array{0: User, 1: array<string, mixed>} */
    private function aReaderWithAFinding(): array
    {
        $this->aPeriodWithFindings();

        $user = $this->userWithEverything([$this->companyId]);

        $response = $this->actingAs($user)
            ->getJson('/api/v1/insights'.self::WINDOW)
            ->assertOk();

        return [$user, $this->finding('revenue_shift', $response->json('data'))];
    }

    /** @return array<string, mixed> */
    private function decision(array $finding, string $state, array $extra = []): array
    {
        return array_merge([
            'kind' => $finding['kind'],
            'subject' => $finding['subject'],
            'state' => $state,
            'period_start' => $finding['period']['start'],
            'period_end' => $finding['period']['end'],
            'companies' => array_column($finding['companies'], 'id'),
        ], $extra);
    }

    #[Test]
    public function a_dismissed_finding_is_not_shown_again_but_is_still_counted(): void
    {
        [$user, $shift] = $this->aReaderWithAFinding();

        $this->actingAs($user)
            ->postJson('/api/v1/insights/decisions', $this->decision($shift, 'dismissed'))
            ->assertCreated()
            ->assertJsonPath('data.state', 'dismissed')
            ->assertJsonPath('data.fingerprint', $shift['fingerprint']);

        $after = $this->actingAs($user)->getJson('/api/v1/insights'.self::WINDOW)->assertOk();

        $this->assertNull(collect($after->json('data'))->firstWhere('kind', 'revenue_shift'));
        // Hidden, not forgotten: the period still found it, and the screen can say so.
        $this->assertSame(1, $after->json('meta.dismissed'));
        $this->assertSame(1, $after->json('meta.counts.urgent'));
        $this->assertSame(2, $after->json('meta.found.urgent'));
    }

    #[Test]
    public function a_reader_can_ask_for_what_they_have_dismissed(): void
    {
        [$user, $shift] = $this->aReaderWithAFinding();

        $this->actingAs($user)
            ->postJson('/api/v1/insights/decisions', $this->decision($shift, 'dismissed', ['note' => 'Expected, we closed for Eid.']))
            ->assertCreated();

        $back = $this->actingAs($user)
            ->getJson('/api/v1/insights'.self::WINDOW.'&include_dismissed=1')
            ->assertOk();

        $shown = $this->finding('revenue_shift', $back->json('data'));

        $this->assertSame('dismissed', $shown['decision']['state']);
        $this->assertSame('Expected, we closed for Eid.', $shown['decision']['note']);
        $this->assertNotNull($shown['decision']['decided_at']);
    }

    #[Test]
    public function undoing_a_decision_shows_the_finding_again(): void
    {
        [$user, $shift] = $this->aReaderWithAFinding();

        $created = $this->actingAs($user)
            ->postJson('/api/v1/insights/decisions', $this->decision($shift, 'dismissed'))
            ->assertCreated();

        $this->actingAs($user)
            ->deleteJson('/api/v1/insights/decisions/'.$created->json('data.id'))
            ->assertNoContent();

        $after = $this->actingAs($user)->getJson('/api/v1/insights'.self::WINDOW)->assertOk();

        $this->assertNotNull(collect($after->json('data'))->firstWhere('kind', 'revenue_shift'));
        $this->assertSame(0, $after->json('meta.dismissed'));
        $this->assertDatabaseCount('insight_decisions', 0);
    }

    #[Test]
    public function changing_a_decision_replaces_it_rather_than_filing_a_second(): void
    {
        [$user, $shift] = $this->aReaderWithAFinding();

        $first = $this->actingAs($user)
            ->postJson('/api/v1/insights/decisions', $this->decision($shift, 'dismissed'))
            ->assertCreated();

        $second = $this->actingAs($user)
            ->postJson('/api/v1/insights/decisions', $this->decision($shift, 'follow_up', ['follow_up_on' => '2026-07-01']))
            ->assertCreated();

        $this->assertSame($first->json('data.id'), $second->json('data.id'));
        $this->assertSame('follow_up', $second->json('data.state'));
        $this->assertSame('2026-07-01', $second->json('data.follow_up_on'));
        $this->assertDatabaseCount('insight_decisions', 1);
    }

    #[Test]
    public function a_dismissal_does_not_keep_a_follow_up_date(): void
    {
        [$user, $shift] = $this->aReaderWithAFinding();

        // A client that sends a date with a dismissal has made a harmless mistake. The request is
        // honoured and the stored row is what has to be right, because a dismissal with a date in
        // it would surface in the follow-up list the reader just said they were done with.
        $this->actingAs($user)
            ->postJson('/api/v1/insights/decisions', $this->decision($shift, 'dismissed', ['follow_up_on' => '2026-07-01']))
            ->assertCreated()
            ->assertJsonPath('data.follow_up_on', null);
    }

    // ------------------------------------------------------------------------------- the identity

    #[Test]
    public function a_dismissal_in_one_period_does_not_silence_the_next(): void
    {
        [$user, $shift] = $this->aReaderWithAFinding();

        $this->actingAs($user)
            ->postJson('/api/v1/insights/decisions', $this->decision($shift, 'dismissed'))
            ->assertCreated();

        // The same kind, the same companies, a different fortnight. A dismissal is "I have seen
        // this", not "never tell me this again", so the next period reports it afresh.
        $this->sales('2026-07-05', '1000.000');
        $this->sales('2026-07-15', '600.000');

        $next = $this->actingAs($user)
            ->getJson('/api/v1/insights?start=2026-07-11&end=2026-07-20')
            ->assertOk();

        $this->assertNotNull(collect($next->json('data'))->firstWhere('kind', 'revenue_shift'));
        $this->assertSame(0, $next->json('meta.dismissed'));
    }

    #[Test]
    public function one_readers_dismissal_does_not_hide_another_readers_finding(): void
    {
        [$user, $shift] = $this->aReaderWithAFinding();

        $this->actingAs($user)
            ->postJson('/api/v1/insights/decisions', $this->decision($shift, 'dismissed'))
            ->assertCreated();

        $colleague = $this->userWithEverything([$this->companyId]);

        $theirs = $this->actingAs($colleague)->getJson('/api/v1/insights'.self::WINDOW)->assertOk();

        $this->assertNotNull(collect($theirs->json('data'))->firstWhere('kind', 'revenue_shift'));
        $this->assertSame(0, $theirs->json('meta.dismissed'));
    }

    #[Test]
    public function one_readers_decision_cannot_be_undone_by_another(): void
    {
        [$user, $shift] = $this->aReaderWithAFinding();

        $created = $this->actingAs($user)
            ->postJson('/api/v1/insights/decisions', $this->decision($shift, 'saved'))
            ->assertCreated();

        $colleague = $this->userWithEverything([$this->companyId]);

        // A 404 rather than a 403: confirming that the row exists is itself a disclosure, and
        // there is nothing for a reader to learn about what a colleague has filed.
        $this->actingAs($colleague)
            ->deleteJson('/api/v1/insights/decisions/'.$created->json('data.id'))
            ->assertNotFound();

        $this->assertDatabaseCount('insight_decisions', 1);
    }

    // ------------------------------------------------------------------------------ the workspace

    #[Test]
    public function the_workspace_holds_what_was_saved_and_what_is_due(): void
    {
        [$user, $shift] = $this->aReaderWithAFinding();

        $this->actingAs($user)
            ->postJson('/api/v1/insights/decisions', $this->decision($shift, 'saved', ['note' => 'Raise at the Sunday meeting.']))
            ->assertCreated();

        $response = $this->actingAs($user)->getJson('/api/v1/insights/decisions')->assertOk();

        $this->assertCount(1, $response->json('data'));
        $this->assertSame('revenue_shift', $response->json('data.0.kind'));
        $this->assertSame('Raise at the Sunday meeting.', $response->json('data.0.note'));
        $this->assertSame(['start' => '2026-06-11', 'end' => '2026-06-20'], $response->json('data.0.period'));
        $this->assertSame([$this->companyId], $response->json('data.0.companies'));
        $this->assertSame(1, $response->json('meta.counts.saved'));
        $this->assertSame(0, $response->json('meta.counts.follow_up'));
        // The workspace stores an identity and not a figure, and says so rather than leaving a
        // reader to assume the numbers were frozen when they filed it.
        $this->assertNotEmpty($response->json('meta.note'));
    }

    #[Test]
    public function the_workspace_leaves_dismissals_out_unless_they_are_asked_for(): void
    {
        [$user, $shift] = $this->aReaderWithAFinding();

        $this->actingAs($user)
            ->postJson('/api/v1/insights/decisions', $this->decision($shift, 'dismissed'))
            ->assertCreated();

        // A list of everything a person has ever acknowledged is not a workspace.
        $this->assertSame([], $this->actingAs($user)->getJson('/api/v1/insights/decisions')->assertOk()->json('data'));

        $asked = $this->actingAs($user)
            ->getJson('/api/v1/insights/decisions?state=dismissed')
            ->assertOk();

        $this->assertCount(1, $asked->json('data'));
    }

    #[Test]
    public function a_dated_follow_up_sorts_before_an_undated_one(): void
    {
        [$user, $shift] = $this->aReaderWithAFinding();

        $this->actingAs($user)
            ->postJson('/api/v1/insights/decisions', $this->decision($shift, 'follow_up'))
            ->assertCreated();

        $concentration = $this->finding(
            'customer_concentration',
            $this->actingAs($user)->getJson('/api/v1/insights'.self::WINDOW)->assertOk()->json('data'),
        );

        $this->actingAs($user)
            ->postJson('/api/v1/insights/decisions', $this->decision($concentration, 'follow_up', ['follow_up_on' => '2026-07-01']))
            ->assertCreated();

        $rows = $this->actingAs($user)->getJson('/api/v1/insights/decisions')->assertOk()->json('data');

        // What is due on a date comes first; what was marked for follow-up without one is a
        // standing item and waits below it.
        $this->assertSame('customer_concentration', $rows[0]['kind']);
        $this->assertSame('2026-07-01', $rows[0]['follow_up_on']);
        $this->assertSame('revenue_shift', $rows[1]['kind']);
        $this->assertNull($rows[1]['follow_up_on']);
        $this->assertSame(2, $this->actingAs($user)->getJson('/api/v1/insights/decisions')->json('meta.counts.follow_up'));
    }

    #[Test]
    public function one_readers_workspace_does_not_hold_anothers(): void
    {
        [$user, $shift] = $this->aReaderWithAFinding();

        $this->actingAs($user)
            ->postJson('/api/v1/insights/decisions', $this->decision($shift, 'saved'))
            ->assertCreated();

        $colleague = $this->userWithEverything([$this->companyId]);

        $this->assertSame([], $this->actingAs($colleague)->getJson('/api/v1/insights/decisions')->assertOk()->json('data'));
    }

    // -------------------------------------------------------------------------------- refusals

    #[Test]
    public function the_workspace_needs_the_dashboard_permission(): void
    {
        $user = $this->userWith([Permissions::SALES_VIEW], [$this->companyId]);

        $this->actingAs($user)->getJson('/api/v1/insights/decisions')->assertForbidden();
        $this->actingAs($user)->postJson('/api/v1/insights/decisions', [])->assertForbidden();
    }

    #[Test]
    public function a_decision_about_a_check_this_platform_does_not_run_is_refused(): void
    {
        $user = $this->userWithEverything([$this->companyId]);

        $response = $this->actingAs($user)->postJson('/api/v1/insights/decisions', [
            'kind' => 'revenue_will_double',
            'state' => 'saved',
            'period_start' => '2026-06-11',
            'period_end' => '2026-06-20',
            'companies' => [$this->companyId],
        ])->assertStatus(422);

        $this->assertStringContainsString('not a check this platform runs', $response->json('errors.kind.0'));
        $this->assertDatabaseCount('insight_decisions', 0);
    }

    #[Test]
    public function a_decision_naming_a_company_outside_this_readers_scope_is_refused(): void
    {
        [, , $second] = $this->seedCompanies();

        $user = $this->userWithEverything([$this->companyId]);

        $response = $this->actingAs($user)->postJson('/api/v1/insights/decisions', [
            'kind' => 'revenue_shift',
            'state' => 'saved',
            'period_start' => '2026-06-11',
            'period_end' => '2026-06-20',
            'companies' => [$second->id],
        ])->assertStatus(422);

        // One flat key: a validation error for `companies.0` is not a nested path, and reading it
        // as one is how a test asserts against null and passes.
        $this->assertStringContainsString('not in the scope', $response->json('errors')['companies.0'][0]);
        $this->assertDatabaseCount('insight_decisions', 0);
    }

    /**
     * §39's workspace holds the identity of a finding and measures its figures again on opening.
     * The identity of several kinds is a record's id — a product for excess stock, a customer for
     * inactivity — and an id names nothing a reader recognises. "Excess stock / 56" was what the
     * workspace showed before the name came with it.
     */
    #[Test]
    public function a_saved_finding_about_a_record_is_shown_by_that_records_name(): void
    {
        $user = $this->userWithEverything([$this->companyId]);

        $product = Product::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => 912,
            'company_id' => null,
            'name' => 'Zenith Gauze Roll 60 Caps',
            'default_code' => 'SKU-912',
            'product_type' => 'consu',
            'is_storable' => true,
            'uom_name' => 'Units',
        ]);

        InsightDecision::query()->create([
            'user_id' => $user->id,
            'fingerprint' => str_repeat('a', 64),
            'kind' => 'excess_inventory',
            'subject' => (string) $product->id,
            'period_start' => '2026-06-11',
            'period_end' => '2026-06-20',
            'company_ids' => [$this->companyId],
            'state' => InsightDecision::SAVED,
        ]);

        $row = $this->actingAs($user)->getJson('/api/v1/insights/decisions')
            ->assertOk()
            ->json('data.0');

        self::assertSame((string) $product->id, $row['subject']);
        self::assertSame('Zenith Gauze Roll 60 Caps', $row['subject_name']);
    }

    /**
     * A subject that is not a record, or a record the reader may no longer see, carries no name.
     * The screen then shows nothing rather than a bare number, which is the honest answer: the
     * decision is still the reader's, and its identity is still what it was.
     */
    #[Test]
    public function a_subject_with_no_record_behind_it_is_left_without_a_name(): void
    {
        $user = $this->userWithEverything([$this->companyId]);

        foreach ([['revenue_shift', null], ['excess_inventory', '999999']] as $i => [$kind, $subject]) {
            InsightDecision::query()->create([
                'user_id' => $user->id,
                'fingerprint' => str_repeat((string) $i, 64),
                'kind' => $kind,
                'subject' => $subject,
                'period_start' => '2026-06-11',
                'period_end' => '2026-06-20',
                'company_ids' => [$this->companyId],
                'state' => InsightDecision::SAVED,
            ]);
        }

        $rows = $this->actingAs($user)->getJson('/api/v1/insights/decisions')
            ->assertOk()
            ->json('data');

        self::assertCount(2, $rows);

        foreach ($rows as $row) {
            self::assertNull($row['subject_name'], $row['kind'].' should carry no name');
        }
    }

    #[Test]
    public function a_state_the_workspace_does_not_know_is_refused(): void
    {
        $user = $this->userWithEverything([$this->companyId]);

        $this->actingAs($user)->postJson('/api/v1/insights/decisions', [
            'kind' => 'revenue_shift',
            'state' => 'ignored_forever',
            'period_start' => '2026-06-11',
            'period_end' => '2026-06-20',
            'companies' => [$this->companyId],
        ])->assertStatus(422);

        $this->assertSame(['dismissed', 'saved', 'follow_up'], InsightDecision::STATES);
    }
}
