<?php

declare(strict_types=1);

namespace Tests\Feature\Intelligence;

use App\Domain\Access\CompanyContext;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Intelligence\AnalyticsQuery;
use App\Domain\Intelligence\QueryEngine;
use App\Domain\Intelligence\QueryResult;
use App\Models\SalesOrder;
use App\Models\SalesOrderItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\SaysWhatWasRead;
use Tests\TestCase;

/**
 * A figure over records nobody has ever read from Odoo is withheld with that reason. The same figure over
 * records that were read and hold nothing is a nought.
 */
final class NothingReadIsNoNoughtTest extends TestCase
{
    use RefreshDatabase;
    use SaysWhatWasRead;

    private int $connection;

    private int $company;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedPermissions();
        [$connection, $first] = $this->seedCompanies();
        $this->connection = (int) $connection->id;
        $this->company = (int) $first->id;
        $this->user = $this->userWithEverything([$this->company]);
        $this->actingAs($this->user);
    }

    #[Test]
    public function a_total_is_withheld_until_somebody_has_read_what_it_is_made_of(): void
    {
        $before = $this->ask(['invoiced_total', 'invoice_count'])->totals;

        self::assertSame([Unavailable::NEVER_SYNCED, Unavailable::NEVER_SYNCED], array_values(array_map(static fn (Metric $one): ?string => $one->reason, $before)));
        self::assertNull($before['invoice_count']->value);

        $this->wasRead($this->connection, 'invoices');
        $after = $this->ask(['invoiced_total', 'invoice_count'])->totals;

        self::assertSame('0.000', $after['invoiced_total']->money()?->toResponseString());
        self::assertSame(0, $after['invoice_count']->value);
    }

    /** Lines are counted through their orders, so a source needs both to have been read. */
    #[Test]
    public function a_source_of_two_datasets_needs_both(): void
    {
        $this->wasRead($this->connection, 'sales_orders');
        self::assertSame(Unavailable::NEVER_SYNCED, $this->ask(['revenue'])->totals['revenue']->reason);

        $this->wasRead($this->connection, 'sales_order_lines');
        self::assertSame('0.000', $this->ask(['revenue'])->totals['revenue']->money()?->toResponseString());
    }

    #[Test]
    public function a_list_without_rows_says_the_same_of_its_total(): void
    {
        $result = $this->ask(['invoiced_total'], dimensions: ['customer']);

        self::assertSame([], $result->rows);
        self::assertSame(Unavailable::NEVER_SYNCED, $result->totals['invoiced_total']->reason);
    }

    #[Test]
    public function a_line_over_time_has_no_point_at_nought(): void
    {
        $months = $this->ask(['invoiced_total'], grain: 'month')->rows;

        self::assertCount(3, $months);

        foreach ($months as $month) {
            self::assertSame(Unavailable::NEVER_SYNCED, $month->metrics['invoiced_total']->reason);
        }
    }

    /** Orders that were read stand beside invoices that were not, each with its own answer. */
    #[Test]
    public function what_was_read_is_measured_beside_what_was_not(): void
    {
        $order = SalesOrder::query()->create([
            'odoo_connection_id' => $this->connection, 'odoo_id' => 41, 'company_id' => $this->company,
            'name' => 'S00041', 'state' => 'sale', 'partner_odoo_id' => 77, 'commercial_partner_odoo_id' => 77,
            'partner_name' => 'Cedar Clinic', 'date_order' => '2026-05-10 09:00:00', 'currency_code' => 'KWD', 'company_currency_code' => 'KWD',
            'amount_untaxed' => '12.500', 'amount_tax' => '0', 'amount_total' => '12.500', 'synced_at' => now(),
        ]);
        SalesOrderItem::query()->create([
            'odoo_connection_id' => $this->connection, 'odoo_id' => 411, 'sales_order_id' => $order->id, 'order_odoo_id' => 41,
            'company_id' => $this->company, 'name' => 'Surgical masks', 'product_uom_qty' => '5', 'qty_delivered' => '0',
            'qty_invoiced' => '0', 'price_unit' => '2.500', 'discount' => '0', 'price_subtotal' => '12.500', 'price_total' => '12.500',
            'price_tax' => '0', 'currency_code' => 'KWD', 'sequence' => 10, 'order_date' => $order->date_order, 'synced_at' => now(),
        ]);

        foreach ([[], ['customer']] as $dimensions) {
            $result = $this->ask(['order_count', 'invoice_count'], $dimensions);

            foreach ([$result->totals, $result->rows[0]->metrics] as $metrics) {
                self::assertSame(1, $metrics['order_count']->value);
                self::assertSame(Unavailable::NEVER_SYNCED, $metrics['invoice_count']->reason);
            }
        }
    }

    /**
     * @param  list<string>  $metrics
     * @param  list<string>  $dimensions
     */
    private function ask(array $metrics, array $dimensions = [], ?string $grain = null): QueryResult
    {
        $period = DateRange::of('2026-04-01', '2026-06-30');

        return app(QueryEngine::class)->run(
            AnalyticsQuery::fromArray(['metrics' => $metrics, 'dimensions' => $dimensions, 'grain' => $grain, 'limit' => 50], $this->user, $period),
            MetricContext::from(app(CompanyContext::class)->resolve($this->user, [$this->company]), $period, 'KWD'),
        );
    }
}
