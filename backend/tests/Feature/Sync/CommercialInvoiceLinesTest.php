<?php

declare(strict_types=1);

namespace Tests\Feature\Sync;

use App\Domain\Sync\Mappers\InvoiceLineMapper;
use App\Domain\Sync\Support\ReferenceResolver;
use App\Models\Company;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\OdooConnection;
use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Which `account.move.line` rows are a sale, and which are the ledger talking to itself.
 *
 * The owner reported an invoice showing three lines for one product where one was expected.
 * The money was right and the quantity was three times the truth. This file is the reproduction,
 * built entirely from synthetic figures — the reported invoice's customer, number, prices and
 * quantities are the owner's commercial data and are not in this repository.
 *
 * ## The shape that reproduces it
 *
 * An Odoo customer invoice posted under anglo-saxon costing carries, on **one** `account.move`:
 *
 *   - the revenue line — the thing that was sold, at the price it was sold for;
 *   - a debit to Cost of Goods Sold;
 *   - a credit to Stock Interim (Delivered).
 *
 * The last two are one journal entry in two halves. They are equal and opposite, so any sum of
 * money over all three returns the revenue line's figure and looks perfectly correct. **But both
 * halves carry the product and the quantity**, because Odoo needs to know what was costed, so a
 * sum of *quantity* over all three returns three times the quantity sold. That is the entire
 * defect: the one column where the cancelling pair does not cancel.
 *
 * It is invisible in a mock dataset that never posts COGS, and invisible in money, which is why
 * every monetary test in this suite passed while the quantity was wrong.
 *
 * ## What `invoice_items` is for
 *
 * `InvoiceLineMapper`'s own docblock states the rule this file holds it to: *"Only lines that
 * carry a product and belong to a document move are kept; the receivable, payable and tax lines
 * of the same move are the ledger's business, not this table's."* Carrying a product was taken
 * as sufficient evidence of being a sale. It is not — the ledger's own cost entry carries one
 * too. `accounting_entry_lines` is where the ledger lives, and it keeps those rows; they do not
 * also belong here, where a quantity metric will add them up.
 */
final class CommercialInvoiceLinesTest extends TestCase
{
    use RefreshDatabase;

    private OdooConnection $connection;

    private Company $company;

    /** The quantity actually sold, on one line, in the synthetic invoice below. */
    private const SOLD = 1_000;

    protected function setUp(): void
    {
        parent::setUp();

        [$connection] = $this->seedCompanies();

        $this->connection = $connection;
        $this->company = Company::query()->where('odoo_id', 1)->firstOrFail();
    }

    // ── the reproduction ───────────────────────────────────────────────────────────

    #[Test]
    public function the_cost_of_goods_sold_entry_is_not_a_second_sale_of_the_same_goods(): void
    {
        $rows = $this->mapMove($this->aMoveWithItsCostEntry());

        self::assertCount(
            1,
            $rows,
            "One product was sold once, so `invoice_items` holds one line for it.\n"
            ."The other two rows are the two halves of the cost entry for that same sale, and\n"
            .'they are already mirrored into `accounting_entry_lines`, where a ledger belongs.',
        );

        self::assertSame(
            (float) self::SOLD,
            (float) $rows[0]['quantity'],
            'The quantity on the surviving line is the quantity sold.',
        );
    }

    #[Test]
    public function a_quantity_summed_over_the_move_is_the_quantity_sold(): void
    {
        $rows = $this->mapMove($this->aMoveWithItsCostEntry());

        $quantity = array_sum(array_map(
            static fn (array $row): float => (float) $row['quantity'] * (float) $row['sign'],
            $rows,
        ));

        self::assertSame(
            (float) self::SOLD,
            $quantity,
            "This is the figure every product-performance, turnover and reorder metric reads.\n"
            ."A cost entry counted as a sale does not announce itself here: it arrives as a\n"
            .'plausible number that is a whole multiple of the truth.',
        );
    }

    #[Test]
    public function the_money_was_never_wrong_which_is_why_this_was_not_caught(): void
    {
        $rows = $this->mapMove($this->aMoveWithItsCostEntry());

        $money = array_sum(array_map(
            static fn (array $row): float => (float) $row['price_subtotal'],
            $rows,
        ));

        // Recorded as a fact about the defect, not as an assertion that the mapper is correct:
        // the two cost halves are equal and opposite, so they vanish from any monetary total
        // whether they are mirrored or not. A money-only regression suite cannot see this.
        self::assertSame(
            4_000.0,
            $money,
            'The revenue line alone, because the cost entry nets to zero in money.',
        );
    }

    // ── the rule, as a query ───────────────────────────────────────────────────────

