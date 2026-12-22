<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Domain\Legal\Tax\RateDecision;
use Illuminate\Support\Facades\DB;

/**
 * A posted sale in the mirror, with every row a real one has.
 *
 * {@see RateDecision} reads a sale through six left joins — the line, its
 * invoice, that invoice's partner and fiscal position, the line's product and that product's
 * category — and a fixture that writes only the line proves nothing about the joins. Written once
 * here for the same reason {@see BuildsAnApprovedRule} exists: a second copy is how two tests come
 * to disagree about what a sale looks like.
 *
 * Every id is an Odoo id and every join is narrowed to the connection, because Odoo numbers each
 * database from one and two connections will both hold a product 42. The helpers return the Odoo
 * id they wrote, which is what the line references.
 */
trait BuildsASale
{
    /** Odoo ids are the test's own; a counter keeps them unique across one test's fixtures. */
    private int $nextOdooId = 700_000;

    private function anOdooId(): int
    {
        return ++$this->nextOdooId;
    }

    /**
     * A product, its category, and the kind Odoo says it is.
     *
     * The category row is written whenever a name is given, so `product_categories.complete_name`
     * is reachable through the product's `category_odoo_id` — the path the decision actually
     * walks, rather than a column on the product that would make the join untested.
     */
    private function aProduct(
        int $connectionId,
        ?string $category = null,
        string $kind = 'consu',
        ?string $reference = null,
    ): int {
        $productOdooId = $this->anOdooId();
        $categoryOdooId = null;

        if ($category !== null) {
            $categoryOdooId = $this->anOdooId();

            DB::table('product_categories')->insert([
                'odoo_connection_id' => $connectionId,
                'odoo_id' => $categoryOdooId,
                'name' => $category,
                'complete_name' => $category,
                'active' => true,
                'synced_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        DB::table('products')->insert([
            'odoo_connection_id' => $connectionId,
            'odoo_id' => $productOdooId,
            'name' => 'Fixture product '.$productOdooId,
            'default_code' => $reference,
            'category_odoo_id' => $categoryOdooId,
            'product_type' => $kind,
            'active' => true,
            'synced_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $productOdooId;
    }

    /** A customer: where it is, whether it is a company, and whether a tax number is recorded. */
    private function aCustomer(
        int $connectionId,
        int $companyId,
        ?string $country = null,
        bool $isCompany = true,
        ?string $taxNumber = null,
    ): int {
        $odooId = $this->anOdooId();

        DB::table('partners')->insert([
            'odoo_connection_id' => $connectionId,
            'odoo_id' => $odooId,
            'company_id' => $companyId,
            'name' => 'Fixture customer '.$odooId,
            'display_name' => 'Fixture customer '.$odooId,
            'is_company' => $isCompany,
            'is_customer' => true,
            'is_supplier' => false,
            'customer_rank' => 1,
            'supplier_rank' => 0,
            'vat' => $taxNumber,
            'country_code' => $country,
            'active' => true,
            'synced_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $odooId;
    }

    /** A fiscal position by name — Odoo's own mapping of which tax regime a customer falls under. */
    private function aFiscalPosition(int $connectionId, int $companyId, string $name): int
    {
        $odooId = $this->anOdooId();

        DB::table('fiscal_positions')->insert([
            'odoo_connection_id' => $connectionId,
            'odoo_id' => $odooId,
            'company_id' => $companyId,
            'name' => $name,
            'auto_apply' => false,
            'vat_required' => false,
            'active' => true,
            'synced_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $odooId;
    }

    /**
     * One posted document: an invoice, one commercial line, and the tax row Odoo posted with it.
     *
     * Both sides on purpose. The recorded tax is read from `invoice_taxes` and the estimate from
     * the line, so a fixture that writes one of the two can make a test pass for the wrong reason
     * — a difference of nought because there was nothing on either side.
     *
     * `$tax` of null writes **no** `invoice_taxes` row at all, which is what Odoo does for a line
     * that bore no tax. That shape is the one the rate decision exists to catch, so it has to be
     * expressible.
     *
     * `$companyBase` is what Odoo posted the document at in the company's own currency, for one
     * issued in another. It is what `amount_untaxed_signed` holds, signed as Odoo signs it: a
     * supplier's bill is negative and the credit note against it positive.
     *
     * @param  array{product?: ?int, customer?: ?int, fiscal_position?: ?int, display_type?: ?string}  $on
     */
    private function aSale(
        int $connectionId,
        int $companyId,
        string $moveType,
        string $base,
        ?string $tax = null,
        string $state = 'posted',
        int $sign = 1,
        bool $removed = false,
        string $date = '2026-02-15',
        string $currency = 'KWD',
        array $on = [],
        ?string $companyBase = null,
        // The currency the company keeps its books in, which is not always the document's.
        string $bookCurrency = 'KWD',
    ): int {
        $odooId = $this->anOdooId();
        $companyBase ??= $base;
        $addsToTheBooks = in_array($moveType, ['out_invoice', 'out_receipt', 'in_refund'], true);

        $invoiceId = DB::table('invoices')->insertGetId([
            'odoo_connection_id' => $connectionId,
            'odoo_id' => $odooId,
            'company_id' => $companyId,
            'name' => 'INV-'.$odooId,
            'move_type' => $moveType,
            'state' => $state,
            'payment_state' => 'not_paid',
            'partner_odoo_id' => $on['customer'] ?? null,
            'fiscal_position_odoo_id' => $on['fiscal_position'] ?? null,
            'invoice_date' => $date,
            'date' => $date,
            'currency_code' => $currency,
            'amount_untaxed' => $base,
            'amount_tax' => $tax ?? '0',
            'amount_total' => bcadd($base, $tax ?? '0', 3),
            'amount_residual' => '0',
            'amount_untaxed_signed' => $addsToTheBooks ? $companyBase : bcmul($companyBase, '-1', 3),
            'company_currency_code' => $bookCurrency,
            'removed_at' => $removed ? now() : null,
            'synced_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('invoice_items')->insert([
            'odoo_connection_id' => $connectionId,
            'odoo_id' => $odooId,
            'invoice_id' => $invoiceId,
            'move_odoo_id' => $odooId,
            'company_id' => $companyId,
            'product_odoo_id' => $on['product'] ?? null,
            'name' => 'Fixture line '.$odooId,
            'quantity' => '1',
            'price_unit' => $base,
            'discount' => '0',
            'price_subtotal' => $base,
            'price_total' => bcadd($base, $tax ?? '0', 3),
            'currency_code' => $currency,
            'move_type' => $moveType,
            'move_state' => $state,
            'invoice_date' => $date,
            'sign' => $sign,
            // §13's P1: what Odoo said this row was. A fixture that leaves it null is testing the
            // pre-migration shape, which is a different test and has its own.
            'display_type' => array_key_exists('display_type', $on) ? $on['display_type'] : 'product',
            'removed_at' => $removed ? now() : null,
            'synced_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        if ($tax !== null) {
            DB::table('invoice_taxes')->insert([
                'odoo_connection_id' => $connectionId,
                'odoo_id' => $odooId,
                'invoice_id' => $invoiceId,
                'move_odoo_id' => $odooId,
                'company_id' => $companyId,
                'name' => 'VAT',
                'base_amount_company' => $companyBase,
                'tax_amount_company' => $tax,
                'tax_amount' => $tax,
                'currency_code' => $currency,
                'company_currency_code' => $bookCurrency,
                'move_type' => $moveType,
                'move_state' => $state,
                'invoice_date' => $date,
                'sign' => $sign,
                'removed_at' => $removed ? now() : null,
                'synced_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        return $odooId;
    }
}
