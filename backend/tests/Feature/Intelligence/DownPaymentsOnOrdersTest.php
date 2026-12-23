<?php

declare(strict_types=1);

namespace Tests\Feature\Intelligence;

use App\Domain\Access\CompanyContext;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\OrderLineBasis;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Intelligence\AnalyticsQuery;
use App\Domain\Intelligence\QueryEngine;
use App\Domain\Intelligence\TaxPresentation;
use App\Domain\Quality\Checks\DownPaymentOrderLines;
use App\Domain\Quality\Finding;
use App\Domain\Quality\QualityScope;
use App\Domain\Sync\Mappers\SalesOrderLineMapper;
use App\Domain\Sync\Support\ReferenceResolver;
use App\Models\Company;
use App\Models\InvoiceItem;
use App\Models\OdooConnection;
use App\Models\Product;
use App\Models\SalesOrder;
use App\Models\UnitOfMeasure;
use App\Models\User;
use Brick\Math\BigDecimal;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * A down payment on an order is no goods, and a line nobody asked Odoo about is not called goods either.
 *
 * Odoo bills a down payment from a line of its own on the order: nothing ordered, and one unit invoiced
 * once it is billed. The units invoiced of an order of ten read eleven.
 */
final class DownPaymentsOnOrdersTest extends TestCase
{
    use RefreshDatabase;

    private OdooConnection $account;

    private Company $company;

    private User $reader;

    private SalesOrder $order;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedPermissions();
        [$this->account, $this->company] = $this->seedCompanies();

        $this->order = SalesOrder::query()->create([
            'odoo_connection_id' => $this->account->id, 'odoo_id' => 5_000, 'company_id' => $this->company->id,
            'name' => 'SO/SYN/5000', 'partner_odoo_id' => 5_001, 'partner_name' => 'Synthetic customer',
            'commercial_partner_odoo_id' => 5_001, 'date_order' => '2026-06-10 09:00:00', 'state' => 'sale',
            'invoice_status' => 'to invoice', 'delivery_status' => 'full', 'currency_code' => 'KWD',
            'company_currency_code' => 'KWD', 'amount_untaxed' => '50', 'amount_tax' => '0', 'amount_total' => '50',
            'synced_at' => now(),
        ]);

        // Ten sold, delivered and billed. Nobody has said what kind of line it is, and a line of goods is
        // no down payment whoever was asked.
        $this->line($this->product('Synthetic goods', 'consu'), '10', '10', '10', null);

