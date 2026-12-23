<?php

declare(strict_types=1);

namespace Tests\Feature\Intelligence;

use App\Domain\Intelligence\Segmentation\RfmSettings;
use App\Models\Partner;
use App\Models\SalesOrder;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/** The three customer-intelligence endpoints, and who may reach them. */
final class CustomerIntelligenceApiTest extends TestCase
{
    use RefreshDatabase;

    private int $connectionId;

    private int $companyId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(CarbonImmutable::parse('2026-06-15 10:00:00', 'Asia/Kuwait'));

        $this->seedPermissions();
        [$connection, $first] = $this->seedCompanies();
        $this->connectionId = $connection->id;
        $this->companyId = $first->id;

        Partner::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => 9001,
            'company_id' => $this->companyId,
            'name' => 'Gulf Hospital',
            'display_name' => 'Gulf Hospital',
            'is_company' => true,
            'is_customer' => true,
            'is_supplier' => false,
            'active' => true,
        ]);

        foreach (['2025-08-01', '2025-11-01', '2026-02-10', '2026-04-01', '2026-06-10'] as $i => $date) {
            SalesOrder::query()->create([
                'odoo_connection_id' => $this->connectionId,
                'odoo_id' => 8100 + $i,
                'company_id' => $this->companyId,
                'name' => 'GH-'.$i,
                'partner_odoo_id' => 9001,
                'commercial_partner_odoo_id' => 9001,
                'state' => 'sale',
                'date_order' => CarbonImmutable::parse($date.' 09:00:00'),
                'amount_untaxed' => '12000',
                'amount_tax' => '0.000',
                'amount_total' => '12000',
                'currency_code' => 'KWD',
                'company_currency_code' => 'KWD',
                'invoice_status' => 'invoiced',
            ]);
        }
    }

    /**
     * A counterparty identity as the platform spells it: `<connectionId>:<odooId>`.
     *
     * The identity was the bare Odoo commercial-partner id until it became a pair. An assertion
     * on that bare id could not fail on a cross-account merge, because the merged answer carried
     * the same id as the correct one — naming the account is what makes it able to.
     */
    private function identity(int $odooId): string
    {
        return $this->connectionId.':'.$odooId;
    }

    #[Test]
    public function the_segments_endpoint_answers_with_the_rules_and_the_thresholds_it_used(): void
    {
        $this->actingAs($this->userWithEverything([$this->companyId]));

        $response = $this->getJson('/api/v1/customers/segments')->assertOk();

        $response->assertJsonPath('data.state', 'ok');
        $response->assertJsonPath('data.window.days', 365);
        $response->assertJsonPath('meta.thresholds_are_default', true);
        $response->assertJsonPath('meta.thresholds.recency_days', [30, 60, 120, 240]);
        $response->assertJsonCount(10, 'data.segments');
        $response->assertJsonCount(10, 'data.rules');

        $customer = collect($response->json('data.customers'))->firstWhere('id', $this->identity(9001));
        self::assertSame('champions', $customer['segment']);
        self::assertSame('R 4–5 and F 4–5 and M 4–5', $customer['rule']);
        self::assertSame(5, $customer['evidence']['days_since_order']);
    }

    #[Test]
    public function the_customer_profile_carries_the_segment_and_the_settlement_history(): void
    {
        $this->actingAs($this->userWithEverything([$this->companyId]));

        $response = $this->getJson('/api/v1/customers/'.$this->identity(9001))->assertOk();

        $response->assertJsonPath('data.segment.state', 'ok');
        $response->assertJsonPath('data.segment.segment', 'champions');
        $response->assertJsonPath('data.payment_behaviour.state', 'ok');
        // No settled invoices in this fixture: the honest answer is nothing measured, not a
        // zero-day average.
        $response->assertJsonPath('data.payment_behaviour.invoices_measured', 0);
        $response->assertJsonPath('data.payment_behaviour.sufficient', false);
        $response->assertJsonPath('data.payment_behaviour.average_days', null);
    }

    #[Test]
    public function thresholds_can_be_changed_and_the_next_read_uses_them(): void
    {
        $this->actingAs($this->userWithEverything([$this->companyId]));

        $this->putJson('/api/v1/customers/segments/thresholds', [
            'monetary_amounts' => ['100000', '200000', '300000', '400000'],
        ])->assertOk()->assertJsonPath('data.monetary_amounts.0', '100000')
            ->assertJsonPath('meta.thresholds_are_default', false);

        $response = $this->getJson('/api/v1/customers/segments')->assertOk();

        $response->assertJsonPath('meta.thresholds_are_default', false);
        self::assertSame(1, collect($response->json('data.customers'))->firstWhere('id', $this->identity(9001))['scores']['monetary']);
    }

    #[Test]
    public function a_threshold_that_does_not_rise_is_refused_by_field(): void
    {
        $this->actingAs($this->userWithEverything([$this->companyId]));

        $this->putJson('/api/v1/customers/segments/thresholds', [
            'frequency_orders' => [5, 4, 3, 2],
        ])->assertStatus(422)->assertJsonValidationErrors('frequency_orders')
            ->assertJsonPath('message', 'Cut points must rise, each above the one before it.')
            ->assertJsonPath('message_ar', 'يجب أن تتصاعد الحدود، كل حد أكبر من الذي قبله.');

        // Nothing was written: the stored thresholds are still the defaults.
        self::assertTrue(RfmSettings::current()->isDefault());
    }

    #[Test]
    public function changing_thresholds_needs_the_settings_permission_not_merely_the_customer_one(): void
    {
        $this->actingAs($this->userWith(['sales.view_customers'], [$this->companyId]));

        $this->getJson('/api/v1/customers/segments')->assertOk();
        $this->putJson('/api/v1/customers/segments/thresholds', ['window_days' => 90])->assertForbidden();

        self::assertTrue(RfmSettings::current()->isDefault());
    }

    #[Test]
    public function payment_behaviour_is_receivables_information(): void
    {
        $this->actingAs($this->userWith(['sales.view_customers'], [$this->companyId]));
        $this->getJson('/api/v1/customers/payment-behaviour')->assertForbidden();

        $this->actingAs($this->userWith(['sales.view_customers', 'finance.view_receivables'], [$this->companyId]));
        $this->getJson('/api/v1/customers/payment-behaviour')
            ->assertOk()
            ->assertJsonPath('data.state', 'ok')
            ->assertJsonPath('data.minimum_invoices', 3)
            ->assertJsonPath('data.rows', []);
    }

    #[Test]
    public function a_reader_with_no_customer_permission_cannot_read_the_segments_at_all(): void
    {
        $this->actingAs($this->userWith(['dashboard.view'], [$this->companyId]));

        $this->getJson('/api/v1/customers/segments')->assertForbidden();
    }
}
