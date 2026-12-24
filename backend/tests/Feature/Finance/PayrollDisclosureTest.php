<?php

declare(strict_types=1);

namespace Tests\Feature\Finance;

use App\Domain\Access\Permissions;
use App\Domain\Business\ExpenseCategory;
use App\Domain\Business\ExpenseClassification;
use App\Models\AccountingAccount;
use App\Models\AccountingEntryLine;
use App\Models\Company;
use App\Models\OdooConnection;
use App\Models\User;
use Brick\Math\BigDecimal;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * One boundary, enforced the same way by both engines.
 *
 * V3 §27 asks for a permission for payroll-related expenses and then lists, by name, the routes
 * around a permission that people actually use: "direct URLs; API calls; search; sorting;
 * aggregates; chart datasets; export files". A grant that hides a figure but leaves the rows
 * groupable has closed the first door and left the rest open.
 *
 * So the withholding lives in the two places that produce rows from the journal, and this test
 * drives both of them over HTTP: the ledger list, which a reader opens from an expense figure, and
 * the analytics query, which a reader groups by category. `FactSource`'s own precedent is the
 * reason they have to agree — "the rows a group is built from are the source's, not the metric's".
 * Two answers to one question is how a reader learns the figure they were not shown.
 *
 * What it cannot do is protect a payroll account nobody has classified. The mapping is a decision
 * about a particular company's chart, and an unclassified chart withholds nothing. That is a
 * data-quality limitation and is recorded as one in `docs/v3/EXPENSE_CENTER.md`, not implied away
 * here.
 */
final class PayrollDisclosureTest extends TestCase
{
    use RefreshDatabase;

    private OdooConnection $connection;

    private Company $company;

    private AccountingAccount $salaries;

    private AccountingAccount $rent;

    private AccountingAccount $unclassifiedSalaries;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedPermissions();
        [$connection, $first] = $this->seedCompanies();
        $this->connection = $connection;
        $this->company = $first;

        $this->salaries = $this->account('6300', 'Salaries');
        $this->rent = $this->account('6100', 'Rent');
        $this->unclassifiedSalaries = $this->account('6310', 'Wages, unclassified');

        ExpenseClassification::assign($this->company, $this->salaries, ExpenseCategory::PAYROLL);
        ExpenseClassification::assign($this->company, $this->rent, ExpenseCategory::RENT);

