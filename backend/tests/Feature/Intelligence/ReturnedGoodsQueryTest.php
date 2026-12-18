<?php

declare(strict_types=1);

namespace Tests\Feature\Intelligence;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\Permissions;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Intelligence\AnalyticsQuery;
use App\Domain\Intelligence\DimensionRegistry;
use App\Domain\Intelligence\FactSource;
use App\Domain\Intelligence\MetricRegistry;
use App\Domain\Intelligence\QueryEngine;
use App\Domain\Intelligence\QueryResult;
use App\Domain\Intelligence\TaxPresentation;
use App\Models\InventoryMovement;
use App\Models\Partner;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * The goods that came back, as goods.
 *
 * §19 asks for returns, and the registry has answered since V2 with `returned_qty`,
 * `returned_value` and `return_rate` — all three read off credit-note lines. They answer the money
 * question. Nothing answered the warehouse's, although `inventory_movements.is_return` has been
 * mirrored since V2 and read by exactly one line of one controller, because `StockMoveMapper`'s own
 * docblock has said the whole time that the two are different: "a credit note may be a price
 * correction with no goods returned, and goods may come back without one."
 *
 * These tests pin both halves of that. The figure counts what moved and nothing else, and the
 * source holds returns and nothing else — which is the part that matters, because a group's rows
 * come from the source, so a source over every goods movement would let a sales reader read the
 * warehouse's internal structure and the supplier list out of a returns report.
 */
final class ReturnedGoodsQueryTest extends TestCase
{
    use RefreshDatabase;

    private int $connectionId;

    private int $companyId;

    private int $secondCompanyId;

    private User $user;

    private QueryEngine $engine;

    private Product $widget;

    private Product $gadget;

    private ?Partner $branch = null;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedPermissions();
        [$connection, $first, $second] = $this->seedCompanies();
        $this->connectionId = $connection->id;
        $this->companyId = $first->id;
        $this->secondCompanyId = $second->id;

        $this->widget = $this->product(501, 'Widget');
        $this->gadget = $this->product(502, 'Gadget');

        // Two returns of widgets and one of gadgets, all completed in June.
        $this->move(1, $this->widget, '4', isReturn: true);
        $this->move(2, $this->widget, '6', isReturn: true);
        $this->move(3, $this->gadget, '2', isReturn: true, date: '2026-06-20');

        // Everything a returns figure must not count.
        $this->move(4, $this->widget, '100', isReturn: false);                        // an ordinary delivery
        $this->move(5, $this->widget, '50', isReturn: true, state: 'assigned');       // intended, not arrived
        $this->move(6, $this->widget, '30', isReturn: true, date: '2026-05-20');      // another month
        $this->move(7, $this->widget, '70', isReturn: true, companyId: $this->secondCompanyId);
        $this->move(8, $this->widget, '90', isReturn: true, removed: true);           // unlinked upstream

