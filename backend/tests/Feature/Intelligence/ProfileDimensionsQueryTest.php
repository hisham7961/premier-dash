<?php

declare(strict_types=1);

namespace Tests\Feature\Intelligence;

use App\Domain\Access\CompanyContext;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Intelligence\AnalyticsQuery;
use App\Domain\Intelligence\DimensionRegistry;
use App\Domain\Intelligence\FactSource;
use App\Domain\Intelligence\QueryEngine;
use App\Domain\Intelligence\QueryResult;
use App\Domain\Intelligence\TaxPresentation;
use App\Models\Journal;
use App\Models\Partner;
use App\Models\Payment;
use App\Models\Product;
use App\Models\ProductBrand;
use App\Models\SalesOrder;
use App\Models\SalesOrderItem;
use App\Models\UnitOfMeasure;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Two dimensions §18 and §19 asked for, read off columns the mirror already held.
 *
 * §18 wants revenue by service type, which needs services told apart from goods.
 * `products.product_type` is Odoo's own `type` and has synced since V2 with nothing reading it,
 * so a company selling both labour and stock could not ask what share of its revenue was labour —
 * the question a service business starts from.
 *
 * §19 wants payment methods "where available". Odoo keeps the method on
 * `account.payment.method.line`, which this mirror does not carry; it does carry the journal, and
 * the journal is how an owner separates ways of being paid — a KNET journal, a cash drawer, a bank
 * account. The dimension is named for the journal and not for the method, because two methods can
 * share one journal and a column headed "Payment method" would claim a distinction the records do
 * not hold.
 *
 * June 2026, one company, KWD throughout:
 *
 *   Installation labour   1 × 300.000   service
 *   Syringes             20 ×   4.000   goods          net 80.000
 *   Unclassified item    10 ×   2.000   no type on it  net 20.000
 *
 *   Collected: 250.000 through the KNET journal, 90.000 through Cash, 40.000 through a journal
 *   the mirror has not reached, which carries the type `bank` and no name.
 */
final class ProfileDimensionsQueryTest extends TestCase
{
    use RefreshDatabase;

    private int $connectionId;

    private int $companyId;

    private User $user;

    private QueryEngine $engine;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedPermissions();
        [$connection, $first] = $this->seedCompanies();
        $this->connectionId = $connection->id;
        $this->companyId = $first->id;

        $hour = $this->unit(1, 'Hours');
        $box = $this->unit(2, 'Boxes');
        $brand = ProductBrand::query()->create(['name' => 'Medline', 'name_ar' => 'ميدلاين', 'slug' => 'medline', 'is_active' => true, 'sort_order' => 1])->id;

        $labour = $this->product(901, 'Installation labour', $brand, $hour, 'service');
        $syringe = $this->product(902, 'Syringe 5ml', $brand, $box, 'consu');
        $mystery = $this->product(903, 'Unclassified item', $brand, $box, null);

        Partner::query()->create([
            'odoo_connection_id' => $this->connectionId, 'odoo_id' => 2000, 'company_id' => $this->companyId,
            'name' => 'Al Rayan Trading', 'display_name' => 'Al Rayan Trading', 'is_company' => true,
            'is_customer' => true, 'is_supplier' => false, 'active' => true,
        ]);

        $order = $this->order('SO/2026/0001', '2026-06-10');
        $this->line($order, $labour, '1', '300.000');
        $this->line($order, $syringe, '20', '80.000');
        $this->line($order, $mystery, '10', '20.000');

        $knet = $this->journal(31, 'KNET terminal', 'bank');
        $cash = $this->journal(32, 'Cash drawer', 'cash');

        $this->payment(31, '250.000', $knet->odoo_id, 'bank');
        $this->payment(32, '90.000', $cash->odoo_id, 'cash');
        // A journal the mirror has not reached: the id is on the payment, the row is not here.
        $this->payment(33, '40.000', 99, 'bank');

