<?php

declare(strict_types=1);

namespace Tests\Feature\Finance;

use App\Domain\Access\Permissions as P;
use App\Domain\Business\AccountRoles;
use App\Domain\Business\AccountsThatCarryTax;
use App\Domain\Business\LedgerDisclosure;
use App\Domain\Sync\PostSyncPasses;
use App\Domain\Sync\SyncRunner;
use App\Models\Company;
use App\Models\OdooConnection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\RecordingProvider;
use Tests\Support\SignsInAfresh;
use Tests\TestCase;

/**
 * Which accounts carry a tax is kept on the account, and until somebody has looked the account stays closed.
 *
 * One company has five lines: a tax on the account 2200, its settlement made by hand on the same account, a
 * tax nobody can reclaim on the rent, the rent, and a machine. A sister has a line of its own on 2200.
 */
final class AccountsThatCarryTaxTest extends TestCase
{
    use RefreshDatabase;
    use SignsInAfresh;

    /** What comes to a list of lines at all, and what the permissions of the kinds rest on. */
    private const ANYBODY = [P::DASHBOARD_VIEW, P::FINANCE_VIEW, P::FINANCE_VIEW_JOURNAL_DETAILS, P::FINANCE_VIEW_TAX, P::INVENTORY_VIEW, P::INVENTORY_VIEW_VALUATION];

    private OdooConnection $connection;

    private Company $first;

    private Company $second;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedPermissions();
        [$this->connection, $this->first, $this->second] = $this->seedCompanies();

        foreach ([['2200', 'liability_current', 'liability'], ['6100', 'expense', 'expense'], ['1500', 'asset_fixed', 'asset']] as [$code, $type, $group]) {
            $this->account($this->connection, $code, $type, $group);
        }