        $this->line(1, $this->salaries, '2500');
        $this->line(2, $this->rent, '1200');
        $this->line(3, $this->unclassifiedSalaries, '400');
    }

    // ── The ledger list ─────────────────────────────────────────────────────────────────

    #[Test]
    public function an_expenses_reader_without_the_payroll_grant_is_not_shown_payroll_lines(): void
    {
        $body = $this->ledger($this->expensesReader());

        self::assertSame(['6100', '6310'], $this->codes($body));
        self::assertNotContains('6300', $this->codes($body));
    }

    #[Test]
    public function the_payroll_grant_adds_the_payroll_lines_and_nothing_else(): void
    {
        $body = $this->ledger($this->payrollReader());

        self::assertSame(['6100', '6300', '6310'], $this->codes($body));
        self::assertSame(['expenses', 'payroll'], $body['meta']['segments']);
    }

    #[Test]
    public function the_payroll_segment_asked_for_by_name_is_refused_without_the_grant(): void
    {
        // §27: "direct URLs". The segment parameter is the direct URL into this boundary, and a
        // reader who names it must be refused rather than quietly served the segments they do
        // hold — a silent narrowing reads as "there is no payroll in this company".
        $this->actingAs($this->expensesReader())
            ->getJson('/api/v1/ledger/entry-lines?segment[]=payroll')
            ->assertForbidden()
            ->assertJsonStructure(['message', 'message_ar']);
    }

    #[Test]
    public function the_payroll_segment_asked_for_by_name_returns_only_payroll(): void
    {
        $body = $this->actingAs($this->payrollReader())
            ->getJson('/api/v1/ledger/entry-lines?segment[]=payroll')
            ->assertOk()
            ->json();

        self::assertSame(['6300'], $this->codes($body));
    }

    #[Test]
    public function payroll_cannot_be_reached_by_searching_for_it(): void
    {
        // §27 names search in the same breath as direct URLs, and for the same reason: a search
        // that runs before the narrowing is a narrowing that does not exist.
        $body = $this->ledger($this->expensesReader(), '?search=Salaries');

        self::assertSame([], $this->codes($body));
    }

    #[Test]
    public function payroll_cannot_be_reached_by_sorting_towards_it(): void
    {
        $body = $this->ledger($this->expensesReader(), '?sort=debit&direction=desc');

        // 2,500 is the largest debit in the book. Sorted towards it, the first row is still rent.
        self::assertSame('6100', $body['data'][0]['account_code']);
        self::assertSame(['6100', '6310'], $this->codes($body));
    }

    #[Test]
    public function an_account_nobody_has_classified_stays_visible(): void
    {
        // Deliberately the opposite of failing closed, and the one place in this layer where that
        // is right. An unclassified account is not a payroll account: it is an account about which
        // nobody has said anything. Withholding every unclassified expense would hide most of a
        // new company's book behind a permission nobody granted, and would teach administrators
        // that classifying things makes them visible — the wrong lesson for a boundary.
        self::assertContains('6310', $this->codes($this->ledger($this->expensesReader())));
    }

    // ── The same boundary in the other engine ───────────────────────────────────────────

    #[Test]
    public function grouping_expenses_by_category_does_not_name_payroll_to_a_reader_without_the_grant(): void
    {
        $rows = $this->grouped($this->expensesReader());

        self::assertSame(['other', 'rent'], array_keys($rows));
        self::assertArrayNotHasKey(ExpenseCategory::PAYROLL, $rows);
    }

    #[Test]
    public function the_grouped_total_withholds_the_amount_as_well_as_the_label(): void
    {
        // The label alone would be the smaller half of the leak. A category list that omits
        // payroll while the total still carries 2,500 hands the figure to anyone who subtracts.
        $withheld = $this->grouped($this->expensesReader());
        $full = $this->grouped($this->payrollReader());

        self::assertSame('1200.000', $withheld['rent']);
        self::assertArrayNotHasKey(ExpenseCategory::PAYROLL, $withheld);
        self::assertSame('2500.000', $full[ExpenseCategory::PAYROLL]);

        // And the total the engine publishes beside the rows is narrowed too, which is the half
        // that actually matters: rows that omit payroll under a total of 4,100 hand the figure to
        // anyone who subtracts.
        self::assertSame('1600.000', $this->groupedTotal($this->expensesReader()));
        self::assertSame('4100.000', $this->groupedTotal($this->payrollReader()));
    }

    #[Test]
    public function the_two_engines_agree_about_what_this_reader_may_see(): void
    {
        // The property that makes this a boundary rather than two filters. Whatever the reader
        // holds, the ledger list and the grouped report must describe the same set of postings —
        // otherwise the difference between them IS the withheld figure.
        foreach ([$this->expensesReader(), $this->payrollReader()] as $reader) {
            $fromTheList = BigDecimal::zero();

            foreach ($this->ledger($reader)['data'] as $row) {
                $fromTheList = $fromTheList->plus($row['debit'])->minus($row['credit']);
            }

            self::assertSame(
                $fromTheList->toScale(3)->__toString(),
                BigDecimal::of($this->groupedTotal($reader))->toScale(3)->__toString(),
                'the ledger list and the grouped report disagree about what this reader may see',
            );
        }
    }

    #[Test]
    public function a_sibling_companys_postings_on_a_shared_account_are_withheld_and_labelled_alike(): void
    {
        /*
         * A chart Odoo shares between companies, which `AccountMapper` mirrors as ONE account row
         * owned by "the first entry we can resolve". The siblings' journal lines point at that same
         * row, so there are two things to get right about them and they are not the same thing.
         *
         * The withholding is the disclosure boundary and is tested first: a sibling's reader
         * without the payroll grant must not be shown the sibling's own salaries either.
         *
         * The label is a correctness matter rather than a disclosure one, and is what the second
         * half asserts. A reader who DOES hold the grant should find that spend under `payroll`
         * and not under `other` — otherwise the shared account is categorised by which company's
         * line is being grouped, and the owner and the sibling read two different charts of the
         * same account.
         */
        $sibling = Company::query()->create([
            'odoo_connection_id' => $this->connection->id,
            'odoo_id' => 91,
            'name' => 'Sibling Company',
            'currency_code' => 'KWD',
            'country_code' => 'KW',
            'is_active' => true,
            'sequence' => 8,
        ]);

        // Posted by the sibling, against the account company A owns and classified.
        $this->line(20, $this->salaries, '800', company: $sibling);

        $blind = $this->userWith(
            [Permissions::DASHBOARD_VIEW, Permissions::FINANCE_VIEW, Permissions::FINANCE_VIEW_JOURNAL_DETAILS, Permissions::FINANCE_VIEW_EXPENSES],
            [$sibling->id],
        );

        self::assertSame([], $this->codes($this->ledger($blind)));
        self::assertSame([], $this->grouped($blind));

        $entitled = $this->userWith(
            [
                Permissions::DASHBOARD_VIEW,
                Permissions::FINANCE_VIEW,
                Permissions::FINANCE_VIEW_JOURNAL_DETAILS,
                Permissions::FINANCE_VIEW_EXPENSES,
                Permissions::FINANCE_VIEW_PAYROLL_EXPENSES,
            ],
            [$sibling->id],
        );

        self::assertSame(['6300'], $this->codes($this->ledger($entitled)));
        self::assertSame([ExpenseCategory::PAYROLL => '800.000'], $this->grouped($entitled));
    }

    #[Test]
    public function a_reader_of_a_company_that_classified_nothing_is_withheld_nothing(): void
    {
        // Stated as a test rather than left as a caveat in prose. A second company with the same
        // account codes and no mapping shows every one of them to an expenses reader, because
        // there is nothing on file that says which of them is payroll.
        $other = Company::query()->create([
            'odoo_connection_id' => $this->connection->id,
            'odoo_id' => 90,
            'name' => 'Unmapped Company',
            'currency_code' => 'KWD',
            'country_code' => 'KW',
            'is_active' => true,
            'sequence' => 9,
        ]);

        $theirSalaries = $this->account('6300', 'Salaries', company: $other);
        $this->line(10, $theirSalaries, '3000', company: $other);

        $reader = $this->userWith(
            [Permissions::DASHBOARD_VIEW, Permissions::FINANCE_VIEW, Permissions::FINANCE_VIEW_JOURNAL_DETAILS, Permissions::FINANCE_VIEW_EXPENSES],
            [$other->id],
        );

        self::assertSame(['6300'], $this->codes($this->ledger($reader)));
    }

    // ── Helpers ─────────────────────────────────────────────────────────────────────────

    private function expensesReader(): User
    {
        return $this->userWith(
            [Permissions::DASHBOARD_VIEW, Permissions::FINANCE_VIEW, Permissions::FINANCE_VIEW_JOURNAL_DETAILS, Permissions::FINANCE_VIEW_EXPENSES],
            [$this->company->id],
        );
    }

    private function payrollReader(): User
    {
        return $this->userWith(
            [
                Permissions::DASHBOARD_VIEW,
                Permissions::FINANCE_VIEW,
                Permissions::FINANCE_VIEW_JOURNAL_DETAILS,
                Permissions::FINANCE_VIEW_EXPENSES,
                Permissions::FINANCE_VIEW_PAYROLL_EXPENSES,
            ],
            [$this->company->id],
        );
    }

    private function ledger(User $user, string $query = ''): array
    {
        return $this->actingAs($user)
            ->getJson('/api/v1/ledger/entry-lines'.$query)
            ->assertOk()
            ->json();
    }

    /** @return array<string, string> category => operating expenses, as the BI engine groups them */
    private function grouped(User $user): array
    {
        $rows = [];

        foreach ($this->askGrouped($user)['data']['rows'] as $row) {
            $rows[(string) $row['keys']['expense_category']] = (string) $row['metrics']['operating_expenses']['value'];
        }

        ksort($rows);

        return $rows;
    }

    /** The total the engine itself published beside those rows. */
    private function groupedTotal(User $user): string
    {
        return (string) $this->askGrouped($user)['data']['totals']['operating_expenses']['value'];
    }

    private function askGrouped(User $user): array
    {
        return $this->actingAs($user)
            ->getJson('/api/v1/analytics/query?'.http_build_query([
                'metrics' => ['operating_expenses'],
                'dimensions' => ['expense_category'],
                'range' => 'custom',
                'start' => '2026-06-01',
                'end' => '2026-06-30',
                'currency' => 'KWD',
            ]))
            ->assertOk()
            ->json();
    }

    /** @return list<string> */
    private function codes(array $body): array
    {
        $codes = array_column($body['data'], 'account_code');
        sort($codes);

        return $codes;
    }

    private function account(string $code, string $name, ?Company $company = null): AccountingAccount
    {
        $company ??= $this->company;

        return AccountingAccount::query()->withoutGlobalScopes()->create([
            'odoo_connection_id' => $company->odoo_connection_id,
            'odoo_id' => crc32($company->id.'-'.$code),
            'company_id' => $company->id,
            'code' => $code,
            'name' => $name,
            'account_type' => 'expense',
            'internal_group' => 'expense',
            'reconcile' => false,
            'deprecated' => false,
            'currency_code' => 'KWD',
            'synced_at' => now(),
        ]);
    }

    private function line(int $odooId, AccountingAccount $account, string $debit, ?Company $company = null): AccountingEntryLine
    {
        $company ??= $this->company;

        return AccountingEntryLine::query()->create([
            'odoo_connection_id' => $company->odoo_connection_id,
            'odoo_id' => $odooId,
            'company_id' => $company->id,
            'move_odoo_id' => 9000 + $odooId,
            'move_name' => 'JE/'.$odooId,
            'move_type' => 'entry',
            'move_state' => 'posted',
            'accounting_account_id' => $account->id,
            'account_code' => $account->code,
            'account_type' => 'expense',
            'internal_group' => 'expense',
            'journal_type' => 'purchase',
            'date' => '2026-06-10',
            'name' => $account->name,
            'debit' => $debit,
            'credit' => '0',
            'balance' => (string) BigDecimal::of($debit)->toScale(3),
            'currency_code' => 'KWD',
            'company_currency_code' => 'KWD',
            'amount_residual' => '0',
            'reconciled' => false,
            'synced_at' => now(),
        ]);
    }
}
