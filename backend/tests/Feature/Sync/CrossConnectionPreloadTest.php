<?php

declare(strict_types=1);

namespace Tests\Feature\Sync;

use App\Domain\Sync\PostSyncPasses;
use App\Domain\Sync\SyncRunner;
use App\Models\Company;
use App\Models\OdooConnection;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\RecordingProvider;
use Tests\TestCase;

/**
 * A mapper's own preload must read its own account's mirror.
 *
 * The mappers that need more than a local id from a parent row — an invoice's `move_type`, a
 * location's `usage`, a journal's `type` — do not go through `ReferenceResolver`; they run
 * their own `DB::table` lookup. Keyed on `odoo_id` alone those lookups answer with whichever
 * account's row the database returns, because two Odoo installations number their records
 * independently and the tables carry no UNIQUE index on `odoo_id` by itself.
 *
 * Every case here holds the same Odoo id under both connections and syncs the SECOND one, with
 * the first account's row inserted LAST so an unscoped `whereIn` hands back the wrong one.
 * `tests/Architecture/MapperScopeTest.php` is the structural half; this is the behaviour.
 */
final class CrossConnectionPreloadTest extends TestCase
{
    use RefreshDatabase;

    private OdooConnection $alpha;

    private OdooConnection $beta;

    private Company $alphaCompany;

    private Company $betaCompany;

    protected function setUp(): void
    {
        parent::setUp();

        [$this->alpha, $this->alphaCompany] = $this->seedCompanies();

        $this->beta = OdooConnection::query()->create([
            'name' => 'Beta', 'base_url' => 'https://beta.odoo.example', 'provider' => 'mock',
            'is_active' => true, 'timeout_seconds' => 30, 'max_concurrency' => 2, 'max_retries' => 1,
            'page_size' => 100, 'circuit_state' => 'closed', 'consecutive_failures' => 0,
            'health_state' => 'unknown',
        ]);

        $this->betaCompany = Company::query()->create([
            'odoo_connection_id' => $this->beta->id, 'odoo_id' => 1, 'name' => 'Beta Company',
            'currency_code' => 'AED', 'country_code' => 'AE', 'is_active' => true, 'sequence' => 1,
        ]);

        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-13 09:00:00'));
    }

    /** @param array<string, mixed> $extra */
    private function invoice(OdooConnection $connection, Company $company, int $odooId, string $moveType, string $currency, string $date, array $extra = []): int
    {
        return (int) DB::table('invoices')->insertGetId([
            'odoo_connection_id' => $connection->id, 'odoo_id' => $odooId, 'company_id' => $company->id,
            'move_type' => $moveType, 'state' => 'posted', 'invoice_date' => $date, 'date' => $date,
            'currency_code' => $currency, 'company_currency_code' => $currency,
            'name' => $connection->name.'/'.$odooId,
            'created_at' => now(), 'updated_at' => now(), 'synced_at' => now(),
            ...$extra,
        ]);
    }

    private function product(OdooConnection $connection, int $odooId): void
    {
        DB::table('products')->insert([
            'odoo_connection_id' => $connection->id, 'odoo_id' => $odooId, 'name' => 'Widget '.$odooId,
            'created_at' => now(), 'updated_at' => now(), 'synced_at' => now(),
        ]);
    }

    private function location(OdooConnection $connection, int $odooId, string $usage): void
    {
        DB::table('inventory_locations')->insert([
            'odoo_connection_id' => $connection->id, 'odoo_id' => $odooId,
            'name' => $usage.' '.$odooId, 'complete_name' => $usage.' '.$odooId, 'usage' => $usage,
            'created_at' => now(), 'updated_at' => now(), 'synced_at' => now(),
        ]);
    }

    private function journal(OdooConnection $connection, Company $company, int $odooId, string $type): void
    {
        DB::table('journals')->insert([
            'odoo_connection_id' => $connection->id, 'odoo_id' => $odooId, 'company_id' => $company->id,
            'name' => $type.' journal', 'code' => mb_strtoupper(substr($type, 0, 3)), 'type' => $type,
            'created_at' => now(), 'updated_at' => now(), 'synced_at' => now(),
        ]);
    }

