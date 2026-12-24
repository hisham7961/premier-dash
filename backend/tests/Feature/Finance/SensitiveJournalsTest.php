<?php

declare(strict_types=1);

namespace Tests\Feature\Finance;

use App\Domain\Access\CompanyAuthorityDesk;
use App\Domain\Access\ComparedWithOdoo;
use App\Domain\Access\Permissions as P;
use App\Domain\Access\Roles;
use App\Domain\Business\AccountRoles;
use App\Domain\Business\AccountsThatCarryTax;
use App\Domain\Business\ExpenseCategory;
use App\Domain\Business\LedgerDisclosure;
use App\Domain\Intelligence\Audit\EntryAccounts;
use App\Domain\Reconciliation\FinancialMeasure;
use App\Models\AccountingAccount;
use App\Models\AccountingEntryLine;
use App\Models\Company;
use App\Models\OdooConnection;
use App\Models\Permission;
use App\Models\ReportExport;
use App\Models\User;
use App\Models\UserCompanyPermission;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\LooksForAFigure;
use Tests\Support\SignsInAfresh;
use Tests\TestCase;

/**
 * The seven permissions over the lines of the ledger, and that every way to a line asks for the same.
 *
 * A month of two companies on one chart of accounts. Each line of the first is of another kind, with an
 * amount no other line has, so an amount in an answer says which line it came from.
 */
final class SensitiveJournalsTest extends TestCase
{
    use LooksForAFigure;
    use RefreshDatabase;
    use SignsInAfresh;

    /** Each line of the first company: account, Odoo's type, its group, debit, credit, and the kind it is. */
    private const LINES = [
        'rent' => ['6100', 'expense', 'expense', '101', '0', 'expenses'],
        'goods' => ['5000', 'expense_direct_cost', 'expense', '102', '0', 'cost_of_sales'],
        'salaries' => ['6200', 'expense', 'expense', '103', '0', 'payroll'],
        'sale' => ['4000', 'income', 'income', '0', '104', 'income'],
        'customer' => ['1200', 'asset_receivable', 'asset', '105', '0', 'receivables'],
        'supplier' => ['2100', 'liability_payable', 'liability', '0', '106', 'payables'],
        'bank' => ['1000', 'asset_cash', 'asset', '107', '0', 'bank'],
        'tax charged' => ['2200', 'liability_current', 'liability', '0', '108', 'tax'],
        'tax settled' => ['2200', 'liability_current', 'liability', '109', '0', 'tax'],
        'stock' => ['1400', 'asset_current', 'asset', '110', '0', 'stock'],
        'capital' => ['3000', 'equity', 'equity', '0', '111', 'owners'],
        'loan' => ['2500', 'liability_non_current', 'liability', '0', '112', 'owners'],
        'interest' => ['6300', 'expense', 'expense', '113', '0', 'owners'],
        'machine' => ['1500', 'asset_fixed', 'asset', '114', '0', null],
        'nobody said' => ['1900', 'asset_current', 'asset', '115', '0', null],
    ];

    /** What an accountant has by role, and what the new permissions rest on. */
    private const BY_ROLE = [
        P::DASHBOARD_VIEW, P::FINANCE_VIEW, P::FINANCE_VIEW_EXPENSES, P::FINANCE_VIEW_PAYROLL_EXPENSES, P::FINANCE_VIEW_PROFIT, P::FINANCE_VIEW_RECEIVABLES,
        P::FINANCE_VIEW_PAYABLES, P::FINANCE_VIEW_BANK_BALANCES, P::FINANCE_VIEW_TAX, P::INVENTORY_VIEW, P::INVENTORY_VIEW_VALUATION, P::REPORTS_VIEW, P::REPORTS_EXPORT,
        P::TAX_VIEW_EXPOSURE, P::TAX_EXPORT,
    ];

    private const WHOLE = ['trial_balance', 'general_ledger', 'balance_sheet', 'cash_flow_statement'];

