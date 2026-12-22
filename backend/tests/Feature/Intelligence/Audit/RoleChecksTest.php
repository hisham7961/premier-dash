<?php

declare(strict_types=1);

namespace Tests\Feature\Intelligence\Audit;

use App\Domain\Access\Permissions;
use App\Domain\Business\AccountRoles;
use App\Domain\Intelligence\Audit\BooksAudit;
use App\Domain\Intelligence\Audit\CheckResult;
use App\Models\AccountingAccount;
use App\Models\AccountRole;
use App\Models\Company;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\MirroredBooks;

/** Checks that depend on what the company has said an account is for, and what they say before it has. */
final class RoleChecksTest extends AuditTestCase
{
    // ─── The roles themselves ───

    #[Test]
    public function an_account_is_given_a_role_once_and_can_lose_it(): void
    {
        $account = $this->books->account('liability_current', 'Fixture partner account');

        $this->role($account, AccountRoles::OWNER_CURRENT_ACCOUNT);
        $this->role($account, AccountRoles::LOAN_RECEIVED);
        self::assertSame([AccountRoles::LOAN_RECEIVED], AccountRole::query()->withoutGlobalScopes()->pluck('role')->all());

        AccountRoles::assign($this->home, $this->mirrored($account), null);
        self::assertSame(0, AccountRole::query()->withoutGlobalScopes()->count());
    }

    #[Test]
    public function one_company_cannot_describe_an_account_of_another(): void
    {
        $theirs = (new MirroredBooks($this->other))->account('equity', 'Fixture capital');

        $this->expectException(InvalidArgumentException::class);
        AccountRoles::assign($this->home, $this->mirrored($theirs), AccountRoles::OWNER_CAPITAL);
    }

    #[Test]
    public function a_role_that_cannot_sit_in_that_part_of_the_chart_is_refused(): void
    {
        $sales = $this->books->account('income', 'Fixture sales');

        $this->expectException(InvalidArgumentException::class);
        $this->role($sales, AccountRoles::LOAN_RECEIVED);
    }

    #[Test]
    public function only_accounts_a_role_could_sit_on_are_offered(): void
    {
        $this->books->account('asset_cash', 'Fixture bank');
        $this->books->account('asset_receivable', 'Fixture customers');
        $loan = $this->books->account('liability_non_current', 'Fixture bank loan');
        (new MirroredBooks($this->sister, 5000))->account('liability_non_current', 'Sister loan');

        self::assertSame([$loan->id], array_keys(AccountRoles::forCompany($this->home)));
    }

    // ─── Before anybody has said ───

    /** @return array<string, array{0: string}> */
    public static function checksThatNeedARole(): array
    {
        return [
            'owners' => ['owner_movements'],
            'loans and dividends' => ['loans_and_distributions'],
            'deferred revenue' => ['deferred_revenue'],
            'stock' => ['stock_against_books'],
        ];
    }

    /** A loan sits in plain sight, by its name. The name is not evidence, and nothing is guessed. */
    #[Test]
    #[DataProvider('checksThatNeedARole')]
    public function a_check_that_needs_a_role_is_not_run_and_never_reads_an_account_by_its_name(string $key): void
    {
        $bank = $this->books->account('asset_cash', 'Fixture bank');

        foreach (['Loan from owner', 'Dividends payable', 'Deferred revenue', 'Partner current account'] as $place => $name) {
            $this->books->entry('MISC/'.$place, '2026-03-05', [[$bank, '500.000', '0'], [$this->books->account('liability_current', $name), '0', '500.000']]);
        }

        $result = $this->examine($key);

        self::assertSame([CheckResult::NOT_CHECKED, CheckResult::NOT_CLASSIFIED], [$result->status, $result->code]);
    }

