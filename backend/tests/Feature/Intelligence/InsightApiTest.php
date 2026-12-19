<?php

declare(strict_types=1);

namespace Tests\Feature\Intelligence;

use App\Domain\Access\Permissions;
use App\Models\Product;
use App\Models\SalesOrder;
use App\Models\SalesOrderItem;
use App\Models\SyncCheckpoint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * The insights endpoint, and the difference between an empty screen and a quiet one.
 *
 * The response is three lists for a reason. A client that renders only `data` cannot tell the
 * owner whether six checks found nothing or two checks could not run, and those are opposite
 * messages. Every test here is about keeping that distinction visible through the API.
 */
final class InsightApiTest extends TestCase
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

        // Created once. A `firstOrCreate` here would not find it: the product is company-less
        // and the company scope hides it from a scoped read, so every call would insert again.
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

        $product = $this->product;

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
            'product_id' => $product->id,
            'product_odoo_id' => $product->odoo_id,
            'name' => $product->name,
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

    #[Test]
    public function the_endpoint_needs_the_dashboard_permission(): void
    {
        $user = $this->userWith([Permissions::SALES_VIEW], [$this->companyId]);

        $this->actingAs($user)->getJson('/api/v1/insights')->assertForbidden();
    }

    #[Test]
    public function a_quiet_period_says_nothing_found_rather_than_returning_an_empty_list(): void
    {
        $this->synced();

        $user = $this->userWithEverything([$this->companyId]);

        $response = $this->actingAs($user)
            ->getJson('/api/v1/insights?start=2026-06-11&end=2026-06-20')
            ->assertOk();

        // No findings, but the meta says which checks ran and which could not — so a screen can
        // distinguish "all quiet" from "we did not look".
        $this->assertSame([], $response->json('data'));
        $this->assertNotSame([], $response->json('meta.ran'));
        $this->assertSame([], $response->json('meta.withheld'));
    }

    #[Test]
    public function a_finding_carries_its_figures_its_method_and_where_to_look(): void
    {
        $this->synced();
        $this->sales('2026-06-05', '1000.000');
        $this->sales('2026-06-15', '700.000');

        $user = $this->userWithEverything([$this->companyId]);

        $response = $this->actingAs($user)
            ->getJson('/api/v1/insights?start=2026-06-11&end=2026-06-20')
            ->assertOk();

        $shift = collect($response->json('data'))->firstWhere('kind', 'revenue_shift');

        $this->assertNotNull($shift, 'no revenue_shift in '.json_encode($response->json('data')));
        $this->assertSame('30.0%', $shift['figures']['change_percent']);
        $this->assertSame('700.000 KWD', $shift['figures']['current']);
        $this->assertNotNull($shift['method']);
        $this->assertSame('/statistics', $shift['where']['route']);
        $this->assertSame('ok', $response->json('meta.state'));
        // The fall in revenue and the single-customer concentration are both urgent in this
        // fixture, so the count is of what was found rather than of one named finding.
        $this->assertSame(2, $response->json('meta.counts.urgent'));
        $this->assertSame('urgent', $shift['severity']);
    }

    #[Test]
    public function the_reply_is_in_the_readers_language(): void
    {
        $this->synced();
        $this->sales('2026-06-05', '1000.000');
        $this->sales('2026-06-15', '700.000');

        $user = $this->userWithEverything([$this->companyId]);

        $arabic = $this->actingAs($user)
            ->withHeader('X-Locale', 'ar')
            ->getJson('/api/v1/insights?start=2026-06-11&end=2026-06-20')
            ->assertOk();

        $first = $arabic->json('data.0');

        $this->assertMatchesRegularExpression('/\p{Arabic}/u', $first['title']);
        $this->assertMatchesRegularExpression('/\p{Arabic}/u', $first['body']);
        $this->assertMatchesRegularExpression('/\p{Arabic}/u', $first['method']);
    }

    #[Test]
    public function a_check_this_reader_may_not_run_is_named_without_its_finding(): void
    {
        $this->synced();
        $this->sales('2026-06-05', '1000.000');
        $this->sales('2026-06-15', '700.000');

        $user = $this->userWith(
            [Permissions::DASHBOARD_VIEW, Permissions::SALES_VIEW],
            [$this->companyId],
        );

        $response = $this->actingAs($user)
            ->getJson('/api/v1/insights?start=2026-06-11&end=2026-06-20')
            ->assertOk();

        $this->assertContains('margin_compression', $response->json('meta.withheld'));
        $this->assertContains('receivables_growth', $response->json('meta.withheld'));
        $this->assertContains('customer_concentration', $response->json('meta.withheld'));

        // The revenue finding is there; nothing about margin, receivables or customers is.
        $body = $response->getContent();
        $this->assertStringContainsString('revenue_shift', $body);
        $this->assertStringNotContainsString('Gulf Trading', $body);
    }

    #[Test]
    public function a_check_that_cannot_run_says_what_it_needed(): void
    {
        $this->synced();
        $this->sales('2026-06-12', '100.000');
        $this->sales('2026-06-13', '200.000');

        $user = $this->userWithEverything([$this->companyId]);

        $response = $this->actingAs($user)
            ->getJson('/api/v1/insights?start=2026-06-11&end=2026-06-20')
            ->assertOk();

        $this->assertSame(
            'too_little_history',
            $response->json('meta.unavailable.anomalous_period.reason'),
        );
        $this->assertSame(8, $response->json('meta.unavailable.anomalous_period.needs'));
        $this->assertSame(2, $response->json('meta.unavailable.anomalous_period.has'));
    }

    #[Test]
    public function severity_can_be_narrowed_without_losing_the_counts(): void
    {
        $this->synced('-50 hours');
        $this->sales('2026-06-05', '1000.000');
        $this->sales('2026-06-15', '1400.000');

        $user = $this->userWithEverything([$this->companyId]);

        $response = $this->actingAs($user)
            ->getJson('/api/v1/insights?start=2026-06-11&end=2026-06-20&severity=urgent')
            ->assertOk();

        foreach ($response->json('data') as $insight) {
            $this->assertSame('urgent', $insight['severity']);
        }

        // `counts` describes what came back, so a ledger built from it can never contradict
        // the list beside it: no notable finding was returned, so none is counted.
        $this->assertSame(count($response->json('data')), $response->json('meta.counts.urgent'));
        $this->assertSame(0, $response->json('meta.counts.notable'));

        // `found` keeps the totals, so a screen that filters can still say how many exist.
        $this->assertGreaterThanOrEqual(1, $response->json('meta.found.urgent'));
        $this->assertGreaterThanOrEqual(1, $response->json('meta.found.notable'));

        // And a filter that matches nothing is not the same as a period with nothing in it.
        $none = $this->actingAs($user)
            ->getJson('/api/v1/insights?start=2026-06-11&end=2026-06-20&severity=informational')
            ->assertOk();

        $this->assertSame([], $none->json('data'));
        $this->assertSame(0, $none->json('meta.counts.urgent'));
        $this->assertGreaterThanOrEqual(1, $none->json('meta.found.urgent'));
        $this->assertSame('ok', $none->json('meta.state'));
    }

    #[Test]
    public function an_unknown_range_is_refused_rather_than_failing(): void
    {
        $user = $this->userWithEverything([$this->companyId]);

        // A preset the server does not know used to reach DateRange, throw, and come back as
        // a 500 carrying a stack frame.
        $this->actingAs($user)
            ->getJson('/api/v1/insights?range=previous_week')
            ->assertStatus(422)
            ->assertJsonValidationErrors(['range']);

        // `custom` without the dates it refers to is the same mistake.
        $this->actingAs($user)
            ->getJson('/api/v1/insights?range=custom')
            ->assertStatus(422)
            ->assertJsonValidationErrors(['start', 'end']);

        // A named preset is resolved on the server, in the business timezone.
        $this->actingAs($user)
            ->getJson('/api/v1/insights?range=last_month')
            ->assertOk()
            ->assertJsonPath('meta.range.preset', 'last_month');
    }

    #[Test]
    public function a_reader_with_no_company_gets_an_explained_empty_answer(): void
    {
        $user = $this->userWithEverything([]);

        $response = $this->actingAs($user)
            ->getJson('/api/v1/insights')
            ->assertOk()
            ->assertJsonPath('meta.state', 'no_companies')
            ->assertJsonPath('data', []);

        // Every key the ordinary answer carries, so a typed client meets one shape and not
        // two. This branch is reached the day a reader's last company is taken away.
        $response->assertJsonStructure([
            'meta' => ['companies', 'currency', 'range', 'ran', 'withheld', 'unavailable',
                'counts' => ['urgent', 'notable', 'informational'],
                'found' => ['urgent', 'notable', 'informational'],
                'state'],
        ]);
    }

    /**
     * `unavailable` is a map on every answer, including the ones where nothing is in it.
     *
     * A PHP empty array encodes as `[]`, so a quiet day would hand a client a JSON array where
     * every other day hands it an object. Dart decodes the two into different types and throws
     * on the second one, which is a crash that only appears once the data is healthy.
     */
    #[Test]
    public function the_unavailable_map_is_an_object_even_when_it_is_empty(): void
    {
        $this->synced();

        $user = $this->userWithEverything([$this->companyId]);

        $quiet = $this->actingAs($user)->getJson('/api/v1/insights?start=2026-06-11&end=2026-06-12');
        $quiet->assertOk();
        $this->assertStringContainsString('"unavailable":{', $quiet->getContent());

        $none = $this->actingAs($this->userWithEverything([]))->getJson('/api/v1/insights');
        $none->assertOk();
        $this->assertStringContainsString('"unavailable":{}', $none->getContent());
    }
}