    private OdooConnection $connection;

    private Company $first;

    private Company $second;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedPermissions();
        [$this->connection, $this->first, $this->second] = $this->seedCompanies();
        $this->second->update(['currency_code' => 'KWD', 'country_code' => 'KW']);
        $number = 0;

        foreach (self::LINES as $said => [$code, $type, $group, $debit, $credit]) {
            $this->line(++$number, $this->first, $code, $type, $group, $said, $debit, $credit);
        }

        // The sister has the same accounts, with other amounts.
        $this->line(51, $this->second, '2200', 'liability_current', 'liability', 'tax of the sister', '0', '208');
        $this->line(52, $this->second, '6100', 'expense', 'expense', 'rent of the sister', '201', '0');

        // The tax that Odoo worked out is the eighth line. The ninth was made by hand on the same account.
        $this->taxOn(8);
        // As the passes after a reading leave the accounts.
        AccountsThatCarryTax::mark($this->connection->id);

        foreach (['1400' => AccountRoles::STOCK_VALUATION, '2500' => AccountRoles::LOAN_RECEIVED, '6300' => AccountRoles::LOAN_INTEREST] as $code => $role) {
            DB::table('account_roles')->insert(['company_id' => $this->first->id, 'accounting_account_id' => $this->account((string) $code), 'role' => $role, 'created_at' => now(), 'updated_at' => now()]);
        }