    /** The other company has named its accounts. That is about its books. */
    #[Test]
    public function a_role_given_in_one_company_does_not_open_the_check_for_another(): void
    {
        $sister = (new MirroredBooks($this->sister, 5000))->readEverything();
        $this->role($sister->account('equity', 'Sister capital'), AccountRoles::OWNER_CAPITAL, $this->sister);

        self::assertSame(CheckResult::NOT_CLASSIFIED, $this->examine('owner_movements')->code);
        self::assertSame(CheckResult::NOTHING_TO_EXAMINE, $this->examine('owner_movements', [$this->sister])->code);
    }

    // ─── Owners ───

    #[Test]
    public function movements_with_owners_are_listed_by_direction_with_the_party_as_an_identifier_only(): void
    {
        $bank = $this->books->account('asset_cash', 'Fixture bank');
        $current = $this->books->account('liability_current', 'Fixture partner account', '211000');
        $capital = $this->books->account('equity', 'Fixture capital', '310000');
        $this->role($current, AccountRoles::OWNER_CURRENT_ACCOUNT);
        $this->role($capital, AccountRoles::OWNER_CAPITAL);
        $owner = $this->books->partner('Fixture Owner A');

        $this->books->entry('MISC/1', '2026-02-05', [[$bank, '1000.000', '0'], [$current, '0', '1000.000', ['partner_odoo_id' => $owner]]]);
        $this->books->entry('MISC/2', '2026-03-05', [[$current, '400.000', '0', ['partner_odoo_id' => $owner]], [$bank, '0', '400.000']]);
        $this->books->entry('MISC/3', '2026-04-05', [[$current, '250.000', '0'], [$bank, '0', '250.000']]);
        // From one owner's account to capital: nothing came in and nothing went out.
        $this->books->entry('MISC/4', '2026-05-05', [[$current, '300.000', '0'], [$capital, '0', '300.000']]);

        $result = $this->examine('owner_movements');
        $rows = array_column($result->evidence, null, 'reference');

        self::assertSame(['received_from_owners' => 1, 'paid_to_owners' => 2], $this->conditions($result));
        self::assertSame([$owner, '1000.000000', '2026-02-05'], [$rows['MISC/1']['party_odoo_id'], $rows['MISC/1']['amount'], $rows['MISC/1']['date']]);
        self::assertSame(['211000'], array_column($rows['MISC/2']['values'], 'value'));
        self::assertSame(['211000', 'None, or more than one'], array_column($rows['MISC/3']['values'], 'value'));
        self::assertStringNotContainsString('Fixture Owner A', (string) json_encode($result->jsonSerialize()), 'A name is looked up when somebody who may see it asks.');
    }

    #[Test]
    public function a_reader_who_may_not_see_owners_is_told_the_check_exists_and_nothing_of_what_it_found(): void
    {
        $current = $this->books->account('liability_current', 'Fixture partner account', '211000');
        $this->role($current, AccountRoles::OWNER_CURRENT_ACCOUNT);
        $this->books->entry('MISC/1', '2026-02-05', [[$this->books->account('asset_cash', 'Fixture bank'), '1000.000', '0'], [$current, '0', '1000.000']]);

        $everything = $this->everyPermission();
        $without = array_values(array_diff($everything, [Permissions::LEGAL_VIEW_SENSITIVE_PARTIES]));
        $report = app(BooksAudit::class)->run($this->scope(), $this->userWith($without, [$this->home->id]));

        self::assertContains('owner_movements', $report['withheld']);
        self::assertNotContains('owner_movements', array_column($report['findings'], 'check'));
        self::assertStringNotContainsString('MISC/1', (string) json_encode($report));

        $report = app(BooksAudit::class)->run($this->scope(), $this->userWith($everything, [$this->home->id]));
        self::assertContains('owner_movements', array_column($report['findings'], 'check'));
    }

