<?php

declare(strict_types=1);

namespace Tests\Feature\Analytics;

use App\Domain\Access\CompanyContext;
use App\Domain\Analytics\Kpi\FinanceMetrics;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Kpi\SalesMetrics;
use App\Domain\Analytics\KpiDefinitions;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Intelligence\AnalyticsQuery;
use App\Domain\Intelligence\MetricRegistry;
use App\Domain\Intelligence\QueryEngine;
use App\Models\AccountingAccount;
use App\Models\AccountingEntry;
use App\Models\AccountingEntryLine;
use App\Models\Company;
use App\Models\Product;
use App\Models\SalesOrder;
use App\Models\SalesOrderItem;
use App\Models\User;
use Brick\Math\BigDecimal;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\SaysWhatWasRead;
use Tests\TestCase;

/**
 * Two engines publish a figure called gross profit. This is the test that says when they
 * agree, and names every reason they are allowed to differ.
 *
 * Section 8 and section 59 forbid "duplicate financial calculation engines", and five
 * reviewers read that as an instruction to merge these two. It is not, and merging them would
 * delete a capability the same brief requires:
 *
 *   **The books** — `FinanceMetrics::grossProfit()`. Posted ledger income less posted
 *   cost-of-revenue, on the accounting date. This is what an accountant will reconcile, and it
 *   is the only one of the two that can be. It is not grouped by product, brand or customer.
 *   (The ledger table does carry `product_odoo_id` and `partner_odoo_id` — an earlier draft of
 *   this comment said it did not, which was wrong. It carries no brand or category column, and
 *   whether Odoo fills the product in on a cost-of-goods entry is not established here: the
 *   fixtures leave it null, which says nothing either way about a real instance.)
 *
 *   An earlier draft also said the ledger was not reachable by a grouped query at all, because
 *   no fact source read `accounting_entry_lines`. That stopped being true with
 *   `FactSource::OPERATING_EXPENSE_LINES`, which reads posted expense lines so §18's operating
 *   expenses can be cut by account. It changes nothing about gross profit: that source holds
 *   the cost side of the ledger with cost of revenue deliberately excluded, so neither of the
 *   two figures below is computed from it, and the reason the books cannot be grouped by
 *   product is now the columns rather than the reach.
 *
 *   **The sale** — `MetricRegistry`'s `gross_profit`. Line revenue less the cost Odoo recorded
 *   on that line, on the order date. This one *has* a product dimension, which is the whole
 *   reason it exists — section 9's product rankings by profit and by margin, section 17, and
 *   section 18 are all questions the ledger, as this application reads it, cannot answer.
 *
 * So they are not two implementations of one number. They are two different questions, and the
 * defect was never the arithmetic — both engines compute their own definition correctly, and
 * both refuse rather than treat an absent cost as zero. The defect was that they published
 * under the same label, in both languages, so an owner reading 7,500 on one screen and 7,000
 * on another had nothing to go on.
 *
 * The fixture below is one trade, entered the way Odoo would enter it, and small enough to add
 * up on paper:
 *
 *   100 units sold at 120.000           12,000.000 revenue
 *   the same 100 units cost  45.000      4,500.000 cost
 *                                      ────────────
 *   gross profit, either way             7,500.000
 *
 * The first test is that both engines say 7,500.000 about it. Everything after that adds one
 * ordinary business event and shows which engine moves, because an owner who can see *why* two
 * figures differ does not need them to be the same.
 */
final class ProfitBasisTest extends TestCase
{
    use RefreshDatabase;
    use SaysWhatWasRead;

    private const REVENUE = '12000.000';

    private const COST = '4500.000';

    private const PROFIT = '7500.000';

    private int $connectionId;

    private Company $company;

    private User $user;

    private Product $product;

    private FinanceMetrics $finance;

    private QueryEngine $engine;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedPermissions();

        [$connection, $first] = $this->seedCompanies();
        $this->connectionId = $connection->id;
        $this->company = $first;