        DB::table('expense_account_categories')->insert([
            'company_id' => $this->first->id, 'accounting_account_id' => $this->account('6200'), 'category' => ExpenseCategory::PAYROLL, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    // ------------------------------------------------------------------ the permissions

    #[Test]
    public function no_role_holds_any_of_the_seven_and_each_is_given_for_a_company(): void
    {
        $seven = P::overJournals();

        self::assertCount(7, $seven);
        self::assertSame([], array_diff($seven, P::givenByCompany()));

        foreach (Roles::catalogue() as $role => $definition) {
            if ($definition['permissions'] !== '*') {
                self::assertSame([], array_intersect($seven, (array) $definition['permissions']), $role);
            }
        }

        foreach ($seven as $key) {
            [, $name, $nameAr, $sensitive] = P::catalogue()[$key];
            self::assertNotSame($name, $nameAr);
            self::assertTrue($sensitive, $key);
        }
    }

    /** An installation that was filled before them is given the rows, once, and nobody the permission. */
    #[Test]
    public function an_installation_that_stands_is_given_the_permissions_and_nobody_holds_them(): void
    {
        $holds = $this->userWith([P::FINANCE_VIEW], [$this->first->id]);
        DB::table('permissions')->whereIn('key', P::overJournals())->delete();
        $migration = require database_path('migrations/2027_05_06_090000_sensitive_journals_are_seven_grants.php');

        $migration->up();
        $migration->up();

        self::assertEqualsCanonicalizing(P::overJournals(), DB::table('permissions')->whereIn('key', P::overJournals())->pluck('key')->all());
        self::assertSame([], array_values(array_filter(P::overJournals(), $holds->fresh()->hasPermission(...))));
    }

    // ------------------------------------------------------------------ the lines

    #[Test]
    public function every_line_is_of_one_kind_and_the_sql_of_every_reading_says_the_same_one(): void
    {
        $kinds = DB::table('accounting_entry_lines as l')->where('l.company_id', $this->first->id)
            ->selectRaw('l.name, '.LedgerDisclosure::segmentOf('l').' as kind')->pluck('kind', 'name')->all();

        self::assertEquals(array_map(static fn (array $line): ?string => $line[5], self::LINES), $kinds);

        // And narrowing to one kind gives the lines of that kind and no other.
        foreach (array_keys(LedgerDisclosure::segments()) as $kind) {
            self::assertEqualsCanonicalizing(
                array_keys(array_filter(self::LINES, static fn (array $line): bool => $line[5] === $kind)),
                LedgerDisclosure::narrow(AccountingEntryLine::query()->withoutGlobalScopes()->where('company_id', $this->first->id), [$kind])->pluck('name')->all(),
                $kind,
            );
        }
    }

    /** @return array<string, array{string, list<string>}> */
    public static function whatEachOpens(): array
    {
        return [
            'tax' => [P::FINANCE_VIEW_TAX_JOURNALS, ['tax charged', 'tax settled']],
            'stock' => [P::FINANCE_VIEW_STOCK_JOURNALS, ['stock']],
            'cost of sales' => [P::FINANCE_VIEW_COST_OF_SALES, ['goods']],
            'owners and loans' => [P::FINANCE_VIEW_SENSITIVE_ACCOUNTS, ['capital', 'interest', 'loan']],
        ];
    }

    /** @param  list<string>  $opens */
    #[DataProvider('whatEachOpens')]
    #[Test]
    public function each_permission_opens_its_own_lines_and_the_answer_says_what_is_left_out(string $key, array $opens): void
    {
        $byRole = ['bank', 'customer', 'rent', 'salaries', 'sale', 'supplier'];

        $without = $this->lines($this->reader([P::FINANCE_VIEW_JOURNAL_DETAILS]));
        self::assertEqualsCanonicalizing($byRole, array_column($without['data'], 'label'));
        self::assertSame(9, array_sum(array_column($without['meta']['withheld'], 'lines')), 'two of tax, one of stock, one of cost, three of owners, two of no kind');

        $with = $this->lines($this->reader([P::FINANCE_VIEW_JOURNAL_DETAILS, $key]));
        self::assertEqualsCanonicalizing([...$byRole, ...$opens], array_column($with['data'], 'label'));
        self::assertSame(9 - count($opens), array_sum(array_column($with['meta']['withheld'], 'lines')));
        self::assertStringContainsString('may be incomplete', $with['meta']['incomplete']['en']);
        self::assertStringContainsString('ناقصاً', $with['meta']['incomplete']['ar']);
    }

    /** A line of no kind could be of any, so only every kind together opens it: for the company of the line. */
    #[Test]
    public function a_line_of_no_kind_opens_for_whoever_holds_every_kind_for_its_company_and_for_nobody_else(): void
    {
        $this->line(53, $this->second, '1500', 'asset_fixed', 'asset', 'machine of the sister', '214', '0');
        $every = array_values(array_column(LedgerDisclosure::segments(), 'permission'));
        $none = static fn (array $body): ?array => collect($body['meta']['withheld'])->firstWhere('segment', LedgerDisclosure::UNCLASSIFIED);
        $labels = static fn (array $body): array => array_column($body['data'], 'label');

        // The owner has every kind and reads the whole ledger: nothing is left out and nothing is said to be.
        $owner = $this->lines($this->userWith([], isOwner: true), 'companies='.$this->first->id);
        self::assertEqualsCanonicalizing(array_keys(self::LINES), $labels($owner));
        self::assertSame([[], null], [$owner['meta']['withheld'], $owner['meta']['incomplete']]);

        // With any one of them missing the two are counted and named, and not shown.
        foreach ($every as $missing) {
            $body = $this->lines($this->userWith([P::DASHBOARD_VIEW, P::FINANCE_VIEW, P::FINANCE_VIEW_JOURNAL_DETAILS, ...array_diff($every, [$missing])], [$this->first->id]));
            self::assertSame([], array_intersect(['machine', 'nobody said'], $labels($body)), $missing);
            self::assertSame(2, $none($body)['lines'] ?? null, $missing);
        }

        // Asked for by itself it is given to the one and refused to the other.
        self::assertCount(2, $this->lines($this->userWith([], isOwner: true), 'segment[]=unclassified&companies='.$this->first->id)['data']);
        $this->callAs($this->reader([P::FINANCE_VIEW_JOURNAL_DETAILS]), 'GET', '/api/v1/ledger/entry-lines?segment[]=unclassified')->assertForbidden();

        // Every kind for one company opens nothing of no kind in its sister.
        $reader = $this->reader([P::REPORTS_VIEW_COMBINED, P::FINANCE_VIEW_JOURNAL_DETAILS], [$this->first->id, $this->second->id]);
        $this->give($reader, $this->first, [P::FINANCE_VIEW_TAX_JOURNALS, P::FINANCE_VIEW_STOCK_JOURNALS, P::FINANCE_VIEW_COST_OF_SALES, P::FINANCE_VIEW_SENSITIVE_ACCOUNTS]);
        $both = $this->lines($reader, 'companies='.$this->first->id.','.$this->second->id);
        self::assertContains('machine', $labels($both));
        self::assertNotContains('machine of the sister', $labels($both));
        self::assertSame(1, $none($both)['lines']);

        // The amount of an entry with such a line in it, in the audit of the books, costs the same.
        self::assertEqualsCanonicalizing($every, EntryAccounts::needs('bank,'.LedgerDisclosure::UNCLASSIFIED));
        self::assertSame([P::FINANCE_VIEW_BANK_BALANCES], EntryAccounts::needs('bank'));
    }

    /** The chart of accounts is one for both, and the permission is for the company of the line. */
    #[Test]
    public function what_is_given_for_one_company_opens_no_line_of_its_sister_on_the_same_account(): void
    {
        $reader = $this->reader([P::REPORTS_VIEW_COMBINED], [$this->first->id, $this->second->id]);
        $this->give($reader, $this->first, [P::FINANCE_VIEW_JOURNAL_DETAILS, P::FINANCE_VIEW_TAX_JOURNALS]);

        $labels = static fn (array $body): array => array_column($body['data'], 'label');
        self::assertContains('tax settled', $labels($this->lines($reader, 'companies='.$this->first->id)));
        $this->callAs($reader->fresh(), 'GET', '/api/v1/ledger/entry-lines?companies='.$this->second->id)->assertForbidden();

        // With the journal lines of both, the tax of the sister is still counted and not shown.
        $this->give($reader, $this->second, [P::FINANCE_VIEW_JOURNAL_DETAILS]);
        $both = $this->lines($reader, 'companies='.$this->first->id.','.$this->second->id);
        self::assertContains('tax settled', $labels($both));
        self::assertContains('rent of the sister', $labels($both));
        self::assertNotContains('tax of the sister', $labels($both));
        self::assertSame(1, collect($both['meta']['withheld'])->firstWhere('segment', 'tax')['lines']);
    }

    #[Test]
    public function the_list_is_closed_without_the_permission_for_lines_and_says_which_it_is(): void
    {
        $answer = $this->actingAs($this->reader(array_diff(P::overJournals(), [P::FINANCE_VIEW_JOURNAL_DETAILS])))
            ->getJson('/api/v1/ledger/entry-lines')->assertForbidden();

        self::assertStringContainsString(P::catalogue()[P::FINANCE_VIEW_JOURNAL_DETAILS][1], (string) $answer->json('message'));
        self::assertStringContainsString('Ask an owner', (string) $answer->json('message'));
    }

    // ------------------------------------------------------------------ the statements

    #[Test]
    public function a_statement_that_would_lay_a_kind_open_is_refused_whole_and_names_what_is_missing(): void
    {
        $of = ['companies' => $this->first->id, 'range' => 'custom', 'start' => '2026-06-01', 'end' => '2026-06-30'];
        $lacksStock = $this->reader(array_diff(P::overJournals(), [P::FINANCE_VIEW_STOCK_JOURNALS]));
        $holdsAll = $this->reader(P::overJournals());

        foreach (self::WHOLE as $report) {
            $refused = $this->actingAs($lacksStock)->getJson('/api/v1/reports/'.$report.'?'.http_build_query($of))->assertForbidden();
            self::assertStringContainsString(P::catalogue()[P::FINANCE_VIEW_STOCK_JOURNALS][1], (string) $refused->json('message'), $report);
            self::assertFigureNowhere('110', $refused->json());
            $this->actingAs($holdsAll)->getJson('/api/v1/reports/'.$report.'?'.http_build_query($of))->assertOk();
        }

        $closed = $this->actingAs($lacksStock)->getJson('/api/v1/reports')->assertOk();
        self::assertEqualsCanonicalizing(self::WHOLE, array_values(array_intersect(array_column($closed->json('meta.closed'), 'id'), self::WHOLE)));
        self::assertStringContainsString(P::catalogue()[P::FINANCE_VIEW_STOCK_JOURNALS][2], (string) $closed->json('meta.closed.0.needs.ar'));
        self::assertSame([], $this->actingAs($holdsAll)->getJson('/api/v1/reports')->assertOk()->json('meta.closed'));

        // They stand on the shelf of the statements, and what they lack together is said once.
        $shelves = collect($closed->json('data'))->keyBy('id');
        self::assertEqualsCanonicalizing(self::WHOLE, array_values(array_intersect(array_column($shelves['finance']['closed'][0]['reports'], 'id'), self::WHOLE)));
        self::assertCount(count(array_unique(array_column(array_column($closed->json('meta.closed'), 'needs'), 'en'))), $shelves->pluck('closed')->flatten(1));
        self::assertSame([], collect($this->actingAs($holdsAll)->getJson('/api/v1/reports')->json('data'))->pluck('closed')->flatten(1)->all());
    }

    #[Test]
    public function profit_and_loss_keeps_its_total_for_cost_of_sales_and_names_no_account_of_it(): void
    {
        $url = '/api/v1/reports/profit_and_loss?'.http_build_query(['companies' => $this->first->id, 'range' => 'custom', 'start' => '2026-06-01', 'end' => '2026-06-30', 'per_page' => 200]);
        $total = (string) $this->actingAs($this->reader([]))->getJson($url)->assertOk()->getContent();
        $detail = (string) $this->actingAs($this->reader([P::FINANCE_VIEW_COST_OF_SALES]))->getJson($url)->assertOk()->getContent();

        self::assertStringContainsString('102.000', $total);
        self::assertStringNotContainsString('"5000"', $total);
        self::assertStringContainsString('"5000"', $detail);
        self::assertStringContainsString('"6100"', $total, 'the other accounts stay as they were');
    }

    /** The interest on a loan is of owners and loans before it is an expense, in the statement as in the list. */
    #[Test]
    public function profit_and_loss_names_no_account_of_a_loan_to_whoever_may_not_open_those(): void
    {
        $url = '/api/v1/reports/profit_and_loss?'.http_build_query(['companies' => $this->first->id, 'range' => 'custom', 'start' => '2026-06-01', 'end' => '2026-06-30', 'per_page' => 200]);
        $without = $this->actingAs($this->reader([]))->getJson($url)->assertOk();
        $with = (string) $this->actingAs($this->reader([P::FINANCE_VIEW_SENSITIVE_ACCOUNTS]))->getJson($url)->assertOk()->getContent();

        self::assertStringContainsString('113.000', $with);
        self::assertStringContainsString('"6300"', $with);
        self::assertStringNotContainsString('113.000', (string) $without->getContent());
        self::assertStringNotContainsString('"6300"', (string) $without->getContent());
        self::assertStringContainsString('are not shown', (string) $without->getContent());
        // 101 of rent, 103 of salaries and 113 of interest: what they come to is said as before.
        self::assertStringContainsString('317.000', (string) $without->getContent());
    }

    // ------------------------------------------------------------------ files

    #[Test]
    public function a_file_asks_for_its_own_permission_when_it_is_made_and_again_when_it_is_taken(): void
    {
        Storage::fake((string) config('premier.exports.disk', 'local'));
        $ask = fn (User $by): TestResponse => $this->actingAs($by)->postJson('/api/v1/exports', [
            'report' => 'trial_balance', 'format' => 'csv', 'mode' => 'sync', 'companies' => (string) $this->first->id, 'range' => 'custom', 'start' => '2026-06-01', 'end' => '2026-06-30',
        ]);

        $refused = $ask($this->reader(array_diff(P::overJournals(), [P::FINANCE_EXPORT_SENSITIVE_JOURNALS])))->assertForbidden();
        self::assertStringContainsString(P::catalogue()[P::FINANCE_EXPORT_SENSITIVE_JOURNALS][1], (string) $refused->json('message'));
        self::assertSame(0, ReportExport::query()->withoutGlobalScopes()->count());

        $reader = $this->reader([]);
        $this->give($reader, $this->first, P::overJournals());
        $made = $ask($reader)->assertCreated();
        $address = (string) parse_url((string) $made->json('data.download_url'), PHP_URL_PATH);
        self::assertStringContainsString('110', $this->actingAs($reader)->get($address)->assertOk()->streamedContent());

        // Taken back since, one of the kinds it states and not the permission for files.
        UserCompanyPermission::query()->where('user_id', $reader->id)
            ->where('permission_id', Permission::query()->where('key', P::FINANCE_VIEW_STOCK_JOURNALS)->value('id'))->delete();
        $this->app['auth']->forgetGuards();
        $this->actingAs($reader->fresh())->get($address)->assertForbidden();
    }

    #[Test]
    public function a_standing_delivery_of_such_a_statement_is_not_set_up_without_them(): void
    {
        $setUp = fn (User $by): TestResponse => $this->actingAs($by)->postJson('/api/v1/reports/schedules', [
            'name' => 'Monthly balances', 'report' => 'trial_balance', 'format' => 'csv', 'range' => 'last_month', 'cadence' => 'daily', 'hour' => 7,
        ]);

        self::assertContains($setUp($this->reader(array_diff(P::overJournals(), [P::FINANCE_VIEW_TAX_JOURNALS])))->status(), [403, 404, 422]);
        self::assertContains($setUp($this->reader(array_diff(P::overJournals(), [P::FINANCE_EXPORT_SENSITIVE_JOURNALS])))->status(), [403, 422]);
        $setUp($this->reader(P::overJournals()))->assertCreated();
    }

    // ------------------------------------------------------------------ the comparison with Odoo

    #[Test]
    public function every_figure_compared_with_odoo_says_what_it_costs(): void
    {
        self::assertEqualsCanonicalizing(FinancialMeasure::ALL, ComparedWithOdoo::measures());

        foreach (FinancialMeasure::ALL as $measure) {
            self::assertContains(P::FINANCE_VIEW_RECONCILIATIONS, ComparedWithOdoo::permissionsFor($measure));
            self::assertGreaterThan(1, count(ComparedWithOdoo::permissionsFor($measure)), $measure.' costs what it costs elsewhere as well');
            self::assertContains(P::FINANCE_EXPORT_SENSITIVE_JOURNALS, ComparedWithOdoo::permissionsFor($measure, inAFile: true));
        }
    }

    /** That the two sides differ is for whoever watches over the reading, on the page and in the file. */
    #[Test]
    public function the_comparison_says_that_a_figure_differs_and_its_amounts_only_to_whoever_may_open_them(): void
    {
        $amounts = $this->compared();
        $watches = [P::ADMIN_VIEW, P::ADMIN_VIEW_SYNC_HEALTH];
        $page = fn (array $with): string => (string) $this->actingAs($this->userWith(array_values(array_unique($with)), [$this->first->id]))->getJson('/api/v1/admin/reconciliation')->assertOk()->getContent();
        $file = fn (array $with): string => $this->actingAs($this->userWith(array_values(array_unique($with)), [$this->first->id]))->get('/api/v1/admin/reconciliation/export')->assertOk()->streamedContent();

        foreach ([$page, $file] as $read) {
            // Not with watching alone, nor with the permission of the figure, nor with the one for such amounts.
            foreach ([$watches, [...$watches, ...self::BY_ROLE], [...$watches, P::FINANCE_VIEW, P::FINANCE_VIEW_RECONCILIATIONS]] as $with) {
                $said = $read($with);

                foreach (array_diff_key($amounts, [FinancialMeasure::INVOICED_REVENUE => 1]) as $measure => $amount) {
                    self::assertStringContainsString($measure, $said);
                    self::assertStringNotContainsString($amount, $said, $measure);
                }
            }
        }

        $opens = [...$watches, ...self::BY_ROLE, P::FINANCE_VIEW_RECONCILIATIONS];

        foreach ($amounts as $measure => $amount) {
            self::assertStringContainsString($amount, $page($opens), $measure);
            self::assertStringNotContainsString($amount, $file($opens), $measure.' takes one more in a file');
            self::assertStringContainsString($amount, $file([...$opens, P::FINANCE_EXPORT_SENSITIVE_JOURNALS]), $measure);
        }
    }

    #[Test]
    public function the_report_of_that_comparison_and_its_finding_keep_the_same_amounts(): void
    {
        $amounts = $this->compared();
        $watches = [P::ADMIN_VIEW, P::ADMIN_VIEW_SYNC_HEALTH, P::REPORTS_VIEW, P::REPORTS_EXPORT];
        $run = fn (array $with): string => (string) $this->actingAs($this->userWith(array_values(array_unique($with)), [$this->first->id]))
            ->getJson('/api/v1/reports/odoo_reconciliation?range=custom&start=2026-06-01&end=2026-06-30')->assertOk()->getContent();
        $find = fn (array $with): string => (string) $this->actingAs($this->userWith(array_values(array_unique($with)), [$this->first->id]))
            ->getJson('/api/v1/admin/data-quality')->assertOk()->getContent();

        foreach ([$run, $find] as $read) {
            foreach ($amounts as $measure => $amount) {
                self::assertStringNotContainsString($amount, $read([...$watches, ...self::BY_ROLE]), $measure);
            }
        }

        self::assertStringContainsString($amounts[FinancialMeasure::RECEIVABLES], $run([...$watches, ...self::BY_ROLE, P::FINANCE_VIEW_RECONCILIATIONS]));
    }

    // ------------------------------------------------------------------ fixtures

    /** @return array<string, string> the amount Odoo gave for each of these */
    private function compared(): array
    {
        $amounts = [
            FinancialMeasure::RECEIVABLES => '7101.250', FinancialMeasure::PAYABLES => '7102.250', FinancialMeasure::INVENTORY_VALUE => '7103.250',
            FinancialMeasure::INVOICED_REVENUE => '7104.250', FinancialMeasure::TAXES => '7105.250',
        ];
        $batch = '00000000-0000-4000-8000-000000000001';
        DB::table('reconciliation_runs')->insert([
            'batch_id' => $batch, 'odoo_connection_id' => $this->connection->id, 'state' => 'completed',
            'from_date' => '2026-06-01', 'to_date' => '2026-06-30', 'created_at' => now(), 'updated_at' => now(), 'started_at' => now(), 'finished_at' => now(),
        ]);

        foreach ($amounts as $measure => $amount) {
            DB::table('reconciliation_checks')->insert([
                'odoo_connection_id' => $this->connection->id, 'batch_id' => $batch, 'measure' => $measure, 'company_id' => $this->first->id, 'currency_code' => 'KWD',
                'period_start' => '2026-06-01', 'period_end' => '2026-06-30', 'status' => 'differs', 'source_value' => $amount, 'local_value' => '1.000', 'difference' => $amount,
                'checked_at' => now(), 'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        return $amounts;
    }

    /**
     * Somebody with what an accountant has, and these beside it.
     *
     * @param  array<array-key, string>  $keys
     * @param  list<int>|null  $companies
     */
    private function reader(array $keys, ?array $companies = null): User
    {
        return $this->userWith([...self::BY_ROLE, ...array_values($keys)], $companies ?? [$this->first->id]);
    }

    /** @param  list<string>  $keys */
    private function give(User $reader, Company $for, array $keys): void
    {
        $owner = $this->userWith([], isOwner: true);

        foreach ($keys as $key) {
            [, $problems] = app(CompanyAuthorityDesk::class)->give($owner, $reader, $key, [(int) $for->id], 'For the year end', null, null);
            self::assertSame([], $problems, $key);
        }
    }

    /** @return array<string, mixed> */
    private function lines(User $reader, string $query = ''): array
    {
        return $this->callAs($reader->fresh(), 'GET', '/api/v1/ledger/entry-lines?per_page=100&'.$query)->assertOk()->json();
    }

    private function account(string $code): int
    {
        return (int) DB::table('accounting_accounts')->where('odoo_id', (int) $code)->value('id');
    }

    private function line(int $number, Company $of, string $code, string $type, string $group, string $said, string $debit, string $credit): void
    {
        $account = AccountingAccount::query()->withoutGlobalScopes()->firstOrCreate(
            ['odoo_connection_id' => $this->connection->id, 'odoo_id' => (int) $code],
            [
                'company_id' => $this->first->id, 'code' => $code, 'name' => $said, 'account_type' => $type, 'internal_group' => $group,
                'reconcile' => false, 'deprecated' => false, 'synced_at' => now(),
            ],
        );

        AccountingEntryLine::query()->create([
            'odoo_connection_id' => $this->connection->id, 'odoo_id' => $number, 'company_id' => $of->id, 'move_odoo_id' => 9000 + $number, 'move_name' => 'JE/'.$number,
            'move_type' => 'entry', 'move_state' => 'posted', 'accounting_account_id' => $account->id, 'account_code' => $code, 'account_type' => $type,
            'internal_group' => $group, 'journal_type' => 'general', 'date' => '2026-06-10', 'name' => $said, 'debit' => $debit, 'credit' => $credit,
            'balance' => (string) ((int) $debit - (int) $credit), 'currency_code' => 'KWD', 'company_currency_code' => 'KWD', 'amount_residual' => '0',
            'reconciled' => false, 'synced_at' => now(),
        ]);
    }

    /** The document Odoo worked a tax out on, whose own line in the books has this number. */
    private function taxOn(int $number): void
    {
        $about = [
            'odoo_connection_id' => $this->connection->id, 'company_id' => $this->first->id, 'currency_code' => 'KWD', 'company_currency_code' => 'KWD',
            'invoice_date' => '2026-06-10', 'move_type' => 'out_invoice', 'synced_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ];
        $invoice = DB::table('invoices')->insertGetId([...$about, 'odoo_id' => 9100, 'name' => 'INV/1', 'state' => 'posted', 'date' => '2026-06-10']);
        $tax = DB::table('taxes')->insertGetId([
            'odoo_connection_id' => $this->connection->id, 'odoo_id' => 1, 'company_id' => $this->first->id, 'name' => 'Sales tax', 'type_tax_use' => 'sale',
            'amount_type' => 'percent', 'amount' => '5', 'classification' => 'rated', 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('invoice_taxes')->insert([
            ...$about, 'odoo_id' => $number, 'invoice_id' => $invoice, 'move_odoo_id' => 9100, 'tax_id' => $tax, 'tax_odoo_id' => 1, 'name' => 'Sales tax',
            'base_amount_company' => '2160', 'tax_amount_company' => '108', 'tax_amount' => '108', 'move_state' => 'posted', 'sign' => 1,
        ]);
    }
}
