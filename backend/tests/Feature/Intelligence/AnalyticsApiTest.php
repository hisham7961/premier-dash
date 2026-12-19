<?php

declare(strict_types=1);

namespace Tests\Feature\Intelligence;

use App\Models\Product;
use App\Models\ProductBrand;
use App\Models\SalesOrder;
use App\Models\SalesOrderItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * The engine over HTTP: what a client may ask, and what it is told when it asks wrongly.
 *
 * The same five lines as the engine's own test, so the figures here can be checked against the
 * arithmetic written out there.
 */
final class AnalyticsApiTest extends TestCase
{
    use RefreshDatabase;

    private int $companyId;

    private int $otherCompanyId;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedPermissions();
        [$connection, $first, $second] = $this->seedCompanies();
        $this->companyId = $first->id;
        $this->otherCompanyId = $second->id;

        $brand = ProductBrand::query()->create(['name' => 'Olive House', 'name_ar' => 'بيت الزيتون', 'slug' => 'olive-house', 'is_active' => true, 'sort_order' => 1])->id;

        $product = Product::query()->create([
            'odoo_connection_id' => $connection->id, 'odoo_id' => 801, 'company_id' => null,
            'name' => 'Olive Oil 1L', 'default_code' => 'OIL-1L', 'product_type' => 'consu',
            'is_storable' => true, 'uom_name' => 'Units', 'product_brand_id' => $brand,
            'list_price' => '5.000', 'standard_price' => '3.000', 'currency_code' => 'KWD',
            'active' => true, 'synced_at' => now(),
        ]);

        foreach ([[$this->companyId, 8001, '100.000'], [$this->otherCompanyId, 8002, '40.000']] as [$companyId, $odooId, $amount]) {
            $order = SalesOrder::query()->create([
                'odoo_connection_id' => $connection->id, 'odoo_id' => $odooId, 'company_id' => $companyId,
                'name' => 'SO/'.$odooId, 'partner_odoo_id' => 900 + $companyId,
                'commercial_partner_odoo_id' => 900 + $companyId, 'partner_name' => 'Customer '.$companyId,
                'date_order' => '2026-06-05 10:00:00', 'state' => 'sale', 'invoice_status' => 'to invoice',
                'delivery_status' => 'full', 'currency_code' => 'KWD', 'company_currency_code' => 'KWD',
                'amount_untaxed' => $amount, 'amount_tax' => '0', 'amount_total' => $amount, 'synced_at' => now(),
            ]);

            SalesOrderItem::query()->create([
                'odoo_connection_id' => $connection->id, 'odoo_id' => $odooId * 10,
                'sales_order_id' => $order->id, 'order_odoo_id' => $order->odoo_id, 'company_id' => $companyId,
                'product_id' => $product->id, 'product_odoo_id' => $product->odoo_id,
                'product_brand_id' => $brand, 'name' => $product->name,
                'product_uom_qty' => '20', 'qty_delivered' => '20', 'qty_invoiced' => '0',
                'price_unit' => '5.000', 'discount' => '0', 'price_subtotal' => $amount,
                'price_total' => $amount, 'price_tax' => '0', 'purchase_price' => '3.000',
                'currency_code' => 'KWD', 'sequence' => 10, 'order_date' => $order->date_order, 'synced_at' => now(),
            ]);
        }

