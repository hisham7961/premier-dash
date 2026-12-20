<?php

declare(strict_types=1);

namespace Tests\Feature\Intelligence;

use App\Domain\Access\DimensionPermissions;
use App\Domain\Access\Permissions;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Intelligence\AnalyticsQuery;
use App\Domain\Intelligence\DimensionRegistry;
use App\Domain\Intelligence\InvalidAnalyticsQuery;
use App\Domain\Intelligence\MetricRegistry;
use App\Domain\Reporting\Definition\ReportCatalogue;
use App\Domain\Reporting\Definition\ReportDefinition;
use App\Models\Product;
use App\Models\SalesOrder;
use App\Models\SalesOrderItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * A grouping is authorised too — not only the figure it cuts.
 *
 * The engine checked `$definition->permission` for every metric and for every component a ratio
 * is recomputed from, and checked the dimensions against the registry, the mirror's coverage and
 * the metric's supported groupings. It never checked a dimension against the reader, because a
 * `DimensionDefinition` had no permission to check.
 *
 * So `{"metrics":["revenue"],"dimensions":["customer"]}` returned the ranked customer book —
 * keys, names and spend — to a reader holding `sales.view` and not `sales.view_customers`, while
 * `GET /api/v1/customers` answered that same reader 403 and `SalesMetrics::breakdown()` returned
 * an empty list for exactly this dimension. One door, behind which every client asks: the Data
 * Explorer, the Statistics Centre, the Reports Centre, the dashboard renderer, the AI tools, and
 * `POST /analytics/query/export`, which hands the book over as a CSV.
 *
 * Both halves are tested here, because a filter on a gated dimension is the same disclosure
 * reached by halving: `filters: {"customer": [901]}` with no customer grouping asks "is this the
 * customer who bought that", and enough of those rebuild the book out of answers that never name
 * a customer at all.
 */
final class DimensionPermissionTest extends TestCase
{
    use RefreshDatabase;

    private int $companyId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedPermissions();
        [$connection, $first] = $this->seedCompanies();
        $this->companyId = $first->id;

        $product = Product::query()->create([
            'odoo_connection_id' => $connection->id, 'odoo_id' => 801, 'company_id' => null,
            'name' => 'Olive Oil 1L', 'default_code' => 'OIL-1L', 'product_type' => 'consu',
            'is_storable' => true, 'uom_name' => 'Units', 'list_price' => '5.000',
            'standard_price' => '3.000', 'currency_code' => 'KWD', 'active' => true, 'synced_at' => now(),
        ]);

        $order = SalesOrder::query()->create([
            'odoo_connection_id' => $connection->id, 'odoo_id' => 8001, 'company_id' => $this->companyId,
            'name' => 'SO/8001', 'partner_odoo_id' => 900, 'commercial_partner_odoo_id' => 900,
            'partner_name' => 'Gulf Trading Co', 'date_order' => '2026-06-05 10:00:00', 'state' => 'sale',
            'invoice_status' => 'to invoice', 'delivery_status' => 'full', 'currency_code' => 'KWD',
            'company_currency_code' => 'KWD', 'amount_untaxed' => '100.000', 'amount_tax' => '0',
            'amount_total' => '100.000', 'synced_at' => now(),
        ]);