    #[Test]
    public function the_rule_groups_its_or_on_a_raw_builder_and_does_not_leak_past_an_earlier_where(): void
    {
        $query = DB::table('invoice_items as f')->where('f.company_id', 7);
        InvoiceItem::commercialLineCondition($query, 'f.display_type');

        /*
         * Asserted on the RAW builder, because that is the path with no safety net. Laravel wraps
         * the where-clauses a model scope adds when one of them is an `or`, so the Eloquent form is
         * grouped whether or not anyone writes the closure — a test against `commercialLines()`
         * passes with the grouping deliberately removed, and proves Laravel's behaviour rather than
         * this rule's. The raw builder has no such wrapping, and the analytics engine reads this
         * table through raw builders.
         *
         * Ungrouped, this compiles to `f.company_id = 7 and f.display_type in ('product') or
         * f.display_type is null`. `or` binds last, so the company predicate applies only to the
         * left arm: every null-typed line of every other company is returned. That is a
         * cross-company disclosure which presents as a figure slightly too large, never as an
         * error.
         */
        self::assertStringContainsString(
            '"f"."company_id" = 7 and ("f"."display_type" in (\'product\') or "f"."display_type" is null)',
            $query->toRawSql(),
            'The two terms of the rule must be bracketed together, or the company predicate '
            .'binds to only one of them.',
        );
    }

    #[Test]
    public function a_row_the_mirror_knows_nothing_about_is_still_counted(): void
    {
        // Null means "this mirror does not know", and it is what every row written before the
        // column existed holds. Excluding it would empty every quantity figure in the application
        // the moment this migration ran — the loudest possible version of the quiet error this
        // whole change is about.
        self::assertContains(null, InvoiceItem::COMMERCIAL_LINE_KINDS);
    }

    // ── the fixture ────────────────────────────────────────────────────────────────

    /**
     * One sale, as Odoo posts it when stock is valued at the point of delivery.
     *
     * Synthetic throughout. 1,000 units sold at 5.000 with a 20% discount — 4,000.000 of
     * revenue — costed at 1.500 the unit, so 1,500.000 of cost debited and the same credited
     * back out of the interim stock account.
     *
     * `display_type` carries the value Odoo gives each kind of line. `line_section` and
     * `line_note` are the two this mapper already knows; the cost halves carry another, and the
     * revenue line carries the one that means "this is a document line".
     *
     * @return list<array<string, mixed>>
     */
    private function aMoveWithItsCostEntry(): array
    {
        $product = $this->storeProduct();
        $invoice = $this->storeInvoice();

        $line = fn (int $id, string $displayType, string $unit, string $subtotal, array $extra = []): array => [
            'id' => $id,
            'move_id' => [$invoice->odoo_id, $invoice->name],
            'company_id' => [1, 'First Company'],
            'product_id' => [$product->odoo_id, $product->name],
            'name' => 'Synthetic product',
            'quantity' => (string) self::SOLD,
            'price_unit' => $unit,
            'price_subtotal' => $subtotal,
            'price_total' => $subtotal,
            'currency_id' => [1, 'KWD'],
            'display_type' => $displayType,
            ...$extra,
        ];

        return [
            // What was sold: 1,000 at 5.000 less 20%.
            $line(7001, 'product', '5.000', '4000.000', ['discount' => '20.0']),

            // What it cost, debited to the expense account …
            $line(7002, 'cogs', '1.500', '1500.000', ['discount' => 0]),

            // … and credited back out of the interim stock account. One entry, two halves.
            $line(7003, 'cogs', '-1.500', '-1500.000', ['discount' => 0]),
        ];
    }

    // ── helpers ────────────────────────────────────────────────────────────────────

    /**
     * @param  list<array<string, mixed>>  $records
     * @return list<array<string, mixed>>
     */
    private function mapMove(array $records): array
    {
        $mapper = app(InvoiceLineMapper::class);
        $resolver = new ReferenceResolver($this->connection->id);
        $mapper->preload($records, $resolver);

        $rows = [];

        foreach ($records as $record) {
            $row = $mapper->map($record, $this->connection, $resolver);

            if ($row !== null) {
                $rows[] = $row;
            }
        }

        return $rows;
    }

    private function storeProduct(): Product
    {
        return Product::query()->firstOrCreate(
            ['odoo_connection_id' => $this->connection->id, 'odoo_id' => 905],
            [
                'company_id' => null,
                'name' => 'Synthetic product',
                'default_code' => 'SKU-905',
                'product_type' => 'consu',
                'is_storable' => true,
                'uom_name' => 'Units',
                'list_price' => '5.000',
                'standard_price' => '1.500',
                'currency_code' => 'KWD',
                'active' => true,
                'synced_at' => now(),
            ],
        );
    }

    private function storeInvoice(): Invoice
    {
        return Invoice::query()->firstOrCreate(
            ['odoo_connection_id' => $this->connection->id, 'odoo_id' => 6005],
            [
                'company_id' => $this->company->id,
                'name' => 'INV/TEST/0005',
                'partner_odoo_id' => 105,
                'commercial_partner_odoo_id' => 105,
                'partner_name' => 'Synthetic Customer',
                'move_type' => 'out_invoice',
                'date' => '2026-06-02',
                'invoice_date' => '2026-06-02',
                'invoice_date_due' => '2026-07-02',
                'state' => 'posted',
                'payment_state' => 'not_paid',
                'currency_code' => 'KWD',
                'company_currency_code' => 'KWD',
                'amount_untaxed' => '4000.000',
                'amount_tax' => '0.000',
                'amount_total' => '4000.000',
                'amount_residual' => '4000.000',
                'synced_at' => now(),
            ],
        );
    }
}