        foreach ([
            [5001, '4000', 'Sales of goods', 'income'],
            [5002, '5000', 'Cost of goods sold', 'expense_direct_cost'],
            [5003, '6000', 'Administrative expenses', 'expense'],
        ] as [$odooId, $code, $name, $type]) {
            AccountingAccount::query()->create([
                'odoo_connection_id' => $this->connectionId,
                'odoo_id' => $odooId,
                'company_id' => $this->company->id,
                'code' => $code,
                'name' => $name,
                'account_type' => $type,
                'synced_at' => now(),
            ]);
        }

        $this->product = Product::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => 9001,
            'company_id' => $this->company->id,
            'name' => 'Nitrile gloves, box of 100',
            'product_type' => 'consu',
            'is_storable' => true,
            'uom_name' => 'Units',
            'list_price' => '120.000',
            'standard_price' => '45.000',
            'currency_code' => 'KWD',
            'active' => true,
            'synced_at' => now(),
        ]);

        // The sale, as the order and its line.
        $this->sale(7001, '2026-05-10', qty: '100', unitPrice: '120.000', unitCost: '45.000');

        // The same sale, as the books: income credited, cost of goods debited, on the same day.
        $this->journal(8001, '2026-05-10', [
            ['Sales of goods', 'income', '0', self::REVENUE],
            ['Cost of goods sold', 'expense_direct_cost', self::COST, '0'],
        ]);

        $this->user = $this->userWithEverything([$this->company->id]);
        $this->actingAs($this->user);
        $this->finance = app(FinanceMetrics::class);
        $this->engine = app(QueryEngine::class);
    }

    #[Test]
    public function one_clean_trade_gives_both_engines_the_same_answer(): void
    {
        // This is the case the documentation promises: nothing unusual happened, so the books
        // and the sales lines describe the same trade and arrive at the same figure. If this
        // test ever fails, one of the two engines has a bug — unlike every test below it, where
        // a difference is the correct outcome.
        self::assertSame(self::PROFIT, $this->booksProfit());
        self::assertSame(self::PROFIT, $this->salesProfit());
    }

    #[Test]
    public function an_order_confirmed_and_not_yet_shipped_moves_the_sale_and_not_the_books(): void
    {
        // The largest divergence of the lot, and the most ordinary. The sales metric multiplies
        // `purchase_price` by `product_uom_qty` — the quantity **ordered**. `qty_delivered` and
        // `qty_invoiced` are carried by the sync and published as metrics of their own, and
        // neither enters this one. So a confirmed order lands in the month it was confirmed,
        // whole, whether or not a single box has left the warehouse.
        //
        // The books cannot see it at all until Odoo posts something: the cost when the goods
        // move, the revenue when the invoice is raised. Until then there is nothing to read.
        $this->sale(7009, '2026-05-25', qty: '50', unitPrice: '120.000', unitCost: '45.000', qtyDelivered: '0');

        // 50 × (120.000 − 45.000) = 3,750.000 on top of the clean trade's 7,500.000.
        self::assertSame('11250.000', $this->salesProfit());

        // The books are untouched, because nothing was posted for it.
        self::assertSame(self::PROFIT, $this->booksProfit());

        // And the gap is exactly the unshipped order, which is the point: the difference is not
        // an error in either engine, it is the question each of them answers.
        self::assertSame(
            '3750.000',
            (string) BigDecimal::of($this->salesProfit())->minus($this->booksProfit())->toScale(3),
        );
    }

    #[Test]
    public function a_line_with_no_recorded_cost_moves_the_sale_and_not_the_books(): void
    {
        // A service line, or a product whose cost Odoo never recorded. The books still know
        // what was invoiced and what it cost, because an accountant posted both. The sales
        // engine excludes the line and says how many it excluded, which is the behaviour
        // "never mark unavailable data as zero" asks for — but it means the sale's revenue and
        // the books' revenue are now about different populations.
        $this->sale(7002, '2026-05-12', qty: '10', unitPrice: '50.000', unitCost: null);

        self::assertSame(self::PROFIT, $this->booksProfit(), 'the books are unchanged');
        self::assertSame(self::PROFIT, $this->salesProfit(), 'the uncosted line is excluded, not costed at zero');

        // And the exclusion is declared rather than silent: the companion counts say one line
        // of two carried no cost, so a reader can see the figure is about part of the period.
        $result = $this->sales(['gross_profit', 'revenue', 'revenue_with_cost']);

        self::assertSame('12500.000', $this->amount($result['revenue']), 'all revenue, costed or not');
        self::assertSame(self::REVENUE, $this->amount($result['revenue_with_cost']), 'the margin denominator');
        self::assertSame(1, $result['gross_profit']->meta['lines_without_cost'] ?? null);
    }

    #[Test]
    public function a_cost_posted_in_a_later_month_moves_the_books_and_not_the_sale(): void
    {
        // Goods shipped in May, the cost entry posted in June — a month-end that closed before
        // the stock move was valued. This is the commonest reason the two figures differ in a
        // real business, and it needs a second trade in the period to show properly, because a
        // month whose *only* cost entry has slipped is the next test, not this one.
        //
        //   trade one   12,000.000 revenue   4,500.000 cost   (its cost slips to June)
        //   trade two    2,000.000 revenue   1,200.000 cost   (correctly timed)
        //              ───────────────────────────────────
        //   May books   14,000.000 revenue   1,200.000 cost  → 12,800.000 profit
        //   May sales                                        →  8,300.000 profit
        //
        // The books are overstated by exactly the cost that slipped, and both engines are
        // right about their own question: the ledger reports what was posted in May, and the
        // sales engine reports what each line cost whenever the entry was made.
        $this->sale(7003, '2026-05-14', qty: '20', unitPrice: '100.000', unitCost: '60.000');
        $this->journal(8003, '2026-05-14', [
            ['Sales of goods', 'income', '0', '2000.000'],
            ['Cost of goods sold', 'expense_direct_cost', '1200.000', '0'],
        ]);

        self::assertSame('8300.000', $this->booksProfit(), 'both trades, both costs, in May');
        self::assertSame('8300.000', $this->salesProfit(), 'and the sales engine agrees');

        AccountingEntryLine::query()
            ->withoutGlobalScopes()
            ->where('move_odoo_id', 8001)
            ->whereIn('account_type', AccountingEntryLine::COGS_TYPES)
            ->update(['date' => '2026-06-10']);

        self::assertSame('12800.000', $this->booksProfit(), 'May kept the revenue and lost one cost');
        self::assertSame('8300.000', $this->salesProfit(), 'each line still carries its own cost');
    }

    #[Test]
    public function a_period_with_no_cost_entry_at_all_is_refused_by_the_books(): void
    {
        // The same slip, in a month with nothing else in it. The ledger does not report
        // 12,000.000 of profit on 12,000.000 of revenue — it refuses, because a cost of zero
        // would read as a 100% margin. Pinned separately because it is the property that makes
        // the books figure trustworthy, and it is the property a "reconciliation" between the
        // two engines would be most tempted to trade away.
        AccountingEntryLine::query()
            ->withoutGlobalScopes()
            ->whereIn('account_type', AccountingEntryLine::COGS_TYPES)
            ->update(['date' => '2026-06-10']);

        $books = $this->finance->grossProfit($this->context());

        self::assertFalse($books->isAvailable());
        self::assertSame('no_cost_basis', $books->reason);
        self::assertSame(self::PROFIT, $this->salesProfit(), 'the line still carries its own cost');
    }

    #[Test]
    public function a_write_off_to_cost_of_goods_moves_the_books_and_not_the_sale(): void
    {
        // Damaged stock written off to the cost-of-goods account. It is a cost of revenue by
        // the chart of accounts and the ledger counts it, correctly. Nothing was sold, so no
        // sales line exists and the sales engine cannot see it at all. An owner comparing the
        // two screens is seeing exactly this: the gap between what was sold and what it cost
        // the business.
        $this->journal(8002, '2026-05-20', [
            ['Cost of goods sold', 'expense_direct_cost', '500.000', '0'],
            ['Administrative expenses', 'expense', '0', '500.000'],
        ]);

        self::assertSame('7000.000', $this->booksProfit(), 'the write-off is a cost of revenue');
        self::assertSame(self::PROFIT, $this->salesProfit(), 'no line was sold, so no line changed');
    }

    #[Test]
    public function neither_engine_shows_a_profit_it_has_no_cost_for(): void
    {
        // The one thing both engines already agree on, and the reason neither can be replaced
        // by the other's fallback: a costless profit reads as a 100% margin, so both refuse.
        // Named here because it is the property most at risk if anyone ever "reconciles" them.
        AccountingEntryLine::query()
            ->withoutGlobalScopes()
            ->whereIn('account_type', AccountingEntryLine::COGS_TYPES)
            ->delete();

        SalesOrderItem::query()->withoutGlobalScopes()->update(['purchase_price' => null]);

        $books = $this->finance->grossProfit($this->context());
        $sale = $this->sales(['gross_profit'])['gross_profit'];

        self::assertFalse($books->isAvailable());
        self::assertFalse($sale->isAvailable());
        self::assertSame('no_cost_basis', $books->reason);
        self::assertSame('no_cost_basis', $sale->reason);
    }

    #[Test]
    public function the_two_figures_do_not_publish_under_one_label(): void
    {
        // The defect this file was written for. Before this change both engines labelled their
        // figure "Gross profit" and «إجمالي الربح», in a product where the dashboard shows one
        // and the Sales screen shows the other. An owner had no way to tell which was which.
        $books = KpiDefinitions::all()['gross_profit'];
        $sale = MetricRegistry::get('gross_profit');

        self::assertNotSame($books['name'], $sale->label, 'two engines, two labels, in English');
        self::assertNotSame($books['name_ar'], $sale->labelAr, 'and in Arabic');

        // Each label has to say which basis it is, not merely differ from the other. The books
        // say books; the sales figure says orders, because it is measured on the quantity
        // ordered and an order need not have shipped.
        self::assertStringContainsString('books', strtolower($books['name']));
        self::assertStringContainsString('orders', strtolower($sale->label));

        // In Arabic too, where a reader has no English word to fall back on.
        self::assertStringContainsString("\u{0627}\u{0644}\u{062f}\u{0641}\u{0627}\u{062a}\u{0631}", $books['name_ar']);
        self::assertStringContainsString("\u{0623}\u{0648}\u{0627}\u{0645}\u{0631} \u{0627}\u{0644}\u{0628}\u{064a}\u{0639}", $sale->labelAr);

        // And the same for the other two ids both engines publish under one group.
        foreach (['cost_of_sales', 'margin_percent' => 'gross_margin_percent'] as $saleId => $booksId) {
            $saleId = is_int($saleId) ? $booksId : $saleId;
            $booksLabel = strtolower(KpiDefinitions::all()[$booksId]['name']);
            $saleLabel = strtolower(MetricRegistry::get($saleId)->label);

            self::assertStringContainsString('books', $booksLabel, $booksId.' names its basis');
            self::assertStringContainsString('orders', $saleLabel, $saleId.' names its basis');
        }
    }

    #[Test]
    public function on_one_clean_trade_every_shared_id_gives_the_same_answer(): void
    {
        // The whole overlap, not the one instance of it: seven metric ids are declared by both
        // engines, and on a trade the books and the lines both describe correctly, every one
        // of the seven agrees. That is the finding that settles what section 59 is about here.
        // These are not two engines computing different arithmetic for the same quantity —
        // they agree whenever the world is simple enough for both to see the same thing. What
        // separates them is which events each one can see at all, and the four tests above
        // name those events one at a time.
        //
        // Written as a loop over the intersection so that an eighth shared id added later is
        // governed by the same rule without anyone remembering to extend this file. A new id
        // that disagrees here is a real defect in one of the two engines, not a labelling
        // question — a labelling question only arises for the divergences above, which are
        // caused by events, not by arithmetic.
        //
        // The loop only governs an id if it reaches `$answers`, and for a cycle it did not:
        // `dashboardValue()` ended in `default => null`, a null pair was skipped without a
        // word, and `ledger_revenue` — shared by both registries since the ledger work landed —
        // was compared by nothing while this comment said every shared id was. So the two
        // assertions below are the loop's own guard: every shared id must resolve on both
        // sides, in the same order, and `dashboardValue()` fails rather than returning null
        // for an id it does not name.
        // Nobody has paid yet, which is known only because the payments were read.
        $this->wasRead($this->connectionId, 'payments');

        $shared = array_values(array_intersect(array_keys(KpiDefinitions::all()), array_keys(MetricRegistry::all())));

        self::assertNotEmpty($shared, 'if nothing is shared, this test has stopped testing anything');

        $answers = [];

        foreach ($shared as $id) {
            $books = $this->dashboardValue($id);
            $sale = $this->salesValue($id);

            if ($books !== null && $sale !== null) {
                $answers[$id] = [$books, $sale];
            }
        }

        self::assertSame(
            $shared,
            array_keys($answers),
            'a shared id was dropped from the comparison instead of failing it',
        );

        foreach ($answers as $id => [$books, $sale]) {
            self::assertSame($books, $sale, $id.' is declared by both engines and they disagree on one clean trade');
        }
    }

    /** The dashboard's answer for one metric id, or null where it does not publish a figure. */
    private function dashboardValue(string $id): ?string
    {
        $metric = match ($id) {
            'gross_profit' => $this->finance->grossProfit($this->context()),
            'cost_of_sales' => $this->finance->costOfSales($this->context()),
            'collections' => $this->finance->collections($this->context()),
            'operating_expenses' => $this->finance->operatingExpenses($this->context()),
            'unclassified_expenses' => $this->finance->unclassifiedExpenses($this->context()),
            'operating_profit' => $this->finance->operatingProfit($this->context()),
            'order_count' => app(SalesMetrics::class)->confirmedOrderCount($this->context()),
            'average_order_value' => app(SalesMetrics::class)->averageOrderValue($this->context()),
            'ledger_revenue' => $this->finance->ledgerRevenue($this->context()),
            /*
             * Not `null`. An id this method does not name is a shared id nothing compares, and
             * returning null for it made the loop above skip it in silence — which is how
             * `ledger_revenue` went a cycle without being compared while the comment above said
             * the whole overlap was. The next shared id added to both registries fails here, by
             * name, until somebody resolves it on the dashboard side.
             */
            default => self::fail($id.' is declared by both engines and this file does not resolve it'),
        };

        return $metric?->isAvailable() === true ? (string) $metric->decimal() : null;
    }

    /** The BI engine's answer for the same id. */
    private function salesValue(string $id): ?string
    {
        $metric = $this->sales([$id])[$id] ?? null;

        return $metric?->isAvailable() === true ? (string) $metric->decimal() : null;
    }

    private function booksProfit(): string
    {
        return $this->amount($this->finance->grossProfit($this->context()));
    }

    private function salesProfit(): string
    {
        return $this->amount($this->sales(['gross_profit'])['gross_profit']);
    }

    /**
     * @param  list<string>  $metrics
     * @return array<string, Metric>
     */
    private function sales(array $metrics): array
    {
        $range = $this->range();

        return $this->engine->run(
            AnalyticsQuery::fromArray(['metrics' => $metrics, 'totals' => true], $this->user, $range),
            $this->context(),
        )->totals;
    }

    private function range(): DateRange
    {
        return DateRange::of('2026-05-01', '2026-05-31');
    }

    private function context(): MetricContext
    {
        return MetricContext::from(
            app(CompanyContext::class)->resolve($this->user, [$this->company->id]),
            $this->range(),
            'KWD',
        );
    }

    private function amount(Metric $metric): string
    {
        self::assertTrue($metric->isAvailable(), 'Expected a figure, got '.$metric->state.'.');

        return (string) $metric->decimal();
    }

    private function sale(
        int $odooId,
        string $date,
        string $qty,
        string $unitPrice,
        ?string $unitCost,
        ?string $qtyDelivered = null,
    ): void {
        // Delivered quantity defaults to the whole order, because that is the ordinary case.
        // Passing a smaller one describes an order Odoo has confirmed and not yet shipped.
        $qtyDelivered ??= $qty;
        $shipped = BigDecimal::of($qtyDelivered)->isPositive();

        $net = (string) BigDecimal::of($unitPrice)->multipliedBy($qty)->toScale(3);

        $order = SalesOrder::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => $odooId,
            'company_id' => $this->company->id,
            'name' => 'SO/'.$odooId,
            'partner_odoo_id' => 601,
            'commercial_partner_odoo_id' => 601,
            'partner_name' => 'Marina Medical Centre',
            'date_order' => $date.' 09:00:00',
            'state' => 'sale',
            'invoice_status' => $shipped ? 'invoiced' : 'to invoice',
            'delivery_status' => $shipped ? 'full' : 'pending',
            'currency_code' => 'KWD',
            'company_currency_code' => 'KWD',
            'amount_untaxed' => $net,
            'amount_tax' => '0',
            'amount_total' => $net,
            'synced_at' => now(),
        ]);

        SalesOrderItem::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => $odooId * 10,
            'sales_order_id' => $order->id,
            'order_odoo_id' => $order->odoo_id,
            'company_id' => $this->company->id,
            'product_id' => $this->product->id,
            'product_odoo_id' => $this->product->odoo_id,
            'name' => $this->product->name,
            'product_uom_qty' => $qty,
            'qty_delivered' => $qtyDelivered,
            'qty_invoiced' => $qtyDelivered,
            'price_unit' => $unitPrice,
            'discount' => '0',
            'price_subtotal' => $net,
            'price_tax' => '0',
            'price_total' => $net,
            'purchase_price' => $unitCost,
            'currency_code' => 'KWD',
            'sequence' => 10,
            'order_date' => $date.' 09:00:00',
            'synced_at' => now(),
        ]);
    }

    /**
     * @param  list<array{string, string, string, string}>  $lines
     */
    private function journal(int $odooId, string $date, array $lines): void
    {
        $entry = AccountingEntry::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => $odooId,
            'company_id' => $this->company->id,
            'name' => 'JE/'.$odooId,
            'date' => $date,
            'state' => 'posted',
            'move_type' => 'entry',
            'amount_total_signed' => '0',
            'currency_code' => 'KWD',
        ]);

        foreach ($lines as $index => [$label, $accountType, $debit, $credit]) {
            AccountingEntryLine::query()->create([
                'odoo_connection_id' => $this->connectionId,
                'odoo_id' => $odooId * 100 + $index,
                'company_id' => $this->company->id,
                'move_odoo_id' => $odooId,
                'accounting_entry_id' => $entry->id,
                'move_name' => $entry->name,
                'move_type' => 'entry',
                'move_state' => 'posted',
                'account_code' => str_starts_with($accountType, 'income') ? '4000' : ($accountType === 'expense_direct_cost' ? '5000' : '6000'),
                'account_type' => $accountType,
                'internal_group' => str_starts_with($accountType, 'income') ? 'income' : 'expense',
                'journal_type' => 'general',
                'date' => $date,
                'name' => $label,
                'debit' => $debit,
                'credit' => $credit,
                'balance' => (string) BigDecimal::of($debit)->minus($credit)->toScale(3),
                'currency_code' => 'KWD',
                'company_currency_code' => 'KWD',
                'amount_residual' => '0',
                'reconciled' => false,
                'synced_at' => now(),
            ]);
        }

    }
}