    #[Test]
    public function an_invoice_line_is_written_against_its_own_accounts_invoice(): void
    {
        // Beta's row first, Alpha's second: nothing orders the lookup, so the later row wins
        // the array key the unscoped preload builds.
        $betaInvoice = $this->invoice($this->beta, $this->betaCompany, 500, 'out_invoice', 'AED', '2026-02-09');
        $this->invoice($this->alpha, $this->alphaCompany, 500, 'out_refund', 'KWD', '2026-01-05');
        $this->product($this->beta, 70);

        $job = (new SyncRunner($this->beta, new RecordingProvider(pages: [[[
            'id' => 9001,
            'move_id' => [500, 'BETA/INV/500'],
            'product_id' => [70, 'Widget 70'],
            'name' => 'Widget 70', 'quantity' => 2, 'price_unit' => 100,
            'price_subtotal' => 200, 'price_total' => 200, 'currency_id' => false,
            'write_date' => '2026-02-09 10:00:00',
        ]]])))->run('invoice_items', 'incremental');

        self::assertSame('succeeded', $job->status);

        $row = DB::table('invoice_items')
            ->where('odoo_connection_id', $this->beta->id)->where('odoo_id', 9001)->first();

        self::assertNotNull($row);
        self::assertSame($betaInvoice, (int) $row->invoice_id, 'the line points at the other account\'s invoice');
        self::assertSame($this->betaCompany->id, (int) $row->company_id);
        self::assertSame('AED', $row->currency_code);
        self::assertSame('out_invoice', $row->move_type);
        self::assertSame(1, (int) $row->sign, 'the other account\'s credit note inverted this line\'s sign');
        self::assertSame('2026-02-09', substr((string) $row->invoice_date, 0, 10));
    }

    #[Test]
    public function an_invoice_tax_line_is_written_against_its_own_accounts_invoice(): void
    {
        $betaInvoice = $this->invoice($this->beta, $this->betaCompany, 500, 'out_invoice', 'AED', '2026-02-09');
        $this->invoice($this->alpha, $this->alphaCompany, 500, 'out_refund', 'KWD', '2026-01-05');

        DB::table('taxes')->insert([
            'odoo_connection_id' => $this->beta->id, 'odoo_id' => 12, 'company_id' => $this->betaCompany->id,
            'name' => 'VAT 5%', 'amount' => '5', 'amount_type' => 'percent', 'type_tax_use' => 'sale',
            'created_at' => now(), 'updated_at' => now(), 'synced_at' => now(),
        ]);

        $job = (new SyncRunner($this->beta, new RecordingProvider(pages: [[[
            'id' => 9100,
            'move_id' => [500, 'BETA/INV/500'],
            'tax_line_id' => [12, 'VAT 5%'],
            'name' => 'VAT 5%', 'balance' => -10, 'amount_currency' => -10,
            'currency_id' => false, 'write_date' => '2026-02-09 10:00:00',
        ]]])))->run('invoice_taxes', 'incremental');

        self::assertSame('succeeded', $job->status);

        $row = DB::table('invoice_taxes')
            ->where('odoo_connection_id', $this->beta->id)->where('odoo_id', 9100)->first();

        self::assertNotNull($row);
        self::assertSame($betaInvoice, (int) $row->invoice_id);
        self::assertSame($this->betaCompany->id, (int) $row->company_id);
        self::assertSame('out_invoice', $row->move_type);
        self::assertSame(1, (int) $row->sign);
    }

