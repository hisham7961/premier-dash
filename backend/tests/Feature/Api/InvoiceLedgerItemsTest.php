<?php

declare(strict_types=1);

namespace Tests\Feature\Api;

use App\Domain\Access\Permissions;
use App\Domain\Business\LedgerDisclosure;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * The ledger's own record of an invoice, kept apart from the invoice's lines.
 *
 * The owner's report asks for both halves of this: *"do not mix accounting entries with commercial
 * product lines"*, and *"preserve the accounting records required for financial reporting ... do
 * not delete valid accounting records simply because they should not appear in commercial invoice
 * quantities."* The lines of the document now carry only what Odoo counts as lines of the
 * document. This is where everything else went, so an owner who watched four rows disappear from
 * an invoice can see where they are.
 *
 * ## The part that needed more thought than the walk
 *
 * `LedgerDisclosure` is an allowlist, and two of the five legs of an ordinary invoice may be of no
 * kind it knows: the tax posts to a liability and the stock half of the cost of the sale to a current
 * asset, and until a tax is read on the one and the other is named, nothing says what they are. Such a
 * line opens for whoever holds every kind and is counted for everybody else.
 *
 * A journal entry whose rows do not sum to zero is not a journal entry. A reader who adds these up
 * and finds they do not balance has been told something false by omission — so the list reports
 * how many rows the entry has against how many it is showing, says the balance is the balance *of
 * what is shown*, and sets `partial`. A count of rows is not their content; being unable to say
 * how much is missing is what would make this list dangerous.
 */
final class InvoiceLedgerItemsTest extends TestCase
{
    use RefreshDatabase;

    private int $connectionId;

    private int $companyId;

    private int $invoiceId;

    /** The Odoo id of the move, which is what every row is found by. */
    private const MOVE = 8901;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedPermissions();
        [$connection, $first] = $this->seedCompanies();
        $this->connectionId = $connection->id;
        $this->companyId = $first->id;