    /** Odoo types the account itself, so the movement is certain and only its meaning is not. */
    #[Test]
    public function a_change_in_equity_is_shown_even_when_nobody_has_named_the_account(): void
    {
        $this->books->entry('MISC/1', '2026-02-05', [
            [$this->books->account('asset_cash', 'Fixture bank'), '1000.000', '0'], [$this->books->account('equity', 'Fixture reserve'), '0', '1000.000'],
        ]);

        $result = $this->examine('owner_movements');

        self::assertSame(['equity_account_without_a_role' => 1], $this->conditions($result));
        self::assertNull($result->unjudged[0]['count'], 'About the check, and not a number of records.');
    }

    // ─── Loans and dividends ───

    #[Test]
    public function loans_interest_and_dividends_are_listed_and_totalled_month_by_month(): void
    {
        $bank = $this->books->account('asset_cash', 'Fixture bank');
        $loan = $this->books->account('liability_non_current', 'Fixture bank loan');
        $interest = $this->books->account('expense', 'Fixture interest');
        $dividends = $this->books->account('equity', 'Fixture dividends');
        $this->role($loan, AccountRoles::LOAN_RECEIVED);
        $this->role($interest, AccountRoles::LOAN_INTEREST);
        $this->role($dividends, AccountRoles::DIVIDENDS);

        $this->books->entry('MISC/1', '2026-02-05', [[$bank, '9000.000', '0'], [$loan, '0', '9000.000']]);
        $this->books->entry('MISC/2', '2026-03-05', [[$loan, '500.000', '0'], [$interest, '45.500', '0'], [$bank, '0', '545.500']]);
        $this->books->entry('MISC/3', '2026-03-20', [[$dividends, '700.000', '0'], [$bank, '0', '700.000']]);

        $result = $this->examine('loans_and_distributions');

        self::assertSame(
            ['loan_drawn' => 1, 'loan_repaid' => 1, 'interest_charged' => 1, 'distribution_debited' => 1],
            $this->conditions($result),
        );
        self::assertNull($result->amount, 'A loan, its repayment and a dividend have no sum.');
        self::assertSame([
            ['2026-02', '9000', null, null, null],
            ['2026-03', '-500', null, '45.5', '700'],
        ], self::plain($result->figures['table']['rows']), 'A month without interest has none on record, which is not nought.');
    }

    // ─── Deferred revenue ───

    #[Test]
    public function what_was_put_aside_and_released_is_shown_for_each_month_even_when_nothing_is_wrong(): void
    {
        $later = $this->deferral();
        $this->deferralEntry('DEF/0', '2025-12-10', $later, '600.000', put: true);
        $this->deferralEntry('DEF/1', '2026-02-05', $later, '300.000', put: true);
        $this->deferralEntry('DEF/2', '2026-02-28', $later, '100.000', put: false);
        $this->deferralEntry('DEF/3', '2026-04-30', $later, '100.000', put: false);

        $result = $this->examine('deferred_revenue', from: '2026-01-01', to: '2026-04-30');

        self::assertSame(CheckResult::CLEAN, $result->status);
        self::assertSame([
            ['2026-01', '0', '0', '600'],
            ['2026-02', '300', '100', '800'],
            ['2026-03', '0', '0', '800'],
            ['2026-04', '0', '100', '700'],
        ], self::plain($result->figures['table']['rows']));
    }

    #[Test]
    public function an_account_that_released_too_much_and_one_that_releases_nothing_are_two_findings(): void
    {
        $over = $this->deferral('Fixture deferred A', '230100');
        $still = $this->deferral('Fixture deferred B', '230200');
        $this->deferralEntry('DEF/1', '2026-02-05', $over, '100.000', put: true);
        $this->deferralEntry('DEF/2', '2026-05-05', $over, '120.000', put: false);
        $this->deferralEntry('DEF/3', '2026-01-05', $still, '900.000', put: true);

        $result = $this->examine('deferred_revenue');
        $rows = array_column($result->evidence, null, 'condition');

        // Wrong in May and still wrong in June: the balance is a position, and it is read each month.
        self::assertSame(['released_beyond_what_was_put_aside' => 2, 'nothing_released' => 1], $this->conditions($result));
        self::assertSame(['230100', '20.000000'], [$rows['released_beyond_what_was_put_aside']['reference'], $rows['released_beyond_what_was_put_aside']['amount']]);
        self::assertSame(['230200', '900.000000'], [$rows['nothing_released']['reference'], $rows['nothing_released']['amount']]);

        // Put aside in January and asked about in March: three months have not passed.
        self::assertSame(CheckResult::CLEAN, $this->examine('deferred_revenue', from: '2026-03-01', to: '2026-03-31')->status);
    }