    #[Test]
    public function a_quant_takes_the_location_usage_of_its_own_account(): void
    {
        // The limb that makes this an inventory defect: `location_usage` is the single column
        // every stock figure filters on, and Alpha's location 8 is a customer location where
        // Beta's own location 8 is an internal shelf.
        $this->location($this->beta, 8, 'internal');
        $this->location($this->alpha, 8, 'customer');
        $this->product($this->beta, 70);

        $job = (new SyncRunner($this->beta, new RecordingProvider(pages: [[[
            'id' => 9200,
            'product_id' => [70, 'Widget 70'],
            'location_id' => [8, 'BETA/Stock'],
            'company_id' => [1, 'Beta Company'],
            'quantity' => 12, 'reserved_quantity' => 0,
            'write_date' => '2026-02-09 10:00:00',
        ]]])))->run('quants', 'incremental');

        self::assertSame('succeeded', $job->status);

        $row = DB::table('inventory_balances')
            ->where('odoo_connection_id', $this->beta->id)->where('odoo_id', 9200)->first();

        self::assertNotNull($row);
        self::assertSame('internal', $row->location_usage, 'the quant took the other account\'s location usage');
        self::assertSame(
            (int) DB::table('inventory_locations')
                ->where('odoo_connection_id', $this->beta->id)->where('odoo_id', 8)->value('id'),
            (int) $row->inventory_location_id,
        );
    }

    #[Test]
    public function a_stock_move_takes_the_location_usages_of_its_own_account(): void
    {
        $this->location($this->beta, 8, 'internal');
        $this->location($this->beta, 9, 'customer');
        $this->location($this->alpha, 8, 'customer');
        $this->location($this->alpha, 9, 'internal');
        $this->product($this->beta, 70);

        $job = (new SyncRunner($this->beta, new RecordingProvider(pages: [[[
            'id' => 9300,
            'product_id' => [70, 'Widget 70'],
            'company_id' => [1, 'Beta Company'],
            'location_id' => [8, 'BETA/Stock'],
            'location_dest_id' => [9, 'Partner/Customers'],
            'date' => '2026-02-09 10:00:00', 'state' => 'done',
            'quantity' => 4, 'product_uom_qty' => 4,
            'write_date' => '2026-02-09 10:00:00',
        ]]])))->run('stock_moves', 'incremental');

        self::assertSame('succeeded', $job->status);

        $row = DB::table('inventory_movements')
            ->where('odoo_connection_id', $this->beta->id)->where('odoo_id', 9300)->first();

        self::assertNotNull($row);
        self::assertSame('internal', $row->location_usage);
        self::assertSame('customer', $row->location_dest_usage);
        // Alpha's usages are the exact inversion, which would have read as a physical return.
        self::assertFalse((bool) $row->is_return, 'a delivery was recorded as a customer return');
    }

    #[Test]
    public function a_payment_takes_the_journal_type_of_its_own_account(): void
    {
        $this->journal($this->beta, $this->betaCompany, 4, 'bank');
        $this->journal($this->alpha, $this->alphaCompany, 4, 'cash');

        $job = (new SyncRunner($this->beta, new RecordingProvider(pages: [[[
            'id' => 9400,
            'company_id' => [1, 'Beta Company'],
            'journal_id' => [4, 'BETA Bank'],
            'currency_id' => [2, 'AED'],
            'date' => '2026-02-09', 'amount' => 250, 'state' => 'paid',
            'payment_type' => 'inbound', 'name' => 'BETA/PAY/0001',
            'write_date' => '2026-02-09 10:00:00',
        ]]])))->run('payments', 'incremental');

        self::assertSame('succeeded', $job->status);

        $row = DB::table('payments')
            ->where('odoo_connection_id', $this->beta->id)->where('odoo_id', 9400)->first();

        self::assertNotNull($row);
        self::assertSame('bank', $row->journal_type, 'the payment took the other account\'s journal type');
    }