        $this->line(1, '2200', 'tax charged');
        $this->line(2, '2200', 'tax settled');
        $this->line(3, '6100', 'tax in the rent');
        $this->line(4, '6100', 'rent');
        $this->line(5, '1500', 'machine');
        $this->line(6, '2200', 'settled by the sister', $this->second);
        $this->tax(1);
        $this->tax(3);
    }

    #[Test]
    public function an_account_nobody_has_looked_at_opens_only_to_whoever_holds_every_kind(): void
    {
        $everyKind = array_column(LedgerDisclosure::segments(), 'permission');

        // A tax is a tax whether or not its account was looked at. What else stands on it waits.
        self::assertSame(['tax charged', 'tax in the rent'], $this->shown([P::FINANCE_VIEW_TAX_JOURNALS]));
        self::assertSame(['rent'], $this->shown([P::FINANCE_VIEW_EXPENSES]));
        self::assertSame(['machine', 'rent', 'tax charged', 'tax in the rent', 'tax settled'], $this->shown($everyKind));

        // Another name on the account opens it as little.
        DB::table('account_roles')->insert([
            'company_id' => $this->first->id, 'accounting_account_id' => $this->idOf('2200'), 'role' => AccountRoles::STOCK_VALUATION, 'created_at' => now(), 'updated_at' => now(),
        ]);
        self::assertSame([], $this->shown([P::FINANCE_VIEW_STOCK_JOURNALS]));
        self::assertSame(
            ['expenses' => 1, 'tax' => 2, LedgerDisclosure::UNCLASSIFIED => 2],
            $this->withheld([P::FINANCE_VIEW_STOCK_JOURNALS]),
        );

        $this->look();
        self::assertSame([], $this->shown([P::FINANCE_VIEW_STOCK_JOURNALS]));
        self::assertSame(['tax charged', 'tax in the rent', 'tax settled'], $this->shown([P::FINANCE_VIEW_TAX_JOURNALS]));
        self::assertSame(['rent'], $this->shown([P::FINANCE_VIEW_EXPENSES]));
        self::assertSame(['expenses' => 1, 'tax' => 3, LedgerDisclosure::UNCLASSIFIED => 1], $this->withheld([P::FINANCE_VIEW_STOCK_JOURNALS]));
    }

    #[Test]
    public function the_passes_after_a_reading_mark_the_accounts_and_raise_the_number_only_where_they_changed_one(): void
    {
        $passes = new PostSyncPasses($this->connection);
        $number = fn (): int => (int) DB::table('odoo_connections')->where('id', $this->connection->id)->value('figures_version');
        $before = $number();

        self::assertSame(3, $passes->runAll()['accounts_that_carry_tax']);
        self::assertSame(['1500' => false, '2200' => true, '6100' => true], $this->marks());
        self::assertGreaterThan($before, $after = $number());

        self::assertSame(0, $passes->runAll()['accounts_that_carry_tax']);
        self::assertSame($after, $number());
    }

    #[Test]
    public function an_installation_that_stands_has_its_accounts_looked_at_by_the_migration(): void
    {
        $migration = require database_path('migrations/2027_05_14_090000_an_account_says_whether_it_carries_a_tax.php');
        $migration->down();
        self::assertFalse(Schema::hasColumn('accounting_accounts', 'carries_tax'));
        $migration->up();

        self::assertSame(['1500' => false, '2200' => true, '6100' => true], $this->marks());
        self::assertSame(0, $this->look());
    }

    #[Test]
    public function a_deleted_tax_takes_the_mark_back_and_one_the_mirror_still_keeps_does_not(): void
    {
        $this->look();
        DB::table('invoice_taxes')->where('odoo_id', 1)->update(['removed_at' => now()]);
        self::assertSame(0, $this->look());
        self::assertSame(['tax charged', 'tax in the rent', 'tax settled'], $this->shown([P::FINANCE_VIEW_TAX_JOURNALS]));

        DB::table('invoice_taxes')->where('odoo_id', 1)->delete();
        self::assertSame(1, $this->look());
        self::assertSame(['1500' => false, '2200' => false, '6100' => true], $this->marks());
        self::assertSame(['tax in the rent'], $this->shown([P::FINANCE_VIEW_TAX_JOURNALS]));
        self::assertSame(['expenses' => 1, LedgerDisclosure::UNCLASSIFIED => 3], $this->withheld([P::FINANCE_VIEW_TAX_JOURNALS]));
    }

    #[Test]
    public function a_tax_that_arrives_on_an_account_without_one_marks_it_in_the_same_moment(): void
    {
        $this->look();
        self::assertSame(['rent'], $this->shown([P::FINANCE_VIEW_EXPENSES]));

        // Either of the two records of it may come last.
        $this->tax(5);
        self::assertSame(1, AccountsThatCarryTax::arrived($this->connection->id, [4, 5]));
        self::assertSame(0, AccountsThatCarryTax::arrived($this->connection->id, [4, 5]));
        self::assertTrue($this->marks()['1500']);
        self::assertSame(['machine', 'tax charged', 'tax in the rent', 'tax settled'], $this->shown([P::FINANCE_VIEW_TAX_JOURNALS]));
    }

    #[Test]
    public function a_reading_of_taxes_leaves_no_moment_in_which_their_account_says_it_carries_none(): void
    {
        $this->look();
        $this->line(7, '1500', 'duty on the machine');
        DB::table('taxes')->insert([
            'odoo_connection_id' => $this->connection->id, 'odoo_id' => 12, 'company_id' => $this->first->id, 'name' => 'Duty', 'amount' => '5', 'amount_type' => 'percent',
            'type_tax_use' => 'sale', 'created_at' => now(), 'updated_at' => now(), 'synced_at' => now(),
        ]);

        // Only the step that reads the taxes, and none of the passes that come after all steps.
        $job = (new SyncRunner($this->connection, new RecordingProvider(pages: [[[
            'id' => 7, 'move_id' => [9501, 'INV/1'], 'tax_line_id' => [12, 'Duty'], 'name' => 'Duty', 'balance' => -10, 'amount_currency' => -10, 'currency_id' => false,
            'write_date' => '2026-06-10 10:00:00',
        ]]])))->run('invoice_taxes', 'incremental');

        self::assertSame(['succeeded', 1], [$job->status, DB::table('invoice_taxes')->where('odoo_id', 7)->count()]);
        self::assertTrue($this->marks()['1500']);
        self::assertSame(['rent'], $this->shown([P::FINANCE_VIEW_EXPENSES]));
        self::assertSame(['duty on the machine', 'machine', 'tax charged', 'tax in the rent', 'tax settled'], $this->shown([P::FINANCE_VIEW_TAX_JOURNALS]));
    }

    /** Every database of Odoo counts from one, so the same number is another record in another account. */
    #[Test]
    public function a_tax_of_another_odoo_account_with_the_same_number_marks_nothing_here(): void
    {
        $other = $this->connection->replicate(['is_primary']);
        $other->forceFill(['name' => 'Another account'])->save();
        $theirs = Company::query()->create(['odoo_connection_id' => $other->id, 'odoo_id' => 1, 'name' => 'Theirs', 'currency_code' => 'KWD', 'is_active' => true]);
        $this->account($other, '2200', 'liability_current', 'liability', $theirs);
        $this->tax(5, $other, $theirs);

        self::assertSame(0, AccountsThatCarryTax::arrived($other->id, [5]));
        self::assertSame(1, AccountsThatCarryTax::mark($other->id));
        $this->look();
        self::assertFalse($this->marks()['1500']);
    }

    /** What is on the page, how many there are and how many are withheld come from one reading of each kind. */
    #[Test]
    public function the_pages_of_a_list_over_two_companies_hold_every_open_line_once_and_in_order(): void
    {
        for ($number = 10; $number < 40; $number++) {
            $this->line($number, $number % 3 === 0 ? '1500' : '6100', 'more '.$number, $number % 2 === 0 ? $this->first : $this->second, '2026-05-'.str_pad((string) ($number % 7 + 1), 2, '0', STR_PAD_LEFT));
        }

        $this->look();
        // 30 more: ten on the machines and twenty on the rent, beside the one rent of the first company.
        $reader = $this->userWith([P::DASHBOARD_VIEW, P::FINANCE_VIEW, P::FINANCE_VIEW_JOURNAL_DETAILS, P::FINANCE_VIEW_EXPENSES, P::REPORTS_VIEW_COMBINED], [$this->first->id, $this->second->id]);
        $expected = DB::table('accounting_entry_lines')->where('accounting_account_id', $this->idOf('6100'))->where('odoo_id', '<>', 3)
            ->orderByDesc('date')->orderByDesc('id')->pluck('name')->all();
        self::assertCount(21, $expected);
        $read = [];

        foreach ([1, 2, 3] as $page) {
            $answer = $this->callAs($reader, 'GET', $this->acrossCompanies('/api/v1/ledger/entry-lines?per_page=8&page='.$page))->assertOk()->json();
            self::assertSame([21, 3], [$answer['meta']['total'], $answer['meta']['last_page']]);
            self::assertSame(['tax' => 4, LedgerDisclosure::UNCLASSIFIED => 11], array_column($answer['meta']['withheld'], 'lines', 'segment'));
            array_push($read, ...array_column($answer['data'], 'label'));
        }

        self::assertSame($expected, $read);

        // A search shortens the list and leaves what is said of the closed lines as it was.
        $found = $this->callAs($reader, 'GET', $this->acrossCompanies('/api/v1/ledger/entry-lines?search=more+1'))->assertOk()->json();
        self::assertSame(['more 10', 'more 11', 'more 13', 'more 14', 'more 16', 'more 17', 'more 19'], collect($found['data'])->pluck('label')->sort()->values()->all());
        self::assertSame(7, $found['meta']['total']);
        self::assertSame(['tax' => 4, LedgerDisclosure::UNCLASSIFIED => 11], array_column($found['meta']['withheld'], 'lines', 'segment'));
    }

    // ------------------------------------------------------------------

    private function look(): int
    {
        return AccountsThatCarryTax::mark($this->connection->id);
    }

    /** @return array<string, ?bool> */
    private function marks(): array
    {
        return DB::table('accounting_accounts')->where('odoo_connection_id', $this->connection->id)->orderBy('code')->pluck('carries_tax', 'code')->all();
    }

    /**
     * @param  list<string>  $holding
     * @return list<string> what stands on the lines of the first company this reader is shown
     */
    private function shown(array $holding): array
    {
        $lines = array_column($this->asked($holding)['data'], 'label');
        sort($lines);

        return $lines;
    }

    /**
     * @param  list<string>  $holding
     * @return array<string, int>
     */
    private function withheld(array $holding): array
    {
        $lines = array_column($this->asked($holding)['meta']['withheld'], 'lines', 'segment');
        ksort($lines);

        return $lines;
    }

    /**
     * @param  list<string>  $holding
     * @return array<string, mixed>
     */
    private function asked(array $holding): array
    {
        $reader = $this->userWith(array_values(array_unique([...self::ANYBODY, ...$holding])), [$this->first->id]);

        return $this->callAs($reader, 'GET', '/api/v1/ledger/entry-lines?per_page=100')->assertOk()->json();
    }

    private function idOf(string $code): int
    {
        return (int) DB::table('accounting_accounts')->where('odoo_connection_id', $this->connection->id)->where('code', $code)->value('id');
    }

    private function account(OdooConnection $in, string $code, string $type, string $group, ?Company $of = null): void
    {
        DB::table('accounting_accounts')->insert([
            'odoo_connection_id' => $in->id, 'odoo_id' => (int) $code, 'company_id' => ($of ?? $this->first)->id, 'code' => $code, 'name' => 'Account '.$code,
            'account_type' => $type, 'internal_group' => $group, 'reconcile' => false, 'deprecated' => false, 'synced_at' => now(),
        ]);
    }

    private function line(int $number, string $code, string $said, ?Company $of = null, string $on = '2026-06-10'): void
    {
        $account = DB::table('accounting_accounts')->where('id', $this->idOf($code))->first();

        DB::table('accounting_entry_lines')->insert([
            'odoo_connection_id' => $this->connection->id, 'odoo_id' => $number, 'company_id' => ($of ?? $this->first)->id, 'move_odoo_id' => 9000 + $number,
            'move_name' => 'JE/'.$number, 'move_type' => 'entry', 'move_state' => 'posted', 'accounting_account_id' => $account->id, 'account_odoo_id' => $account->odoo_id,
            'account_code' => $code, 'account_type' => $account->account_type, 'internal_group' => $account->internal_group, 'journal_type' => 'general', 'date' => $on,
            'name' => $said, 'debit' => '100', 'credit' => '0', 'balance' => '100', 'currency_code' => 'KWD', 'company_currency_code' => 'KWD', 'amount_residual' => '0',
            'reconciled' => false, 'synced_at' => now(),
        ]);
    }

    /** A tax of a document, whose own line in the ledger has this number. */
    private function tax(int $number, ?OdooConnection $in = null, ?Company $of = null): void
    {
        $about = [
            'odoo_connection_id' => ($in ?? $this->connection)->id, 'company_id' => ($of ?? $this->first)->id, 'currency_code' => 'KWD', 'company_currency_code' => 'KWD',
            'invoice_date' => '2026-06-10', 'move_type' => 'out_invoice', 'synced_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ];
        $invoice = DB::table('invoices')->insertGetId([...$about, 'odoo_id' => 9500 + $number, 'name' => 'INV/'.$number, 'state' => 'posted', 'date' => '2026-06-10']);
        DB::table('invoice_taxes')->insert([
            ...$about, 'odoo_id' => $number, 'invoice_id' => $invoice, 'move_odoo_id' => 9500 + $number, 'tax_odoo_id' => 1, 'name' => 'Sales tax',
            'base_amount_company' => '2000', 'tax_amount_company' => '100', 'tax_amount' => '100', 'move_state' => 'posted', 'sign' => 1,
        ]);
    }
}