        $this->invoiceId = DB::table('invoices')->insertGetId([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => self::MOVE,
            'company_id' => $this->companyId,
            'name' => 'INV-8901',
            'move_type' => 'out_invoice',
            'state' => 'posted',
            'payment_state' => 'not_paid',
            'invoice_date' => '2026-06-09',
            'date' => '2026-06-09',
            'currency_code' => 'KWD',
            'amount_untaxed' => '1000.000',
            'amount_tax' => '50.000',
            'amount_total' => '1050.000',
            'amount_residual' => '1050.000',
            'company_currency_code' => 'KWD',
            'synced_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // One ordinary customer invoice as Odoo posts it where stock is valued at invoicing:
        // the receivable, the revenue, the tax, and the two halves of the cost of the sale.
        $this->entryLine('Receivable', 'asset_receivable', 'asset', debit: '1050.000');
        $this->entryLine('Revenue', 'income', 'income', credit: '1000.000');
        $this->entryLine('VAT payable', 'liability_current', 'liability', credit: '50.000');
        $this->entryLine('Cost of goods sold', 'expense_direct_cost', 'expense', debit: '400.000');
        $this->entryLine('Stock valuation', 'asset_current', 'asset', credit: '400.000');
    }

    #[Test]
    public function the_journal_items_are_served_apart_from_the_invoices_own_lines(): void
    {
        $this->actingAs($this->userWithEverything([$this->companyId]));

        $data = $this->getJson('/api/v1/invoices/'.$this->invoiceId)->assertOk()->json('data');

        self::assertSame([], $data['items'], 'the mirror holds no commercial line for this invoice');
        self::assertSame('ok', $data['ledger_items']['state']);
        self::assertNotSame([], $data['ledger_items']['lines']);

        // And they are two separate blocks of the payload, never one list.
        self::assertArrayHasKey('items', $data);
        self::assertArrayHasKey('ledger_items', $data);
    }

    /**
     * Nothing recorded says what these two accounts are: no tax was read on the line, and nobody named
     * the account of the stock. Whoever holds every kind reads them, and to a reader who lacks one the
     * count says that they are there.
     */
    #[Test]
    public function a_line_of_no_known_kind_is_withheld_from_whoever_lacks_a_kind_and_the_count_says_so(): void
    {
        $this->actingAs($this->userWithEverything([$this->companyId]));
        $whole = $this->ledgerItems();
        self::assertSame([5, [], false, '0.000000'], [$whole['lines_shown'], $whole['withheld'], $whole['partial'], $whole['balance_shown']]);

        $this->actingAs($this->readerOfAllButStock());

        $items = $this->ledgerItems();

        self::assertSame(5, $items['lines_in_entry']);
        self::assertSame(3, $items['lines_shown']);
        self::assertTrue($items['partial']);

        $labels = array_column($items['lines'], 'label');

        self::assertNotContains('VAT payable', $labels);
        self::assertNotContains('Stock valuation', $labels);
        self::assertContains('Receivable', $labels);
        self::assertContains('Revenue', $labels);
        self::assertContains('Cost of goods sold', $labels);
        self::assertSame([['unclassified', 2]], array_map(static fn (array $one): array => [$one['segment'], $one['lines']], $items['withheld']));
    }

    /**
     * An entry balances, so the balance of a part of it is what was left out. It is given for a whole
     * entry and for no other, and the answer says in both languages that the view may be incomplete.
     */
    #[Test]
    public function no_balance_is_given_while_a_line_is_withheld(): void
    {
        $this->actingAs($this->readerOfAllButStock());

        $items = $this->ledgerItems();

        self::assertNull($items['balance_shown']);
        self::assertStringContainsString('may be incomplete', $items['incomplete']['en']);
        self::assertStringContainsString('ناقصاً', $items['incomplete']['ar']);

        // With the two lines of no kind gone from the books, the other three are the whole of the entry:
        // 1,050 less 1,000 and 400 more.
        DB::table('accounting_entry_lines')->whereIn('name', ['VAT payable', 'Stock valuation'])->delete();
        $items = $this->ledgerItems();

        self::assertSame('450.000000', $items['balance_shown']);
        self::assertSame('KWD', $items['currency']);
        self::assertFalse($items['partial']);
        self::assertNull($items['incomplete']);
    }

    private function readerOfAllButStock(): User
    {
        $kinds = array_column(LedgerDisclosure::segments(), 'permission');

        return $this->userWith(
            [Permissions::FINANCE_VIEW, Permissions::FINANCE_VIEW_JOURNAL_DETAILS, ...array_diff($kinds, [Permissions::FINANCE_VIEW_STOCK_JOURNALS])],
            [$this->companyId],
        );
    }

    #[Test]
    public function a_reader_sees_only_the_segments_their_permissions_open(): void
    {
        $this->actingAs($this->userWith(
            [Permissions::FINANCE_VIEW, Permissions::FINANCE_VIEW_JOURNAL_DETAILS, Permissions::FINANCE_VIEW_RECEIVABLES],
            [$this->companyId],
        ));

        $items = $this->ledgerItems();

        self::assertSame(['receivables'], $items['segments']);
        self::assertSame(1, $items['lines_shown']);
        self::assertSame(5, $items['lines_in_entry']);
        self::assertTrue($items['partial']);
        self::assertSame('Receivable', $items['lines'][0]['label']);
    }

    #[Test]
    public function a_reader_holding_no_ledger_segment_is_refused_by_name(): void
    {
        $this->actingAs($this->userWith([Permissions::FINANCE_VIEW, Permissions::FINANCE_VIEW_JOURNAL_DETAILS], [$this->companyId]));

        $items = $this->ledgerItems();

        self::assertSame('not_permitted', $items['state']);
        self::assertSame([], $items['lines']);
        self::assertNotSame('', trim((string) $items['reason']));
        self::assertNotSame('', trim((string) $items['reason_ar']));

        // A refusal is not an empty entry. Nothing here may read as "this invoice has no journal".
        self::assertSame(0, $items['lines_in_entry']);
        self::assertFalse($items['partial']);
    }

    /**
     * `invoice_id` is a cache `PostSyncPasses` backfills, and the moment somebody asks this
     * question is most likely mid-sync — which is exactly when the cache is empty and the raw
     * fact is not. Every row above is written with a null `invoice_id` for that reason, so this
     * asserts what the whole walk depends on.
     */
    #[Test]
    public function the_walk_starts_from_the_move_and_not_from_the_cached_invoice_key(): void
    {
        // Through the query builder and not the model: nothing has resolved a company context at
        // this point in a test, and `CompanyScope` is closed until something does — so an Eloquent
        // count here would be zero whatever the table holds, and would pass for the wrong reason.
        self::assertSame(
            0,
            DB::table('accounting_entry_lines')->whereNotNull('invoice_id')->count(),
            'the fixture must leave the cache empty for this test to mean anything',
        );

        $this->actingAs($this->userWithEverything([$this->companyId]));

        self::assertSame(5, $this->ledgerItems()['lines_shown']);
    }

    #[Test]
    public function another_odoo_account_numbering_its_moves_from_one_is_not_in_this_entry(): void
    {
        [$other] = $this->seedCompanies();

        // The same Odoo move id in a different account: Odoo numbers every database from one, so
        // this collision is the ordinary case and not a contrived one.
        DB::table('accounting_entry_lines')->insert([
            'odoo_connection_id' => $other->id,
            'odoo_id' => 777_001,
            'company_id' => $this->companyId,
            'move_odoo_id' => self::MOVE,
            'move_name' => 'SOMEONE-ELSE',
            'move_state' => 'posted',
            'account_type' => 'income',
            'internal_group' => 'income',
            'date' => '2026-06-09',
            'name' => 'Another accounts revenue',
            'debit' => '0', 'credit' => '9999.000', 'balance' => '-9999.000',
            'company_currency_code' => 'KWD',
            'synced_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->actingAs($this->userWithEverything([$this->companyId]));

        $items = $this->ledgerItems();

        self::assertSame(5, $items['lines_in_entry'], 'the other account must not raise the count either');
        self::assertNotContains('Another accounts revenue', array_column($items['lines'], 'label'));
    }

    #[Test]
    public function an_invoice_whose_journal_has_not_been_synchronised_says_so(): void
    {
        // Again through the query builder: a model delete would match nothing here, because the
        // company scope is closed until a context is resolved, and the test would then pass by
        // deleting nothing at all.
        $removed = DB::table('accounting_entry_lines')->where('move_odoo_id', self::MOVE)->delete();
        self::assertSame(5, $removed);

        $this->actingAs($this->userWithEverything([$this->companyId]));

        $items = $this->ledgerItems();

        self::assertSame('unavailable', $items['state']);
        self::assertSame([], $items['lines']);
        self::assertNotSame('', trim((string) $items['reason_ar']));
    }

    /** @return array<string, mixed> */
    private function ledgerItems(): array
    {
        return $this->getJson('/api/v1/invoices/'.$this->invoiceId)
            ->assertOk()
            ->json('data.ledger_items');
    }

    private function entryLine(
        string $label,
        string $accountType,
        string $group,
        string $debit = '0',
        string $credit = '0',
    ): void {
        static $odooId = 660_000;
        $odooId++;

        DB::table('accounting_entry_lines')->insert([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => $odooId,
            'company_id' => $this->companyId,
            'move_odoo_id' => self::MOVE,
            // Deliberately null: the walk may not depend on it. See the test that says so.
            'invoice_id' => null,
            'move_name' => 'INV-8901',
            'move_type' => 'out_invoice',
            'move_state' => 'posted',
            'account_code' => '0000',
            'account_type' => $accountType,
            'internal_group' => $group,
            'date' => '2026-06-09',
            'name' => $label,
            'debit' => $debit,
            'credit' => $credit,
            'balance' => bcsub($debit, $credit, 6),
            'company_currency_code' => 'KWD',
            'currency_code' => 'KWD',
            'synced_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