        $this->user = $this->userWithEverything([$this->companyId]);
        $this->actingAs($this->user);
        $this->engine = app(QueryEngine::class);
    }

    // ── Services told apart from goods ─────────────────────────────────────────────────

    #[Test]
    public function revenue_splits_by_the_kind_of_thing_sold(): void
    {
        $rows = $this->byLabel($this->ask(['revenue'], ['product_type']), 'product_type', 'revenue');

        self::assertSame('300.000', $rows['service']);
        self::assertSame('80.000', $rows['consu']);
        self::assertSame('20.000', $rows['unknown'], 'a product Odoo gave no type is not filed as goods');
    }

    /** The share of revenue that was labour, which is the figure a service business starts from. */
    #[Test]
    public function the_service_share_of_revenue_is_readable(): void
    {
        $result = $this->ask(['revenue'], ['product_type']);

        $total = $result->totals['revenue']->money()?->toResponseString();
        $service = $this->byLabel($result, 'product_type', 'revenue')['service'];

        self::assertSame('400.000', $total);
        self::assertSame('300.000', $service, 'three quarters of the revenue was labour');
    }

    #[Test]
    public function the_kinds_read_in_both_languages_including_the_word_two_odoo_generations_use(): void
    {
        $labels = DimensionRegistry::get('product_type')->valueLabels;

        foreach (['service', 'consu', 'product', 'unknown'] as $kind) {
            self::assertArrayHasKey($kind, $labels, $kind);
            self::assertNotSame('', $labels[$kind]['ar'] ?? '', $kind);
        }

        self::assertSame('Service', $labels['service']['en']);
        self::assertSame('خدمة', $labels['service']['ar']);
    }

    #[Test]
    public function the_kind_is_offered_wherever_a_product_is_on_the_record(): void
    {
        foreach ([FactSource::SALES_LINES, FactSource::INVOICE_LINES, FactSource::PURCHASE_LINES, FactSource::INVENTORY] as $source) {
            self::assertContains('product_type', DimensionRegistry::forSource($source), $source);
        }

        // Not on the sources that carry no product at all.
        foreach ([FactSource::PAYMENTS, FactSource::DELIVERIES, FactSource::RECEIPTS] as $source) {
            self::assertNotContains('product_type', DimensionRegistry::forSource($source), $source);
        }
    }

    // ── How the money arrived ──────────────────────────────────────────────────────────

    #[Test]
    public function collections_split_by_the_journal_they_came_through(): void
    {
        $rows = $this->byLabel($this->ask(['collections'], ['payment_journal']), 'payment_journal', 'collections');

        self::assertSame('250.000', $rows['KNET terminal']);
        self::assertSame('90.000', $rows['Cash drawer']);
    }

    /** The owner's own word for it where the mirror has the journal; the type where it has not. */
    #[Test]
    public function a_journal_the_mirror_has_not_reached_falls_back_to_its_type(): void
    {
        $rows = $this->byLabel($this->ask(['collections'], ['payment_journal']), 'payment_journal', 'collections');

        self::assertSame('40.000', $rows['bank'] ?? null, 'labelled by type, not left blank');
        self::assertArrayNotHasKey('Not recorded', $rows);
    }

    /** Named for the journal, because a journal is not a method. */
    #[Test]
    public function the_dimension_does_not_claim_to_be_the_payment_method(): void
    {
        $definition = DimensionRegistry::get('payment_journal');

        self::assertSame('payment_journal', $definition->id);
        self::assertStringNotContainsStringIgnoringCase('method', $definition->label);
        self::assertSame([FactSource::PAYMENTS], array_keys($definition->expressions));
    }

    /** Two journals of one type stay two rows: the owner separated them for a reason. */
    #[Test]
    public function two_journals_of_the_same_type_are_not_pooled(): void
    {
        $second = $this->journal(34, 'NBK transfers', 'bank');
        $this->payment(34, '60.000', $second->odoo_id, 'bank');

        $rows = $this->byLabel($this->ask(['collections'], ['payment_journal']), 'payment_journal', 'collections');

        self::assertSame('250.000', $rows['KNET terminal']);
        self::assertSame('60.000', $rows['NBK transfers']);
    }

    // ── Helpers ────────────────────────────────────────────────────────────────────────

    /**
     * @param  list<string>  $metrics
     * @param  list<string>  $dimensions
     */
    private function ask(array $metrics, array $dimensions = []): QueryResult
    {
        $range = DateRange::of('2026-06-01', '2026-06-30');

        $query = AnalyticsQuery::fromArray([
            'metrics' => $metrics,
            'dimensions' => $dimensions,
            'limit' => 20,
            'tax' => TaxPresentation::EXCLUDING,
        ], $this->user, $range);

        return $this->engine->run(
            $query,
            MetricContext::from(
                app(CompanyContext::class)->resolve($this->user, [$this->companyId]),
                $range,
                'KWD',
            ),
        );
    }

    /** @return array<string, string> dimension label → the money figure */
    private function byLabel(QueryResult $result, string $dimension, string $metric): array
    {
        $rows = [];

        foreach ($result->rows as $row) {
            $money = $row->metrics[$metric]->money();
            self::assertNotNull($money, 'Expected money, got '.$row->metrics[$metric]->state.'.');
            $rows[(string) $row->labels[$dimension]] = $money->toResponseString();
        }

        return $rows;
    }

    private function unit(int $odooId, string $name): UnitOfMeasure
    {
        return UnitOfMeasure::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => $odooId,
            'name' => $name,
            'category_odoo_id' => $odooId,
            'category_name' => $name,
            'factor' => '1',
            'factor_inv' => '1',
            'rounding' => '0.010000',
            'uom_type' => 'reference',
            'reference_name' => $name,
            'active' => true,
            'synced_at' => now(),
        ]);
    }

    private function product(int $odooId, string $name, int $brandId, UnitOfMeasure $uom, ?string $type): Product
    {
        return Product::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => $odooId,
            'company_id' => $this->companyId,
            'name' => $name,
            'product_brand_id' => $brandId,
            'product_type' => $type,
            'is_storable' => $type === 'product',
            'uom_id' => $uom->id,
            'uom_odoo_id' => $uom->odoo_id,
            'uom_name' => $uom->name,
            'list_price' => '20.000',
            'standard_price' => '10.000',
            'currency_code' => 'KWD',
            'active' => true,
            'synced_at' => now(),
        ]);
    }

    private function journal(int $odooId, string $name, string $type): Journal
    {
        return Journal::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => $odooId,
            'company_id' => $this->companyId,
            'name' => $name,
            'code' => strtoupper(substr($name, 0, 3)),
            'type' => $type,
            'currency_code' => 'KWD',
            'active' => true,
            'synced_at' => now(),
        ]);
    }

    private function order(string $number, string $date): SalesOrder
    {
        return SalesOrder::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => crc32($number),
            'company_id' => $this->companyId,
            'name' => $number,
            'partner_odoo_id' => 2000,
            'commercial_partner_odoo_id' => 2000,
            'partner_name' => 'Al Rayan Trading',
            'date_order' => $date.' 09:00:00',
            'state' => 'sale',
            'invoice_status' => 'to invoice',
            'delivery_status' => 'full',
            'currency_code' => 'KWD',
            'company_currency_code' => 'KWD',
            'amount_untaxed' => '0',
            'amount_tax' => '0',
            'amount_total' => '0',
            'synced_at' => now(),
        ]);
    }

    private function line(SalesOrder $order, Product $product, string $qty, string $net): void
    {
        static $odooId = 60000;

        SalesOrderItem::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => ++$odooId,
            'sales_order_id' => $order->id,
            'order_odoo_id' => $order->odoo_id,
            'company_id' => $this->companyId,
            'product_id' => $product->id,
            'product_odoo_id' => $product->odoo_id,
            'product_brand_id' => $product->product_brand_id,
            'name' => $product->name,
            'uom_id' => $product->uom_id,
            'uom_odoo_id' => $product->uom_odoo_id,
            'product_uom_qty' => $qty,
            'qty_delivered' => $qty,
            'qty_invoiced' => '0',
            'price_unit' => '0',
            'discount' => '0',
            'price_subtotal' => $net,
            'price_total' => $net,
            'price_tax' => '0',
            'purchase_price' => null,
            'currency_code' => 'KWD',
            'sequence' => 10,
            'order_date' => $order->date_order,
            'synced_at' => now(),
        ]);
    }

    private function payment(int $odooId, string $amount, int $journalOdooId, string $journalType): void
    {
        Payment::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => $odooId,
            'company_id' => $this->companyId,
            'name' => 'PAY/'.$odooId,
            'payment_type' => 'inbound',
            'partner_type' => 'customer',
            'partner_odoo_id' => 2000,
            'partner_name' => 'Al Rayan Trading',
            'state' => 'paid',
            'date' => '2026-06-15',
            'amount' => $amount,
            'currency_code' => 'KWD',
            'amount_company' => $amount,
            'company_currency_code' => 'KWD',
            'rate_to_company' => '1.000000000000',
            'journal_odoo_id' => $journalOdooId,
            'journal_type' => $journalType,
            'is_internal_transfer' => false,
            'is_reconciled' => true,
            'synced_at' => now(),
        ]);
    }
}