        $this->user = $this->userWithEverything([$this->companyId, $this->otherCompanyId]);
    }

    #[Test]
    public function the_metric_catalogue_lists_only_what_this_reader_may_see(): void
    {
        Sanctum::actingAs($this->userWith(['dashboard.view', 'sales.view'], [$this->companyId]));

        $response = $this->getJson('/api/v1/analytics/metrics')->assertOk();

        $ids = array_column($response->json('data'), 'id');

        self::assertContains('revenue', $ids);
        self::assertNotContains('gross_profit', $ids, 'A reader without the profit permission is not offered the profit metric.');
        self::assertLessThan($response->json('meta.of'), $response->json('meta.total'));
    }

    #[Test]
    public function every_metric_declares_the_whole_contract_the_brief_asks_for(): void
    {
        Sanctum::actingAs($this->user);

        $metrics = $this->getJson('/api/v1/analytics/metrics')->assertOk()->json('data');

        self::assertNotEmpty($metrics);

        foreach ($metrics as $metric) {
            foreach ([
                'id', 'label', 'label_ar', 'description', 'description_ar', 'group', 'source',
                'source_description', 'source_description_ar', 'value_type', 'aggregation', 'unit',
                'currency_behaviour', 'tax_basis', 'responds_to_tax_switch', 'date_basis',
                'permission', 'dimensions', 'sortable', 'higher_is_better', 'totals_by_sum',
            ] as $field) {
                self::assertArrayHasKey($field, $metric, "The metric '{$metric['id']}' does not declare '{$field}'.");
            }

            self::assertNotSame('', $metric['label_ar'], "The metric '{$metric['id']}' has no Arabic label.");
            self::assertContains($metric['aggregation'], ['additive', 'semi_additive', 'non_additive', 'ratio']);
        }
    }

    #[Test]
    public function the_dimension_catalogue_marks_what_the_mirror_cannot_support(): void
    {
        Sanctum::actingAs($this->user);

        $dimensions = collect($this->getJson('/api/v1/analytics/dimensions')->assertOk()->json('data'))
            ->keyBy('id');

        self::assertTrue($dimensions['customer']['available']);
        self::assertFalse($dimensions['sales_channel']['available']);
        self::assertStringContainsString('No sales channel field', $dimensions['sales_channel']['unavailable_reason']);
        self::assertNotSame('', $dimensions['sales_channel']['unavailable_reason_ar']);
    }

    #[Test]
    public function a_query_returns_figures_with_the_conditions_that_produced_them(): void
    {
        Sanctum::actingAs($this->user);

        $response = $this->postJson('/api/v1/analytics/query', [
            'metrics' => ['revenue', 'order_count'],
            'dimensions' => ['company'],
            'range' => 'custom',
            'start' => '2026-06-01',
            'end' => '2026-06-30',
            'currency' => 'KWD',
            // Grouped BY company, so the question is explicitly about more than one of them.
            // Since V3 §7 a request that does not say lands on a single company.
            'companies' => 'all',
        ])->assertOk();

        self::assertSame('140.000', $response->json('data.totals.revenue.value'));
        self::assertSame('KWD', $response->json('data.totals.revenue.currency'));
        self::assertSame(3, $response->json('data.totals.revenue.decimals'));
        self::assertSame(2, $response->json('data.totals.order_count.value'));
        self::assertSame(2, $response->json('data.total_groups'));
        self::assertSame('KWD', $response->json('meta.currency'));
        self::assertSame('excluding', $response->json('meta.tax'));
    }

    #[Test]
    public function the_company_filter_narrows_the_answer_to_what_was_asked_for(): void
    {
        Sanctum::actingAs($this->user);

        $response = $this->postJson('/api/v1/analytics/query', [
            'metrics' => ['revenue'],
            'companies' => [$this->companyId],
            'range' => 'custom', 'start' => '2026-06-01', 'end' => '2026-06-30',
        ])->assertOk();

        self::assertSame('100.000', $response->json('data.totals.revenue.value'));
    }

    #[Test]
    public function a_company_the_reader_cannot_see_narrows_the_scope_rather_than_widening_it(): void
    {
        Sanctum::actingAs($this->userWithEverything([$this->companyId]));

        $response = $this->postJson('/api/v1/analytics/query', [
            'metrics' => ['revenue'],
            'companies' => [$this->companyId, $this->otherCompanyId],
            'range' => 'custom', 'start' => '2026-06-01', 'end' => '2026-06-30',
        ])->assertOk();

        self::assertSame(
            '100.000',
            $response->json('data.totals.revenue.value'),
            'Asking for a company you may not see must not add its trade to your total.',
        );
        self::assertSame([$this->companyId], $response->json('meta.companies'));
    }

    #[Test]
    public function an_unknown_metric_comes_back_as_422_naming_the_field(): void
    {
        Sanctum::actingAs($this->user);

        $this->postJson('/api/v1/analytics/query', ['metrics' => ['make_me_money']])
            ->assertStatus(422)
            ->assertJsonPath('error', 'invalid_query')
            ->assertJsonPath('errors.metrics.0', "Unknown metric 'make_me_money'.");
    }

    #[Test]
    public function a_metric_out_of_the_readers_reach_comes_back_as_403(): void
    {
        Sanctum::actingAs($this->userWith(['dashboard.view', 'sales.view'], [$this->companyId]));

        $this->postJson('/api/v1/analytics/query', ['metrics' => ['gross_profit']])
            ->assertStatus(403)
            ->assertJsonPath('error', 'forbidden');
    }

    #[Test]
    public function the_query_endpoint_is_closed_to_anyone_not_signed_in(): void
    {
        $this->postJson('/api/v1/analytics/query', ['metrics' => ['revenue']])->assertStatus(401);
        $this->getJson('/api/v1/analytics/metrics')->assertStatus(401);
    }

    #[Test]
    public function a_comparison_returns_both_periods_and_the_movement_between_them(): void
    {
        Sanctum::actingAs($this->user);

        $response = $this->postJson('/api/v1/analytics/query', [
            'metrics' => ['revenue'],
            'range' => 'custom', 'start' => '2026-06-01', 'end' => '2026-06-30',
            'compare' => 'previous_period',
            'companies' => 'all',
        ])->assertOk();

        self::assertSame('140.000', $response->json('data.totals.revenue.current.value'));
        self::assertSame('0.000', $response->json('data.totals.revenue.comparison.value'), 'May had no trade.');
        self::assertSame('140.000', $response->json('data.totals.revenue.absolute.value'));
        self::assertSame(
            'new_activity',
            $response->json('data.totals.revenue.percent.reason'),
            'A percentage against a base of zero is undefined, not infinite.',
        );
        self::assertSame('up', $response->json('data.totals.revenue.direction'));
        self::assertTrue($response->json('meta.comparison.comparable_length'));
    }

    #[Test]
    public function coverage_reports_how_far_back_the_data_actually_reaches(): void
    {
        Sanctum::actingAs($this->user);

        $response = $this->getJson($this->acrossCompanies('/api/v1/analytics/coverage'))->assertOk();

        self::assertSame('2026-06-05', $response->json('data.sources.sales_lines.earliest'));
        self::assertSame('2026-06-05', $response->json('data.latest'));
        self::assertSame(2, $response->json('data.sources.sales_lines.records'));
    }

    #[Test]
    public function a_grain_that_would_draw_thousands_of_points_is_refused(): void
    {
        Sanctum::actingAs($this->user);

        $this->postJson('/api/v1/analytics/query', [
            'metrics' => ['revenue'],
            'grain' => 'hour',
            'range' => 'custom', 'start' => '2024-01-01', 'end' => '2026-06-30',
        ])->assertStatus(422)->assertJsonPath('error', 'invalid_query');
    }

    /*
     * A bucket the period cuts short is named, because a chart that draws eighteen days of
     * December beside eleven whole months shows a collapse in trade that did not happen. The
     * engine knows both the range and the grain; every client otherwise has to rebuild the
     * answer from two dates and a timezone, and one of them will get it wrong.
     */

    #[Test]
    public function a_period_ending_inside_a_bucket_names_that_bucket_as_part_covered(): void
    {
        Sanctum::actingAs($this->user);

        $response = $this->postJson('/api/v1/analytics/query', [
            'metrics' => ['revenue'],
            'grain' => 'month',
            'range' => 'custom', 'start' => '2026-06-01', 'end' => '2026-08-12',
        ])->assertOk();

        self::assertSame(
            ['2026-08-01 00:00:00'],
            $response->json('meta.partial_buckets'),
            'August is twelve days here; June and July are whole',
        );
    }

    #[Test]
    public function a_period_starting_inside_a_bucket_names_that_one_too(): void
    {
        Sanctum::actingAs($this->user);

        $response = $this->postJson('/api/v1/analytics/query', [
            'metrics' => ['revenue'],
            'grain' => 'month',
            'range' => 'custom', 'start' => '2026-06-15', 'end' => '2026-08-12',
        ])->assertOk();

        self::assertSame(
            ['2026-06-01 00:00:00', '2026-08-01 00:00:00'],
            $response->json('meta.partial_buckets'),
            'both ends can be clipped, and never anything between them',
        );
    }

    #[Test]
    public function a_period_covering_whole_buckets_names_none(): void
    {
        Sanctum::actingAs($this->user);

        $response = $this->postJson('/api/v1/analytics/query', [
            'metrics' => ['revenue'],
            'grain' => 'month',
            'range' => 'custom', 'start' => '2026-06-01', 'end' => '2026-08-31',
        ])->assertOk();

        self::assertSame([], $response->json('meta.partial_buckets'));
    }

    #[Test]
    public function an_answer_with_no_time_grain_has_no_part_covered_buckets(): void
    {
        Sanctum::actingAs($this->user);

        $response = $this->postJson('/api/v1/analytics/query', [
            'metrics' => ['revenue'],
            'dimensions' => ['company'],
            'range' => 'custom', 'start' => '2026-06-15', 'end' => '2026-08-12',
        ])->assertOk();

        self::assertSame([], $response->json('meta.partial_buckets'), 'there is no bucket to cut short');
    }

    #[Test]
    public function one_day_at_a_daily_grain_is_a_whole_bucket(): void
    {
        Sanctum::actingAs($this->user);

        $response = $this->postJson('/api/v1/analytics/query', [
            'metrics' => ['revenue'],
            'grain' => 'day',
            'range' => 'custom', 'start' => '2026-06-05', 'end' => '2026-06-05',
        ])->assertOk();

        self::assertSame([], $response->json('meta.partial_buckets'), 'a day asked for in full is covered in full');
    }
}