        // Granted both companies, so that the isolation test can ask about the second and get a
        // figure rather than `no_company_in_scope`. Every `ask()` names its companies explicitly,
        // so the grant widens what can be asked and never what an unqualified question answers.
        $this->user = $this->userWithEverything([$this->companyId, $this->secondCompanyId]);
        $this->actingAs($this->user);
        $this->engine = app(QueryEngine::class);
    }

    // ── What it counts ──────────────────────────────────────────────────────────────────

    #[Test]
    public function the_figure_counts_completed_returns_of_this_company_in_this_period(): void
    {
        $result = $this->ask(['returned_goods_qty', 'returned_goods_movements']);

        self::assertSame('12', $this->plain($result->totals['returned_goods_qty']));
        self::assertSame('3', $this->plain($result->totals['returned_goods_movements']));
    }

    #[Test]
    public function a_return_that_has_not_arrived_is_not_a_return_yet(): void
    {
        // The one condition in this source worth arguing about. A return in any state but `done` is
        // an intention: a customer has said they will send something back. Counting it would put
        // the figure in the period they changed their mind in and take it out again if they never
        // did.
        $withTheIntention = InventoryMovement::query()
            ->withoutGlobalScopes()
            ->where('odoo_id', 5)
            ->sole();

        self::assertSame('assigned', $withTheIntention->state);
        self::assertSame('50.000000', (string) $withTheIntention->quantity);
        self::assertSame('12', $this->plain($this->ask(['returned_goods_qty'])->totals['returned_goods_qty']));
    }

    #[Test]
    public function an_ordinary_delivery_is_not_a_return_however_large(): void
    {
        self::assertSame(
            '12',
            $this->plain($this->ask(['returned_goods_qty'])->totals['returned_goods_qty']),
            'a movement Odoo did not mark as a return was counted as one',
        );
    }

    #[Test]
    public function another_companys_returns_are_not_counted(): void
    {
        self::assertSame('12', $this->plain($this->ask(['returned_goods_qty'])->totals['returned_goods_qty']));

        // And are counted for that company, so the fixture is proving a boundary and not an
        // empty table.
        self::assertSame(
            '70',
            $this->plain($this->ask(['returned_goods_qty'], companyIds: [$this->secondCompanyId])->totals['returned_goods_qty']),
        );
    }

    // ── What it can be cut by ───────────────────────────────────────────────────────────

    #[Test]
    public function returns_read_by_product(): void
    {
        $rows = $this->rows($this->ask(['returned_goods_qty'], ['product']), 'returned_goods_qty');

        self::assertSame(['Gadget' => '2', 'Widget' => '10'], $rows);
    }

    #[Test]
    public function returns_read_by_customer(): void
    {
        // Keyed on the commercial partner, as every other arm of this dimension is: a group
        // returning goods from three of its own sites is one customer with a problem, not three.
        $rows = $this->rows($this->ask(['returned_goods_qty'], ['customer']), 'returned_goods_qty');

        self::assertSame(['Head Office' => '12'], $rows);
    }

    #[Test]
    public function the_source_offers_no_dimension_that_would_read_the_warehouse_out_of_it(): void
    {
        /*
         * The reason returns are a source of their own rather than a filter on a movements source.
         * `inventory_movements` carries `location_odoo_id`, `location_dest_odoo_id` and their two
         * usage columns, which describe a company's internal storage structure, and
         * `partner_odoo_id` on every movement including supplier receipts. A source over all of
         * them would have let a `sales.view` holder group a report by location or by counterparty
         * and read both.
         *
         * Asserted as the absence of a dimension rather than trusted: the registry is the only
         * thing that decides what a source may be cut by, and nothing else would notice a
         * `location` arm being added to this one.
         */
        $offered = array_keys(array_filter(
            DimensionRegistry::all(),
            static fn ($definition): bool => array_key_exists(FactSource::RETURNED_GOODS, $definition->expressions),
        ));

        sort($offered);

        /*
         * `connection` joins `company` here: both name the account a row already belongs to,
         * and neither can widen what the reader may see, because the company filter runs before
         * the grouping does. `location` and `supplier` are the two this list exists to keep out,
         * and adding either would fail this assertion rather than pass unnoticed.
         */
        self::assertSame(['brand', 'category', 'company', 'connection', 'customer', 'product'], $offered);
    }

    // ── What it refuses ─────────────────────────────────────────────────────────────────

    #[Test]
    public function the_source_has_no_currency_column_and_says_where_the_amount_lives(): void
    {
        // A money metric on this source would have to value a returned item at cost or at list,
        // and Odoo answers the second on the credit note. Rather than pick one, the source refuses
        // and the message names `returned_value`'s own basis.
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('credit note');

        FactSource::currencyColumn(FactSource::RETURNED_GOODS);
    }

    #[Test]
    public function the_two_returns_figures_do_not_claim_to_be_the_same_thing(): void
    {
        // The whole point of adding a second returns figure. `returned_value` reads credit notes
        // and `returned_goods_qty` reads goods, and an owner comparing them is seeing something
        // real — unrefunded returns, or refunds with nothing sent back. That only works if each
        // label says which it is.
        $metrics = MetricRegistry::all();

        self::assertSame('Credit-noted value', $metrics['returned_value']->label);
        self::assertSame('Credit-noted quantity', $metrics['returned_qty']->label);
        self::assertSame('Returned goods quantity', $metrics['returned_goods_qty']->label);
        self::assertSame(FactSource::INVOICE_LINES, $metrics['returned_value']->source);
        self::assertSame(FactSource::RETURNED_GOODS, $metrics['returned_goods_qty']->source);
    }

    #[Test]
    public function a_reader_without_the_sales_permission_is_not_offered_the_figure(): void
    {
        $reader = $this->userWith([Permissions::DASHBOARD_VIEW, Permissions::INVENTORY_VIEW], [$this->companyId]);

        self::assertArrayNotHasKey('returned_goods_qty', MetricRegistry::permitted($reader));
        self::assertArrayHasKey('returned_goods_qty', MetricRegistry::permitted($this->user));
    }

    #[Test]
    public function the_figure_names_the_date_it_is_measured_on(): void
    {
        self::assertSame('movement_date', FactSource::dateBasis(FactSource::RETURNED_GOODS));
        self::assertStringContainsString('day the goods moved', FactSource::describe(FactSource::RETURNED_GOODS)['en']);
    }

    // ── Helpers ─────────────────────────────────────────────────────────────────────────

    /** @return array<string, string> */
    private function rows(QueryResult $result, string $metric): array
    {
        $rows = [];

        foreach ($result->rows as $row) {
            $labels = $row->labels;
            $rows[(string) reset($labels)] = $this->plain($row->metrics[$metric]);
        }

        ksort($rows);

        return $rows;
    }

    private function plain(Metric $metric): string
    {
        self::assertTrue($metric->isAvailable(), 'Expected a figure, got '.$metric->state.' ('.($metric->reason ?? '').').');

        $value = (string) $metric->value;

        return str_contains($value, '.') ? rtrim(rtrim($value, '0'), '.') : $value;
    }

    private function ask(array $metrics, array $dimensions = [], ?array $companyIds = null): QueryResult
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
                app(CompanyContext::class)->resolve($this->user, $companyIds ?? [$this->companyId]),
                $range,
                'KWD',
            ),
        );
    }

    private function product(int $odooId, string $name): Product
    {
        return Product::query()->withoutGlobalScopes()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => $odooId,
            'name' => $name,
            'company_id' => null,
            'product_type' => 'consu',
            'is_storable' => true,
            'uom_name' => 'Units',
            'active' => true,
            'synced_at' => now(),
        ]);
    }

    private function move(
        int $odooId,
        Product $product,
        string $quantity,
        bool $isReturn,
        string $state = 'done',
        string $date = '2026-06-10',
        ?int $companyId = null,
        bool $removed = false,
    ): InventoryMovement {
        return InventoryMovement::query()->withoutGlobalScopes()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => $odooId,
            'company_id' => $companyId ?? $this->companyId,
            'reference' => 'WH/IN/'.$odooId,
            'product_id' => $product->id,
            'product_odoo_id' => $product->odoo_id,
            'date' => $date.' 09:00:00',
            'state' => $state,
            'quantity' => $quantity,
            'product_uom_qty' => $quantity,
            'location_usage' => $isReturn ? 'customer' : 'internal',
            'location_dest_usage' => $isReturn ? 'internal' : 'customer',
            'is_return' => $isReturn,
            'partner_odoo_id' => $this->branch()->odoo_id,
            'removed_at' => $removed ? now() : null,
            'synced_at' => now(),
        ]);
    }

    /**
     * A branch of a group, so the customer dimension has a parent to resolve to.
     *
     * Held on the instance and not in a `static`: `RefreshDatabase` truncates between tests, and a
     * cached object would keep an id whose row no longer exists — which shows up as a group with no
     * name rather than as an error.
     */
    private function branch(): Partner
    {
        if ($this->branch !== null) {
            return $this->branch;
        }

        $parent = Partner::query()->withoutGlobalScopes()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => 7000,
            'name' => 'Head Office',
            'display_name' => 'Head Office',
            'commercial_partner_odoo_id' => 7000,
            'is_company' => true,
            'is_customer' => true,
            'is_supplier' => false,
            'active' => true,
            'synced_at' => now(),
        ]);

        return $this->branch = Partner::query()->withoutGlobalScopes()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => 7001,
            'name' => 'Branch',
            'display_name' => 'Head Office, Branch',
            'parent_odoo_id' => $parent->odoo_id,
            'commercial_partner_odoo_id' => $parent->odoo_id,
            'is_company' => false,
            'is_customer' => true,
            'is_supplier' => false,
            'active' => true,
            'synced_at' => now(),
        ]);
    }
}