    // ─── Fixed assets ───

    #[Test]
    public function an_asset_added_by_an_entry_is_found_and_one_bought_on_a_bill_is_not(): void
    {
        $machines = $this->books->account('asset_fixed', 'Fixture machines', '150000');
        $worn = $this->books->account('asset_fixed', 'Fixture accumulated depreciation', '159000');
        $this->role($worn, AccountRoles::ACCUMULATED_DEPRECIATION);
        $wear = $this->books->account('expense_depreciation', 'Fixture depreciation');

        $this->books->bill('BILL/2026/00001', '2026-02-05', ['untaxed' => '5000.000', 'account' => $machines]);
        $this->books->entry('DEP/1', '2026-02-28', [[$wear, '50.000', '0'], [$worn, '0', '50.000']]);
        $this->books->entry('DEP/2', '2026-03-31', [[$worn, '50.000', '0'], [$wear, '0', '50.000']]);
        self::assertSame(CheckResult::CLEAN, $this->examine('fixed_assets')->status, 'Taking depreciation back is not a purchase.');

        $this->books->entry('MISC/1', '2026-04-05', [[$machines, '800.000', '0'], [$this->books->account('asset_cash', 'Fixture bank'), '0', '800.000']]);

        $result = $this->examine('fixed_assets');
        self::assertSame(['added_without_a_bill' => 1], $this->conditions($result));
        self::assertSame(['MISC/1', '800.000000'], [$result->evidence[0]['reference'], $result->evidence[0]['amount']]);
        self::assertNotSame([], $result->unjudged, 'The register is not held, and that is said every time.');
    }

    #[Test]
    public function assets_nobody_depreciates_and_depreciation_of_nothing_are_found(): void
    {
        $machines = $this->books->account('asset_fixed', 'Fixture machines');
        $wear = $this->books->account('expense_depreciation', 'Fixture depreciation');
        $this->books->bill('BILL/2025/00001', '2025-05-05', ['untaxed' => '5000.000', 'account' => $machines]);

        $result = $this->examine('fixed_assets');
        self::assertSame(['carried_without_depreciation' => 1], $this->conditions($result));
        self::assertSame(['5000.000000', '2025-05-05'], array_column($result->evidence[0]['values'], 'value'));
        self::assertSame(CheckResult::CLEAN, $this->examine('fixed_assets', to: '2026-04-30')->status, 'Not yet carried for a year.');

        $sister = (new MirroredBooks($this->sister, 5000))->readEverything();
        $sister->entry('DEP/1', '2026-02-28', [[$sister->account('expense_depreciation', 'Sister depreciation'), '50.00', '0'], [$sister->account('liability_current', 'Sister accrual'), '0', '50.00']]);
        self::assertSame(['depreciation_without_an_asset' => 1], $this->conditions($this->examine('fixed_assets', [$this->sister])));
    }

    // ─── Stock ───