        $this->reader = $this->userWithEverything([$this->company->id]);
        $this->actingAs($this->reader);
    }

    #[Test]
    public function goods_nobody_asked_about_are_measured(): void
    {
        foreach (['qty_ordered', 'qty_delivered', 'qty_invoiced', 'line_count'] as $figure) {
            self::assertSame(Metric::OK, $this->figure($figure)->state, $figure);
        }

        self::assertSame('10', $this->number('qty_invoiced'));
        self::assertSame(Finding::HEALTHY, $this->finding()->state);
    }

    #[Test]
    public function what_odoo_calls_a_down_payment_is_no_unit_and_no_line_of_goods(): void
    {
        $this->line($this->product('Deposit', 'service'), '0', '0', '1', true);

        self::assertSame(['10', '1'], [$this->number('qty_invoiced'), $this->number('line_count')]);
        self::assertSame(Metric::OK, $this->figure('qty_invoiced')->state);
        self::assertSame(1, $this->finding()->evidence['down_payment_lines']);
    }

    #[Test]
    public function a_line_that_may_be_one_is_counted_and_the_figure_is_an_estimate(): void
    {
        $this->line($this->product('Installation', 'service'), '1', '1', '1', null);
        // From release 18 on the line of a down payment names no product.
        $this->line(null, '0', '0', '1', null);

        $figure = $this->figure('qty_invoiced');

        self::assertSame([Metric::ESTIMATED, '12'], [$figure->state, $this->number('qty_invoiced')]);
        self::assertSame([2, 3], [$figure->meta[OrderLineBasis::UNANSWERED], $figure->meta[OrderLineBasis::COUNTED]]);
        self::assertStringContainsString('2 of the 3 order lines', (string) $figure->basis);
        self::assertNotSame('', trim((string) $figure->basisAr));
        self::assertSame(Metric::ESTIMATED, $this->figure('line_count')->state);
        self::assertSame(Metric::OK, $this->figure('revenue')->state, 'the money is not in doubt');
        self::assertSame(Finding::UNKNOWN, $this->finding()->state);
    }

    #[Test]
    public function a_service_odoo_answered_for_is_measured_again(): void
    {
        $this->line($this->product('Installation', 'service'), '1', '1', '1', false);

        self::assertSame([Metric::OK, '11'], [$this->figure('qty_invoiced')->state, $this->number('qty_invoiced')]);
    }

    #[Test]
    public function the_page_of_the_order_says_it_beside_the_line_and_once_beneath(): void
    {
        $this->line($this->product('Deposit', 'service'), '0', '0', '1', true);
        $this->line($this->product('Installation', 'service'), '1', '1', '1', null);

        $order = $this->getJson("/api/v1/orders/{$this->order->id}")->assertOk()->json('data');

        self::assertSame(
            [InvoiceItem::GOODS, InvoiceItem::DOWN_PAYMENT, InvoiceItem::DOWN_PAYMENT_NOT_SAID],
            array_column($order['items'], 'counts_as'),
        );
        self::assertCount(1, $order['items_remarks']);
        self::assertStringContainsString('1 of these 3 lines', $order['items_remarks'][0]['en']);
    }

    /**
     * The sales overview lists its products from a sum of its own. It added dozens to pieces and pieces to
     * kilograms, beside a total that converted the ones and refused the others.
     */
    #[Test]
    public function the_lists_of_the_sales_overview_decide_a_quantity_like_the_total_above_them(): void
    {
        $piece = $this->unit('Units', 1, '1');
        $cartons = $this->product('Synthetic cartons', 'consu');
        $this->line($cartons, '4', '4', '4', null, $piece);
        $this->line($cartons, '2', '2', '2', null, $this->unit('Dozens', 1, '12'));
        $powder = $this->product('Synthetic powder', 'consu');
        $this->line($powder, '4', '4', '4', null, $piece);
        $this->line($powder, '3', '3', '3', null, $this->unit('Kilograms', 2, '1'));
        $this->line($this->product('Installation', 'service'), '1', '1', '1', null, $piece);
        $this->line($this->product('Deposit', 'service'), '1', '0', '1', true, $piece);

        $sales = $this->getJson('/api/v1/sales?range=custom&start=2026-06-01&end=2026-06-30')->assertOk()->json('data');
        $listed = collect($sales['top_products'])->keyBy('name')->map(static fn (array $row): array => [
            $row['quantity'] === null ? null : (string) BigDecimal::of($row['quantity'])->strippedOfTrailingZeros(), $row['quantity_state'], $row['quantity_reason'],
        ]);

        self::assertSame(['10', Metric::OK, null], $listed['Synthetic goods']);
        self::assertSame(['28', Metric::OK, null], $listed['Synthetic cartons'], 'four pieces and two dozen');
        self::assertSame([null, Metric::UNAVAILABLE, Unavailable::UNITS_DO_NOT_CONVERT], $listed['Synthetic powder']);
        self::assertSame(['1', Metric::ESTIMATED, null], $listed['Installation']);
        self::assertSame(['0', Metric::OK, null], $listed['Deposit'], 'its money is listed, and it is no unit of anything');
        self::assertSame([Metric::UNAVAILABLE], array_column($sales['top_brands'], 'quantity_state'), 'pieces and kilograms');
    }

    /** A no would call the line goods, and nobody said so. */
    #[Test]
    public function an_odoo_without_the_field_leaves_no_answer_and_not_a_no(): void
    {
        foreach ([[['is_downpayment' => true], true], [['is_downpayment' => false], false], [[], null]] as [$answer, $kept]) {
            $record = ['id' => 5_900, 'order_id' => [5_000, 'SO/SYN/5000'], 'company_id' => [1, 'First Company'], 'name' => 'A line', ...$answer];

            $mapper = app(SalesOrderLineMapper::class);
            $resolver = new ReferenceResolver($this->account->id);
            $mapper->preload([$record], $resolver);

            self::assertSame($kept, $mapper->map($record, $this->account, $resolver)['is_downpayment']);
        }
    }

    // ── helpers ────────────────────────────────────────────────────────────────────

    private function product(string $name, string $type): Product
    {
        return Product::query()->create([
            'odoo_connection_id' => $this->account->id, 'odoo_id' => 6_000 + Product::query()->withoutGlobalScopes()->count(), 'name' => $name,
            'product_type' => $type, 'is_storable' => $type !== 'service', 'uom_name' => 'Units', 'currency_code' => 'KWD',
            'active' => true, 'synced_at' => now(),
        ]);
    }

    private function unit(string $name, int $category, string $pieces): UnitOfMeasure
    {
        return UnitOfMeasure::query()->create([
            'odoo_connection_id' => $this->account->id, 'odoo_id' => 300 + UnitOfMeasure::query()->withoutGlobalScopes()->count(), 'name' => $name,
            'reference_name' => $category === 1 ? 'Units' : $name, 'category_odoo_id' => $category, 'factor_inv' => $pieces,
            'active' => true, 'synced_at' => now(),
        ]);
    }

    private function line(?Product $product, string $ordered, string $delivered, string $invoiced, ?bool $isDownPayment, ?UnitOfMeasure $unit = null): void
    {
        $sequence = DB::table('sales_order_items')->count() + 1;
        $amount = $ordered === '0' ? '0' : (string) ((int) $ordered * 5);

        DB::table('sales_order_items')->insert([
            'odoo_connection_id' => $this->account->id, 'odoo_id' => 7_000 + $sequence, 'sales_order_id' => $this->order->id,
            'order_odoo_id' => 5_000, 'company_id' => $this->company->id, 'product_id' => $product?->id,
            'product_odoo_id' => $product?->odoo_id, 'name' => $product?->name ?? 'Down payment', 'product_uom_qty' => $ordered,
            'qty_delivered' => $delivered, 'qty_invoiced' => $invoiced, 'price_unit' => '5', 'discount' => '0',
            'price_subtotal' => $amount, 'price_total' => $amount, 'price_tax' => '0', 'currency_code' => 'KWD',
            'sequence' => $sequence, 'is_downpayment' => $isDownPayment, 'uom_id' => $unit?->id, 'order_date' => '2026-06-10 09:00:00',
            'synced_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function figure(string $metric): Metric
    {
        $range = DateRange::of('2026-06-01', '2026-06-30');

        return app(QueryEngine::class)->run(
            AnalyticsQuery::fromArray(['metrics' => [$metric], 'dimensions' => [], 'limit' => 20, 'tax' => TaxPresentation::EXCLUDING], $this->reader, $range),
            MetricContext::from(app(CompanyContext::class)->resolve($this->reader, [$this->company->id]), $range, 'KWD'),
        )->totals[$metric];
    }

    private function number(string $metric): string
    {
        return (string) BigDecimal::of((string) $this->figure($metric)->decimal())->strippedOfTrailingZeros();
    }

    private function finding(): Finding
    {
        $findings = (new DownPaymentOrderLines)->run(QualityScope::of($this->reader, [$this->company->id]));

        self::assertCount(1, $findings);

        return $findings[0];
    }
}