    #[Test]
    public function a_ledger_line_resolves_its_account_journal_and_move_within_its_own_account(): void
    {
        DB::table('accounting_accounts')->insert([
            ['odoo_connection_id' => $this->beta->id, 'odoo_id' => 30, 'company_id' => $this->betaCompany->id,
                'code' => 'B-1100', 'name' => 'Beta receivable', 'account_type' => 'asset_receivable',
                'internal_group' => 'asset', 'created_at' => now(), 'updated_at' => now(), 'synced_at' => now()],
            ['odoo_connection_id' => $this->alpha->id, 'odoo_id' => 30, 'company_id' => $this->alphaCompany->id,
                'code' => 'A-4000', 'name' => 'Alpha revenue', 'account_type' => 'income',
                'internal_group' => 'income', 'created_at' => now(), 'updated_at' => now(), 'synced_at' => now()],
        ]);

        $this->journal($this->beta, $this->betaCompany, 4, 'sale');
        $this->journal($this->alpha, $this->alphaCompany, 4, 'cash');

        $betaInvoice = $this->invoice($this->beta, $this->betaCompany, 500, 'out_invoice', 'AED', '2026-02-09');
        $this->invoice($this->alpha, $this->alphaCompany, 500, 'out_refund', 'KWD', '2026-01-05');

        $job = (new SyncRunner($this->beta, new RecordingProvider(pages: [[[
            'id' => 9500,
            'company_id' => [1, 'Beta Company'],
            'move_id' => [500, 'BETA/INV/500'],
            'account_id' => [30, 'B-1100 Beta receivable'],
            'journal_id' => [4, 'BETA Sales'],
            'date' => '2026-02-09', 'debit' => 1000, 'credit' => 0,
            'balance' => 1000, 'amount_currency' => 1000, 'currency_id' => false,
            'parent_state' => 'posted', 'write_date' => '2026-02-09 10:00:00',
        ]]])))->run('ledger_lines', 'incremental');

        self::assertSame('succeeded', $job->status);

        $row = DB::table('accounting_entry_lines')
            ->where('odoo_connection_id', $this->beta->id)->where('odoo_id', 9500)->first();

        self::assertNotNull($row);
        self::assertSame('B-1100', $row->account_code, 'the line took the other account\'s chart of accounts');
        self::assertSame('asset_receivable', $row->account_type);
        self::assertSame('sale', $row->journal_type);
        self::assertSame($betaInvoice, (int) $row->invoice_id);
    }

    #[Test]
    public function an_order_line_is_written_against_its_own_accounts_order(): void
    {
        $betaOrder = (int) DB::table('sales_orders')->insertGetId([
            'odoo_connection_id' => $this->beta->id, 'odoo_id' => 600, 'company_id' => $this->betaCompany->id,
            'name' => 'BETA/SO/600', 'state' => 'sale', 'date_order' => '2026-02-09 08:00:00',
            'currency_code' => 'AED', 'company_currency_code' => 'AED', 'amount_total' => '200',
            'amount_untaxed' => '200', 'amount_tax' => '0',
            'created_at' => now(), 'updated_at' => now(), 'synced_at' => now(),
        ]);

        DB::table('sales_orders')->insert([
            'odoo_connection_id' => $this->alpha->id, 'odoo_id' => 600, 'company_id' => $this->alphaCompany->id,
            'name' => 'ALPHA/SO/600', 'state' => 'sale', 'date_order' => '2025-05-01 08:00:00',
            'currency_code' => 'KWD', 'company_currency_code' => 'KWD', 'amount_total' => '9',
            'amount_untaxed' => '9', 'amount_tax' => '0',
            'created_at' => now(), 'updated_at' => now(), 'synced_at' => now(),
        ]);

        $this->product($this->beta, 70);

        $job = (new SyncRunner($this->beta, new RecordingProvider(pages: [[[
            'id' => 9600,
            'order_id' => [600, 'BETA/SO/600'],
            'company_id' => [1, 'Beta Company'],
            'product_id' => [70, 'Widget 70'],
            'name' => 'Widget 70', 'product_uom_qty' => 2, 'qty_delivered' => 0,
            'price_unit' => 100, 'price_subtotal' => 200, 'price_total' => 200,
            'currency_id' => false, 'write_date' => '2026-02-09 10:00:00',
        ]]])))->run('sales_order_lines', 'incremental');

        self::assertSame('succeeded', $job->status);

        $row = DB::table('sales_order_items')
            ->where('odoo_connection_id', $this->beta->id)->where('odoo_id', 9600)->first();

        self::assertNotNull($row);
        self::assertSame($betaOrder, (int) $row->sales_order_id);
        self::assertSame('2026-02-09', substr((string) $row->order_date, 0, 10), 'the line took the other account\'s order date');
    }