    #[Test]
    public function stock_is_compared_with_its_account_today_and_with_no_other_day(): void
    {
        $account = $this->books->account('asset_current', 'Fixture stock');
        $this->role($account, AccountRoles::STOCK_VALUATION);
        $this->stock('10', '400.000');
        $this->stock('5', '100.002');
        $this->stock('3', '90.000', 'customer');
        $this->books->entry('STK/1', '2026-05-05', [[$account, '500.000', '0'], [$this->books->account('liability_current', 'Fixture accrual'), '0', '500.000']]);

        self::assertSame(CheckResult::CLEAN, $this->examine('stock_against_books', to: '2026-07-31')->status, 'Two lines may each be a coin out.');

        $this->books->entry('STK/2', '2026-07-01', [[$account, '40.000', '0'], [$this->books->account('liability_current', 'Fixture accrual'), '0', '40.000']]);
        $result = $this->examine('stock_against_books', to: '2026-07-31');

        self::assertSame(1, $result->affected);
        self::assertSame(['500.002000', '540.000000', '-39.998000'], array_column($result->evidence[0]['values'], 'value'));

        $ended = $this->examine('stock_against_books', to: '2026-06-30');
        self::assertSame(CheckResult::OUTSIDE_COVERAGE, $ended->code, 'The count is of 15 July, and June has ended.');
    }

    /** What the priced lines come to is not the value of the stock, however close it looks. */
    #[Test]
    public function stock_with_an_unpriced_line_is_not_compared(): void
    {
        $account = $this->books->account('asset_current', 'Fixture stock');
        $this->role($account, AccountRoles::STOCK_VALUATION);
        $this->stock('10', '400.000');
        $this->stock('5', null);
        $this->books->entry('STK/1', '2026-05-05', [[$account, '400.000', '0'], [$this->books->account('liability_current', 'Fixture accrual'), '0', '400.000']]);

        $result = $this->examine('stock_against_books', to: '2026-07-31');

        self::assertSame([CheckResult::NOT_CHECKED, CheckResult::SOURCE_NOT_HELD], [$result->status, $result->code]);
        self::assertSame(['stock_lines' => 2, 'stock_lines_without_a_value' => 1], $result->figures);
    }

    /**
     * The rows of a table without its keys, each amount without its trailing noughts.
     *
     * @param  list<array<string, ?string>>  $rows
     * @return list<list<?string>>
     */
    private static function plain(array $rows): array
    {
        return array_map(static fn (array $row): array => array_map(
            static fn (?string $value): ?string => is_numeric($value) ? (string) BigDecimal::of($value)->strippedOfTrailingZeros() : $value,
            array_values($row),
        ), $rows);
    }

    private function role(object $account, string $role, ?Company $company = null): void
    {
        AccountRoles::assign($company ?? $this->home, $this->mirrored($account), $role);
    }

    private function mirrored(object $account): AccountingAccount
    {
        return AccountingAccount::query()->withoutGlobalScopes()->findOrFail($account->id);
    }

    private function deferral(string $name = 'Fixture deferred', string $code = '230000'): object
    {
        $account = $this->books->account('liability_current', $name, $code);
        $this->role($account, AccountRoles::DEFERRED_REVENUE);

        return $account;
    }

    /** Put aside from a customer's money, or released to income. */
    private function deferralEntry(string $name, string $date, object $account, string $amount, bool $put): void
    {
        $this->books->entry($name, $date, $put
            ? [[$this->books->account('asset_cash', 'Fixture bank'), $amount, '0'], [$account, '0', $amount]]
            : [[$account, $amount, '0'], [$this->books->account('income', 'Fixture sales'), '0', $amount]]);
    }

    private function stock(string $quantity, ?string $value, string $usage = 'internal'): void
    {
        DB::table('inventory_balances')->insert([
            'odoo_connection_id' => $this->home->odoo_connection_id,
            'odoo_id' => $this->books->odooId(),
            'company_id' => $this->home->id,
            'product_odoo_id' => 900001,
            'location_odoo_id' => 8,
            'location_usage' => $usage,
            'quantity' => $quantity,
            'value' => $value,
            'currency_code' => 'KWD',
            'synced_at' => now(),
        ]);
    }
}
