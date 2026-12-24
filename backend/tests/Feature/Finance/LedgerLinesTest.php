<?php

declare(strict_types=1);

namespace Tests\Feature\Finance;

use App\Domain\Access\Permissions;
use App\Models\AccountingAccount;
use App\Models\AccountingEntryLine;
use App\Models\Company;
use App\Models\OdooConnection;
use Brick\Math\BigDecimal;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * The journal-line list, and the five permissions that cut it down.
 *
 * V3 §26 asks for drilldowns into the transactions behind an expense figure, which means listing
 * journal lines — the widest read in this application. The ledger holds payroll, bank balances,
 * every customer's debt and every supplier's claim, and §27 separates those into five grants
 * precisely so that one of them does not imply the rest.
 *
 * These tests are therefore mostly about what a reader does *not* get. A single `finance.view`
 * gate on a list of every journal line would hand a reader entitled to expenses the whole chart of
 * accounts by paging through it, and §27 names that exposure directly: "search; sorting;
 * aggregates".
 *
 * The fixture is one month of one company's book with a line in every segment, so each permission
 * has something to reveal and four things to withhold.
 */
final class LedgerLinesTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private OdooConnection $connection;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedPermissions();
        [$connection, $first] = $this->seedCompanies();

        $this->connection = $connection;
        $this->company = $first;

        // One line per segment, and equipment, which is of no kind.
        $this->line(1, '6100', 'expense', 'expense', 'Rent', debit: '1200');
        $this->line(2, '5000', 'expense_direct_cost', 'expense', 'Cost of goods', debit: '4000');
        $this->line(3, '4000', 'income', 'income', 'Product revenue', credit: '10000');
        $this->line(4, '1200', 'asset_receivable', 'asset', 'Customer debt', debit: '3000');
        $this->line(5, '2100', 'liability_payable', 'liability', 'Supplier claim', credit: '2500');
        $this->line(6, '1000', 'asset_cash', 'asset', 'Bank', debit: '7000');
        $this->line(7, '3000', 'equity', 'equity', 'Share capital', credit: '50000');
        $this->line(8, '1500', 'asset_fixed', 'asset', 'Equipment', debit: '9000');
    }

    // ── What each grant opens ───────────────────────────────────────────────────────────

    #[Test]
    public function an_expenses_reader_sees_expense_lines_and_nothing_else(): void
    {
        $body = $this->read([Permissions::FINANCE_VIEW, Permissions::FINANCE_VIEW_EXPENSES]);

        self::assertSame(['6100'], $this->codes($body), 'the cost of sales has a permission of its own');
        self::assertSame(['expenses'], $body['meta']['segments']);
    }

    #[Test]
    public function a_receivables_reader_sees_only_customer_debt(): void
    {
        $body = $this->read([Permissions::FINANCE_VIEW, Permissions::FINANCE_VIEW_RECEIVABLES]);

        self::assertSame(['1200'], $this->codes($body));
    }

    #[Test]
    public function a_payables_reader_sees_only_supplier_claims(): void
    {
        $body = $this->read([Permissions::FINANCE_VIEW, Permissions::FINANCE_VIEW_PAYABLES]);

        self::assertSame(['2100'], $this->codes($body));
    }

    #[Test]
    public function a_bank_reader_sees_only_cash_accounts(): void
    {
        $body = $this->read([Permissions::FINANCE_VIEW, Permissions::FINANCE_VIEW_BANK_BALANCES]);

        self::assertSame(['1000'], $this->codes($body));
    }

    /**
     * Income is behind the profit permission, not behind `finance.view`. A reader holding expenses
     * and income at line level can subtract one from the other, and that difference is what
     * `finance.view_profit` gates; letting a ledger list grant it implicitly would make the
     * narrower permission decorative.
     */
    #[Test]
    public function income_lines_need_the_profit_permission(): void
    {
        $withoutProfit = $this->read([Permissions::FINANCE_VIEW, Permissions::FINANCE_VIEW_EXPENSES]);
        self::assertNotContains('4000', $this->codes($withoutProfit));

        $withProfit = $this->read([
            Permissions::FINANCE_VIEW,
            Permissions::FINANCE_VIEW_EXPENSES,
            Permissions::FINANCE_VIEW_PROFIT,
        ]);
        self::assertContains('4000', $this->codes($withProfit));
    }

    #[Test]
    public function the_grants_add_up_rather_than_replacing_each_other(): void
    {
        $body = $this->read([
            Permissions::FINANCE_VIEW,
            Permissions::FINANCE_VIEW_EXPENSES,
            Permissions::FINANCE_VIEW_RECEIVABLES,
        ]);

        self::assertSame(['1200', '6100'], $this->codes($body));
        self::assertSame(['expenses', 'receivables'], $body['meta']['segments']);
    }

    // ── What no grant opens ─────────────────────────────────────────────────────────────

    /**
     * Equipment is of no kind, so no permission opens it, and an account nobody named as an owner's
     * is equity by Odoo's own word. The answer counts what it leaves out, so nobody reads a bounded
     * list as the whole book.
     */
    #[Test]
    public function equity_has_a_permission_of_its_own_and_other_assets_are_opened_by_none(): void
    {
        $ordinary = [
            Permissions::FINANCE_VIEW,
            Permissions::FINANCE_VIEW_EXPENSES,
            Permissions::FINANCE_VIEW_PROFIT,
            Permissions::FINANCE_VIEW_RECEIVABLES,
            Permissions::FINANCE_VIEW_PAYABLES,
            Permissions::FINANCE_VIEW_BANK_BALANCES,
        ];

        $body = $this->read($ordinary);
        self::assertSame(['1000', '1200', '2100', '4000', '6100'], $this->codes($body));
        self::assertSame(['cost_of_sales' => 1, 'owners' => 1, 'unclassified' => 1], array_column($body['meta']['withheld'], 'lines', 'segment'));

        $body = $this->read([...$ordinary, Permissions::FINANCE_VIEW_SENSITIVE_ACCOUNTS]);
        self::assertContains('3000', $this->codes($body));
        self::assertNotContains('1500', $this->codes($body), 'fixed assets were listed');
        self::assertNotNull($body['meta']['segments_note_ar']);
    }

    /** A reader with `finance.view` and none of the five is refused, not shown an empty list. */
    #[Test]
    public function a_reader_with_no_segment_is_refused_rather_than_shown_nothing(): void
    {
        $user = $this->userWith([Permissions::FINANCE_VIEW, Permissions::FINANCE_VIEW_JOURNAL_DETAILS], [$this->company->id]);

        $this->actingAs($user)
            ->getJson('/api/v1/ledger/entry-lines')
            ->assertForbidden()
            ->assertJsonPath('error', 'not_permitted')
            ->assertJsonStructure(['message', 'message_ar']);
    }

    /** Asking for a segment the reader lacks is refused by name, not quietly narrowed. */
    #[Test]
    public function asking_for_a_forbidden_segment_is_refused_by_name(): void
    {
        $user = $this->userWith([
            Permissions::FINANCE_VIEW,
            Permissions::FINANCE_VIEW_JOURNAL_DETAILS,
            Permissions::FINANCE_VIEW_EXPENSES,
        ], [$this->company->id]);

        $this->actingAs($user)
            ->getJson('/api/v1/ledger/entry-lines?segment[]=bank')
            ->assertForbidden()
            ->assertJsonPath('error', 'not_permitted');
    }

    /** Asking for one the reader does hold narrows to it. */
    #[Test]
    public function asking_for_a_permitted_segment_narrows_to_it(): void
    {
        $body = $this->read([
            Permissions::FINANCE_VIEW,
            Permissions::FINANCE_VIEW_EXPENSES,
            Permissions::FINANCE_VIEW_BANK_BALANCES,
        ], '?segment[]=bank');

        self::assertSame(['1000'], $this->codes($body));
        self::assertSame(['bank'], $body['meta']['segments']);
        self::assertSame(['expenses', 'bank'], $body['meta']['segments_available']);
    }

    // ── Posted entries ──────────────────────────────────────────────────────────────────

    /**
     * A drilldown has to reconcile with the figure it was opened from. The dashboard's expense
     * figure counts posted entries only, so this list must too, or the four postings behind
     * 1,200 come to 2,100 and the reader concludes the figure is wrong.
     */
    #[Test]
    public function draft_entries_are_absent_unless_asked_for(): void
    {
        $this->line(9, '6100', 'expense', 'expense', 'Draft rent', debit: '900', state: 'draft');

        $permissions = [Permissions::FINANCE_VIEW, Permissions::FINANCE_VIEW_EXPENSES];

        $posted = $this->read($permissions);
        self::assertSame(['6100'], $this->codes($posted));
        self::assertTrue($posted['meta']['posted_only']);

        $withDrafts = $this->read($permissions, '?include_unposted=1');
        self::assertCount(2, $withDrafts['data']);
        self::assertFalse($withDrafts['meta']['posted_only']);
    }

    /**
     * The answer says which figure its rows are, and in which currency.
     *
     * The meta said what the list omitted — the segments outside the reader's permission — and
     * never what it held. The rows carry each line's own posted balance in its company's
     * currency, which is the right column for the §18 expense breakdown this drilldown opens;
     * it is not a residual as at a date and it is not converted into whatever reporting currency
     * the reader selected elsewhere. A reader who cannot tell which of those a column is will
     * read it as the figure on the screen they came from, so the answer says.
     */
    #[Test]
    public function the_answer_names_the_measure_and_the_currency_its_rows_carry(): void
    {
        $meta = $this->read([Permissions::FINANCE_VIEW, Permissions::FINANCE_VIEW_EXPENSES])['meta'];

        self::assertSame('posted_balance', $meta['measure']);
        self::assertSame('company_currency', $meta['measure_currency']);

        // In both languages, like every other sentence this endpoint publishes.
        self::assertStringContainsString('company', $meta['measure_note']);
        self::assertStringContainsString('residual', $meta['measure_note']);
        self::assertNotSame('', trim((string) $meta['measure_note_ar']));

        // And each row still carries the currency that balance is denominated in, so the note
        // can be checked against the data rather than taken on trust.
        $row = $this->read([Permissions::FINANCE_VIEW, Permissions::FINANCE_VIEW_EXPENSES])['data'][0];
        self::assertArrayHasKey('company_currency', $row);
        self::assertArrayHasKey('balance', $row);
    }

    // ── Filters ─────────────────────────────────────────────────────────────────────────

    /** The filter §18's expense breakdown needs: one account's postings. */
    #[Test]
    public function the_lines_of_one_account_can_be_listed_on_their_own(): void
    {
        $rent = AccountingEntryLine::query()->withoutGlobalScopes()->where('account_code', '6100')->firstOrFail();

        $body = $this->read(
            [Permissions::FINANCE_VIEW, Permissions::FINANCE_VIEW_EXPENSES],
            '?accounting_account_id='.$rent->accounting_account_id,
        );

        self::assertSame(['6100'], $this->codes($body));
    }

    #[Test]
    public function the_date_range_filters_on_the_accounting_date(): void
    {
        $this->line(10, '6100', 'expense', 'expense', 'May rent', debit: '700', date: '2026-05-30');

        $body = $this->read(
            [Permissions::FINANCE_VIEW, Permissions::FINANCE_VIEW_EXPENSES],
            '?from=2026-06-01&to=2026-06-30',
        );

        self::assertCount(1, $body['data'], 'the May posting was inside a June range');
        self::assertSame('accounting_date', $body['meta']['date_basis']);
    }

    /** Search must not reach past the permission boundary either. */
    #[Test]
    public function search_cannot_surface_a_segment_the_reader_may_not_read(): void
    {
        $body = $this->read(
            [Permissions::FINANCE_VIEW, Permissions::FINANCE_VIEW_EXPENSES],
            '?search=Share capital',
        );

        self::assertSame([], $body['data'], 'search returned a line from an unpermitted segment');

        // Nor does the count of what is closed: it is the same whatever was searched for.
        $other = $this->read([Permissions::FINANCE_VIEW, Permissions::FINANCE_VIEW_EXPENSES], '?search=No such words');
        self::assertSame($other['meta']['withheld'], $body['meta']['withheld']);
        self::assertStringNotContainsString('Share capital', json_encode($body['meta'], JSON_THROW_ON_ERROR));
    }

    /** And neither must sorting, which is the other half of §27's list. */
    #[Test]
    public function sorting_cannot_surface_a_segment_the_reader_may_not_read(): void
    {
        $body = $this->read(
            [Permissions::FINANCE_VIEW, Permissions::FINANCE_VIEW_EXPENSES],
            '?sort=credit&direction=desc&per_page=200',
        );

        self::assertSame(['6100'], $this->codes($body));
    }

    // ── Isolation ───────────────────────────────────────────────────────────────────────

    #[Test]
    public function another_companys_lines_are_absent(): void
    {
        [, , $second] = $this->seedCompanies();

        AccountingEntryLine::query()->create([
            'odoo_connection_id' => $this->connection->id,
            'odoo_id' => 500,
            'company_id' => $second->id,
            'move_odoo_id' => 5000,
            'move_name' => 'JE/OTHER',
            'move_type' => 'entry',
            'move_state' => 'posted',
            'account_code' => '6100',
            'account_type' => 'expense',
            'internal_group' => 'expense',
            'journal_type' => 'purchase',
            'date' => '2026-06-10',
            'name' => "Another company's rent",
            'debit' => '5000',
            'credit' => '0',
            'balance' => '5000',
            'currency_code' => 'KWD',
            'company_currency_code' => 'KWD',
            'amount_residual' => '0',
            'reconciled' => false,
            'synced_at' => now(),
        ]);

        $body = $this->read([Permissions::FINANCE_VIEW, Permissions::FINANCE_VIEW_EXPENSES]);

        self::assertCount(1, $body['data']);
        self::assertStringNotContainsString(
            "Another company's rent",
            json_encode($body, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES),
        );
    }

    // ── Helpers ─────────────────────────────────────────────────────────────────────────

    /** @return list<string> */
    private function codes(array $body): array
    {
        $codes = array_column($body['data'], 'account_code');
        sort($codes);

        return $codes;
    }

    private function read(array $permissions, string $query = ''): array
    {
        // The list itself costs the permission for journal lines; each test is about the kinds beside it.
        $user = $this->userWith([Permissions::FINANCE_VIEW_JOURNAL_DETAILS, ...$permissions], [$this->company->id]);

        return $this->actingAs($user)
            ->getJson('/api/v1/ledger/entry-lines'.$query)
            ->assertOk()
            ->json();
    }

    private function line(
        int $odooId,
        string $code,
        string $accountType,
        string $group,
        string $label,
        string $debit = '0',
        string $credit = '0',
        string $state = 'posted',
        string $date = '2026-06-10',
    ): AccountingEntryLine {
        // `withoutGlobalScopes`: there is no authenticated user in a fixture, so `CompanyScope`
        // fails closed and the lookup half of `firstOrCreate` finds nothing, then collides on the
        // composite unique when it tries to insert a second time.
        $account = AccountingAccount::query()->withoutGlobalScopes()->firstOrCreate(
            ['odoo_connection_id' => $this->connection->id, 'odoo_id' => crc32($code)],
            [
                'company_id' => $this->company->id,
                'code' => $code,
                'name' => $label,
                'account_type' => $accountType,
                'internal_group' => $group,
                'reconcile' => false,
                'deprecated' => false,
                'synced_at' => now(),
            ],
        );

        return AccountingEntryLine::query()->create([
            'odoo_connection_id' => $this->connection->id,
            'odoo_id' => $odooId,
            'company_id' => $this->company->id,
            'move_odoo_id' => 9000 + $odooId,
            'move_name' => 'JE/'.$odooId,
            'move_type' => 'entry',
            'move_state' => $state,
            'accounting_account_id' => $account->id,
            'account_code' => $code,
            'account_type' => $accountType,
            'internal_group' => $group,
            'journal_type' => 'purchase',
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