    #[Test]
    public function a_purchase_order_line_is_written_against_its_own_accounts_order(): void
    {
        $betaOrder = (int) DB::table('purchase_orders')->insertGetId([
            'odoo_connection_id' => $this->beta->id, 'odoo_id' => 700, 'company_id' => $this->betaCompany->id,
            'name' => 'BETA/PO/700', 'state' => 'purchase', 'date_order' => '2026-02-09 08:00:00',
            'currency_code' => 'AED', 'company_currency_code' => 'AED', 'amount_total' => '200',
            'amount_untaxed' => '200', 'amount_tax' => '0',
            'created_at' => now(), 'updated_at' => now(), 'synced_at' => now(),
        ]);

        DB::table('purchase_orders')->insert([
            'odoo_connection_id' => $this->alpha->id, 'odoo_id' => 700, 'company_id' => $this->alphaCompany->id,
            'name' => 'ALPHA/PO/700', 'state' => 'purchase', 'date_order' => '2025-05-01 08:00:00',
            'currency_code' => 'KWD', 'company_currency_code' => 'KWD', 'amount_total' => '9',
            'amount_untaxed' => '9', 'amount_tax' => '0',
            'created_at' => now(), 'updated_at' => now(), 'synced_at' => now(),
        ]);

        $this->product($this->beta, 70);

        $job = (new SyncRunner($this->beta, new RecordingProvider(pages: [[[
            'id' => 9700,
            'order_id' => [700, 'BETA/PO/700'],
            'product_id' => [70, 'Widget 70'],
            'name' => 'Widget 70', 'product_qty' => 2, 'qty_received' => 0, 'qty_invoiced' => 0,
            'price_unit' => 100, 'price_subtotal' => 200, 'price_total' => 200,
            'currency_id' => false, 'write_date' => '2026-02-09 10:00:00',
        ]]])))->run('purchase_order_lines', 'incremental');

        self::assertSame('succeeded', $job->status);

        $row = DB::table('purchase_order_items')
            ->where('odoo_connection_id', $this->beta->id)->where('odoo_id', 9700)->first();

        self::assertNotNull($row);
        self::assertSame($betaOrder, (int) $row->purchase_order_id);
        self::assertSame($this->betaCompany->id, (int) $row->company_id);
        self::assertSame('AED', $row->currency_code);
    }

    #[Test]
    public function the_post_sync_pass_repairs_a_line_already_written_against_the_wrong_account(): void
    {
        // Rows already in the mirror from before the preloads were scoped. The repair used to
        // skip them: `invoice_date` and `move_state` agreed with the wrong invoice, which was
        // the whole of its guard, and `company_id` was not in its SET list at all.
        $betaInvoice = $this->invoice($this->beta, $this->betaCompany, 500, 'out_invoice', 'AED', '2026-02-09');
        $alphaInvoice = $this->invoice($this->alpha, $this->alphaCompany, 500, 'out_refund', 'KWD', '2026-02-09');
        $this->product($this->beta, 70);

        DB::table('invoice_items')->insert([
            'odoo_connection_id' => $this->beta->id, 'odoo_id' => 9001,
            'invoice_id' => $alphaInvoice, 'move_odoo_id' => 500,
            'company_id' => $this->alphaCompany->id,
            'product_odoo_id' => 70, 'name' => 'Widget 70',
            'quantity' => '2', 'price_unit' => '100', 'price_subtotal' => '200', 'price_total' => '200',
            'currency_code' => 'KWD', 'move_type' => 'out_refund', 'move_state' => 'posted',
            'invoice_date' => '2026-02-09', 'sign' => -1,
            'created_at' => now(), 'updated_at' => now(), 'synced_at' => now(),
        ]);

        (new PostSyncPasses($this->beta))->refreshDenormalisedDates();

        $row = DB::table('invoice_items')
            ->where('odoo_connection_id', $this->beta->id)->where('odoo_id', 9001)->first();

        self::assertNotNull($row);
        self::assertSame($betaInvoice, (int) $row->invoice_id);
        self::assertSame($this->betaCompany->id, (int) $row->company_id);
        self::assertSame('out_invoice', $row->move_type);
        self::assertSame(1, (int) $row->sign);
    }
}