        SalesOrderItem::query()->create([
            'odoo_connection_id' => $connection->id, 'odoo_id' => 80010,
            'sales_order_id' => $order->id, 'order_odoo_id' => $order->odoo_id, 'company_id' => $this->companyId,
            'product_id' => $product->id, 'product_odoo_id' => $product->odoo_id, 'name' => $product->name,
            'product_uom_qty' => '20', 'qty_delivered' => '20', 'qty_invoiced' => '0',
            'price_unit' => '5.000', 'discount' => '0', 'price_subtotal' => '100.000',
            'price_total' => '100.000', 'price_tax' => '0', 'purchase_price' => '3.000',
            'currency_code' => 'KWD', 'sequence' => 10, 'order_date' => $order->date_order, 'synced_at' => now(),
        ]);
    }

    /** The reader of the board's PROBE S: sales totals, deliberately without the customer book. */
    private function salesReaderWithoutCustomers(): User
    {
        $user = $this->userWith(
            [Permissions::DASHBOARD_VIEW, Permissions::SALES_VIEW],
            [$this->companyId],
        );

        self::assertFalse(
            $user->hasPermission(Permissions::SALES_VIEW_CUSTOMERS),
            'the fixture only means anything if this reader really lacks the permission',
        );

        return $user;
    }

    /** @return array<string, mixed> */
    private function body(array $extra = []): array
    {
        return ['range' => 'custom', 'start' => '2026-06-01', 'end' => '2026-06-30',
            'companies' => [$this->companyId], 'metrics' => ['revenue'], ...$extra];
    }

    #[Test]
    public function grouping_by_customer_is_refused_to_a_reader_without_the_customer_permission(): void
    {
        Sanctum::actingAs($this->salesReaderWithoutCustomers());

        $this->postJson('/api/v1/analytics/query', $this->body(['dimensions' => ['customer']]))
            ->assertForbidden()
            ->assertJsonPath('error', 'forbidden')
            ->assertJsonStructure(['errors' => ['dimensions']]);
    }

    /**
     * The same disclosure by binary search. No customer appears in the answer at all; the
     * question is still "which customer", asked one id at a time.
     */
    #[Test]
    public function filtering_by_customer_is_refused_to_the_same_reader(): void
    {
        Sanctum::actingAs($this->salesReaderWithoutCustomers());

        $this->postJson('/api/v1/analytics/query', $this->body(['filters' => ['customer' => [900]]]))
            ->assertForbidden()
            ->assertJsonPath('error', 'forbidden')
            ->assertJsonStructure(['errors' => ['filters']]);
    }

    /** ABC asks the same engine the same question with the customer entity as its default. */
    #[Test]
    public function an_abc_classification_of_customers_is_refused_to_the_same_reader(): void
    {
        Sanctum::actingAs($this->salesReaderWithoutCustomers());

        $this->postJson('/api/v1/analytics/abc', $this->body(['metric' => 'revenue', 'dimension' => 'customer']))
            ->assertForbidden()
            ->assertJsonPath('error', 'forbidden')
            ->assertJsonStructure(['errors' => ['dimensions']]);
    }

    /** And the export, which is where the book leaves the building. */
    #[Test]
    public function exporting_a_customer_breakdown_is_refused_to_the_same_reader(): void
    {
        $user = $this->userWith(
            [Permissions::DASHBOARD_VIEW, Permissions::SALES_VIEW, Permissions::REPORTS_EXPORT],
            [$this->companyId],
        );

        Sanctum::actingAs($user);

        $this->postJson('/api/v1/analytics/query/export', $this->body([
            'dimensions' => ['customer'],
            'format' => 'csv',
        ]))->assertForbidden();
    }

    /**
     * The control, and the half that proves the fix narrowed nothing it should not have: the
     * same question from a reader who does hold the permission still answers, with the name.
     */
    #[Test]
    public function a_reader_holding_the_customer_permission_still_gets_the_book(): void
    {
        Sanctum::actingAs($this->userWith(
            [Permissions::DASHBOARD_VIEW, Permissions::SALES_VIEW, Permissions::SALES_VIEW_CUSTOMERS],
            [$this->companyId],
        ));

        $rows = $this->postJson('/api/v1/analytics/query', $this->body(['dimensions' => ['customer']]))
            ->assertOk()
            ->json('data.rows');

        self::assertSame('Gulf Trading Co', $rows[0]['labels']['customer']);
        self::assertSame('100.000', $rows[0]['metrics']['revenue']['value']);

        $this->postJson('/api/v1/analytics/query', $this->body(['filters' => ['customer' => [900]]]))
            ->assertOk();
    }

    /**
     * An ungrouped question, and one grouped by something open, must be untouched — the gate is
     * on the gated dimension and on nothing else.
     */
    #[Test]
    public function an_open_grouping_is_unaffected(): void
    {
        Sanctum::actingAs($this->salesReaderWithoutCustomers());

        $this->postJson('/api/v1/analytics/query', $this->body())->assertOk();
        $this->postJson('/api/v1/analytics/query', $this->body(['dimensions' => ['product']]))->assertOk();
        $this->postJson('/api/v1/analytics/query', $this->body(['dimensions' => ['company']]))->assertOk();
    }

    /**
     * The catalogue stops offering what the engine now refuses.
     *
     * `ReportDefinition::permits()` asked the report's own permission and whether any of its
     * figures was readable, and not whether its GROUPING was. So the moment the engine began
     * authorising the grouping, a reader holding `reports.view` and `sales.view` was still
     * offered four customer reports and refused every one of them on execution — a download
     * button that answers 403, which is the shape of defect this whole cluster is about.
     *
     * A figure a reader may not see is dropped from a report and the rest is still answered; a
     * grouping cannot be dropped the same way, because `sales_by_customer` without the
     * customer column is one undifferentiated row under a promising name.
     */
    #[Test]
    public function a_report_grouped_by_customer_is_not_offered_without_the_customer_permission(): void
    {
        $without = $this->userWith([
            Permissions::REPORTS_VIEW, Permissions::REPORTS_EXPORT, Permissions::SALES_VIEW,
        ], [$this->companyId]);

        $with = $this->userWith([
            Permissions::REPORTS_VIEW, Permissions::REPORTS_EXPORT, Permissions::SALES_VIEW,
            Permissions::SALES_VIEW_CUSTOMERS,
        ], [$this->companyId]);

        $report = ReportCatalogue::get('sales_by_customer');

        self::assertFalse($report->permits($without));
        self::assertTrue($report->permits($with));

        $offered = fn (User $user): array => array_map(
            static fn (ReportDefinition $r): string => $r->id,
            ReportCatalogue::permitted($user),
        );

        self::assertNotContains('sales_by_customer', $offered($without));
        self::assertContains('sales_by_customer', $offered($with));

        // And the export door agrees with the catalogue, rather than accepting and then failing.
        Sanctum::actingAs($without);
        $this->postJson('/api/v1/exports', [
            'report' => 'sales_by_customer', 'format' => 'csv',
            'from' => '2026-06-01', 'to' => '2026-06-30',
        ])->assertForbidden();
    }

    /**
     * Parity, so a dimension added later cannot be born ungated.
     *
     * Every dimension classified as needing a permission is refused — as a grouping AND as a
     * filter — to a reader who does not hold it. Driven off the table rather than off a list
     * written out here, so adding a gated dimension extends this test by itself.
     *
     * The figure is chosen per dimension rather than being `revenue` for all of them. It was
     * `revenue` while `customer` was the only gated dimension, and `counterparty` — gated by
     * the owner's decision of 2026-12-19 — is readable from the tax sources alone, so the
     * accepting half of this loop would have been refused with 422 for asking a sales figure
     * to be cut by a tax grouping. That refusal would have been correct and about something
     * else entirely, which is the one thing this loop must not measure.
     */
    #[Test]
    public function every_gated_dimension_is_refused_to_a_reader_who_lacks_its_permission(): void
    {
        $gated = DimensionPermissions::gated();

        self::assertNotSame([], $gated, 'the table gates nothing, so this test proves nothing');

        $range = DateRange::of('2026-06-01', '2026-06-30');

        foreach ($gated as $dimension) {
            $permission = DimensionPermissions::for($dimension);
            $metric = $this->aMetricCutBy($dimension);

            $without = $this->userWith(
                array_values(array_diff(array_keys(Permissions::catalogue()), [$permission])),
                [$this->companyId],
            );

            self::assertFalse($without->hasPermission((string) $permission));

            // And holds the figure's own key, so a refusal below can only be about the
            // grouping. Both are 403, so without this the loop could pass on the wrong one.
            self::assertSame(
                [$metric],
                MetricRegistry::readableBy($without, [$metric]),
                "The reader built for '{$dimension}' cannot read '{$metric}', so a refusal would "
                    .'be about the figure rather than the grouping.',
            );

            foreach ([
                ['dimensions' => [$dimension]],
                ['filters' => [$dimension => [1]]],
            ] as $shape) {
                try {
                    AnalyticsQuery::fromArray(['metrics' => [$metric], ...$shape], $without, $range);

                    self::fail("The grouping '{$dimension}' needs '{$permission}' and was accepted without it: "
                        .json_encode($shape));
                } catch (InvalidAnalyticsQuery $refusal) {
                    self::assertSame(
                        403,
                        $refusal->status,
                        "The grouping '{$dimension}' was refused, but not as a permission: ".$refusal->getMessage(),
                    );
                }
            }

            // And accepted by somebody who holds it, so the loop cannot pass by refusing
            // everything.
            $with = $this->userWithEverything([$this->companyId]);

            AnalyticsQuery::fromArray(['metrics' => [$metric], 'dimensions' => [$dimension]], $with, $range);
        }
    }

    /** A figure the registry says this grouping can cut, so the gate is what is being measured. */
    private function aMetricCutBy(string $dimension): string
    {
        foreach (MetricRegistry::all() as $id => $metric) {
            if ($metric->supportsDimension($dimension)) {
                return (string) $id;
            }
        }

        self::fail("No metric in the registry can be cut by '{$dimension}', so the gate on it "
            .'cannot be exercised through the engine at all.');
    }

    /**
     * Every dimension the registry offers is classified, open ones included.
     *
     * This is the half that actually keeps a new dimension from being born ungated: a nullable
     * permission field would let one arrive with no permission and nobody the wiser, exactly as
     * `customer` did. `null` here is a decision somebody wrote down; an absence is a failure.
     */
    #[Test]
    public function every_dimension_in_the_registry_is_classified_as_gated_or_open(): void
    {
        $registry = DimensionRegistry::ids();
        $classified = array_keys(DimensionPermissions::map());

        sort($registry);
        sort($classified);

        self::assertSame($registry, $classified, implode("\n", [
            'Every dimension must be classified in App\Domain\Access\DimensionPermissions —',
            'with a permission, or with null to say it is deliberately open.',
            'Unclassified: '.implode(', ', array_diff($registry, $classified)),
            'Classified but not in the registry: '.implode(', ', array_diff($classified, $registry)),
        ]));
    }

    /**
     * `counterparty` is gated, and until the owner's decision it was not.
     *
     * **The expectation moved on 2026-12-19, when the owner took the decision recorded as D4.**
     * The old classification was `null` — "deliberately open" — with the reasoning written into
     * `DimensionPermissions`: `counterparty` is carried by the tax sources alone, where the
     * partner column holds a customer on an invoice and a supplier on a bill, and closing it
     * "would remove a column the tax reports are documented to carry". Nothing in this file
     * named it: it was open, so the table-driven cases above passed over it in silence, which
     * is exactly the silence the classification table was built to end.
     *
     * It is named here now so the decision is met by whoever reads this file, and the column
     * the reasoning was protecting is kept by withholding it with a reason rather than by
     * leaving the gate open — `Tests\Feature\Access\CounterpartyVisibilityTest` holds that
     * half, including that a `finance.view_tax` reader's tax reports still run.
     */
    #[Test]
    public function the_counterparty_grouping_is_gated_on_customer_visibility(): void
    {
        self::assertSame(Permissions::SALES_VIEW_CUSTOMERS, DimensionPermissions::for('counterparty'));
        self::assertContains('counterparty', DimensionPermissions::gated());

        // Which the parity loop above then exercises against the engine for free. What it
        // cannot say is that this is a decision rather than a side effect of the table, so the
        // withholding list is asserted too: one dimension, by the owner's own choice.
        self::assertSame(['counterparty'], DimensionPermissions::withholdable());
    }

    /** Every permission the table names is a real one. */
    #[Test]
    public function every_permission_the_table_names_exists_in_the_catalogue(): void
    {
        foreach (DimensionPermissions::gated() as $dimension) {
            self::assertArrayHasKey(
                (string) DimensionPermissions::for($dimension),
                Permissions::catalogue(),
                "The dimension '{$dimension}' names a permission that is not in the catalogue.",
            );
        }
    }
}
