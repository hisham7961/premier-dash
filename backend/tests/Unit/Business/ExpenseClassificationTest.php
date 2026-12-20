<?php

declare(strict_types=1);

namespace Tests\Unit\Business;

use App\Domain\Business\ExpenseCategory;
use App\Domain\Business\ExpenseClassification;
use App\Models\AccountingAccount;
use App\Models\AccountingEntryLine;
use App\Models\Company;
use App\Models\ExpenseAccountCategory;
use App\Models\OdooConnection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * The mapping itself: what it discovers, what it refuses, and what it leaves alone.
 *
 * Odoo gives an account type of its own to cost of revenue and to depreciation, and calls
 * everything else in the expense group `expense`. Payroll, rent and marketing are therefore
 * decisions about a particular company's chart, not facts in the mirror — which is why V3 §26 asks
 * for "customizable mappings based on actual chart of accounts" and forbids hardcoded account
 * numbers.
 *
 * Two properties carry the weight. Discovery must never overwrite an administrator's own choice,
 * because a sync runs on a schedule and the administrator does not. And `assign()` must refuse an
 * account belonging to another company, because a company id and an account id arriving in one
 * request body, joined by nothing, is how one company comes to classify another's chart.
 */
final class ExpenseClassificationTest extends TestCase
{
    use RefreshDatabase;

    private OdooConnection $connection;

    private Company $first;

    private Company $second;

    protected function setUp(): void
    {
        parent::setUp();

        [$connection, $first, $second] = $this->seedCompanies();

        $this->connection = $connection;
        $this->first = $first;
        $this->second = $second;
    }

    // ── Discovery ───────────────────────────────────────────────────────────────────────

    #[Test]
    public function discovery_classifies_only_the_account_types_odoo_identifies_for_itself(): void
    {
        $cogs = $this->account($this->first, '5000', 'expense_direct_cost');
        $depreciation = $this->account($this->first, '6900', 'expense_depreciation');
        $rent = $this->account($this->first, '6100', 'expense');

        $result = ExpenseClassification::discover($this->first);

        self::assertSame(['added' => 2, 'corrected' => 0, 'left_alone' => 0], $result);

        $map = ExpenseClassification::forCompany($this->first);

        self::assertSame(ExpenseCategory::DIRECT_COSTS, $map[$cogs->id]['category']);
        self::assertSame(ExpenseCategory::DEPRECIATION, $map[$depreciation->id]['category']);

        // Rent is `expense` in the ledger and cannot be told from salaries or marketing by
        // anything Odoo recorded. It is reported as `other`, and `unclassified` says that the
        // `other` beside it is a default rather than a decision.
        self::assertSame(ExpenseCategory::OTHER, $map[$rent->id]['category']);
        self::assertSame('unclassified', $map[$rent->id]['source']);
    }

    #[Test]
    public function discovery_run_twice_changes_nothing_the_second_time(): void
    {
        $this->account($this->first, '5000', 'expense_direct_cost');

        self::assertSame(1, ExpenseClassification::discover($this->first)['added']);
        self::assertSame(
            ['added' => 0, 'corrected' => 0, 'left_alone' => 0],
            ExpenseClassification::discover($this->first),
        );
    }

    #[Test]
    public function discovery_never_overwrites_an_administrators_own_classification(): void
    {
        // The case this exists for: an administrator decides that a cost-of-revenue account in
        // their chart is really logistics, and a sync runs that night.
        $account = $this->account($this->first, '5000', 'expense_direct_cost');
        ExpenseClassification::assign($this->first, $account, ExpenseCategory::LOGISTICS);

        $result = ExpenseClassification::discover($this->first);

        self::assertSame(['added' => 0, 'corrected' => 0, 'left_alone' => 1], $result);
        self::assertSame(
            ExpenseCategory::LOGISTICS,
            ExpenseClassification::forCompany($this->first)[$account->id]['category'],
        );
    }

    #[Test]
    public function discovery_corrects_its_own_row_when_the_account_type_changed_upstream(): void
    {
        $account = $this->account($this->first, '5000', 'expense_direct_cost');
        ExpenseClassification::discover($this->first);

        $account->forceFill(['account_type' => 'expense_depreciation'])->save();

        self::assertSame(
            ['added' => 0, 'corrected' => 1, 'left_alone' => 0],
            ExpenseClassification::discover($this->first),
        );
        self::assertSame(
            ExpenseCategory::DEPRECIATION,
            ExpenseClassification::forCompany($this->first)[$account->id]['category'],
        );
    }

    #[Test]
    public function discovery_for_one_company_does_not_touch_another(): void
    {
        $mine = $this->account($this->first, '5000', 'expense_direct_cost');
        $theirs = $this->account($this->second, '5000', 'expense_direct_cost');

        ExpenseClassification::discover($this->first);

        self::assertSame(1, ExpenseAccountCategory::query()->withoutGlobalScopes()->count());
        self::assertSame(
            ExpenseCategory::DIRECT_COSTS,
            ExpenseClassification::forCompany($this->first)[$mine->id]['category'],
        );
        self::assertSame('unclassified', ExpenseClassification::forCompany($this->second)[$theirs->id]['source']);
    }

    // ── Assignment ──────────────────────────────────────────────────────────────────────

    #[Test]
    public function assigning_records_the_category_as_a_manual_decision(): void
    {
        $account = $this->account($this->first, '6100', 'expense');

        $row = ExpenseClassification::assign($this->first, $account, ExpenseCategory::RENT, note: 'Shop lease');

        self::assertSame(ExpenseCategory::RENT, $row->category);
        self::assertSame('manual', $row->source);
        self::assertSame('Shop lease', $row->note);
    }

    #[Test]
    public function assigning_twice_replaces_the_category_rather_than_adding_a_second_row(): void
    {
        $account = $this->account($this->first, '6100', 'expense');

        ExpenseClassification::assign($this->first, $account, ExpenseCategory::RENT);
        ExpenseClassification::assign($this->first, $account, ExpenseCategory::ADMINISTRATIVE);

        self::assertSame(1, ExpenseAccountCategory::query()->withoutGlobalScopes()->count());
        self::assertSame(
            ExpenseCategory::ADMINISTRATIVE,
            ExpenseClassification::forCompany($this->first)[$account->id]['category'],
        );
    }

    #[Test]
    public function a_company_cannot_classify_another_companys_account(): void
    {
        $theirs = $this->account($this->second, '6100', 'expense');

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('another company');

        ExpenseClassification::assign($this->first, $theirs, ExpenseCategory::PAYROLL);
    }

    #[Test]
    public function an_account_from_another_odoo_connection_is_refused_as_well(): void
    {
        // A second connection can mirror a chart with the same codes and even the same Odoo ids.
        // The company predicate alone would already refuse this one; the connection predicate is
        // here because the pair is what identifies a mirrored record anywhere else in this
        // application, and a check that matches the rest is a check nobody later removes as
        // redundant.
        $other = OdooConnection::query()->create([
            'name' => 'Second connection',
            'base_url' => 'https://second.odoo.com',
            'provider' => 'mock',
            'is_active' => true,
            'timeout_seconds' => 30,
            'max_concurrency' => 2,
            'max_retries' => 1,
            'page_size' => 100,
            'circuit_state' => 'closed',
            'consecutive_failures' => 0,
            'health_state' => 'unknown',
        ]);

        $elsewhere = Company::query()->create([
            'odoo_connection_id' => $other->id,
            'odoo_id' => 1,
            'name' => 'First Company',
            'currency_code' => 'KWD',
            'country_code' => 'KW',
            'is_active' => true,
            'sequence' => 1,
        ]);

        $account = $this->account($elsewhere, '6100', 'expense');

        $this->expectException(\InvalidArgumentException::class);

        ExpenseClassification::assign($this->first, $account, ExpenseCategory::PAYROLL);
    }

    #[Test]
    public function a_category_that_is_not_in_the_catalogue_is_refused(): void
    {
        $account = $this->account($this->first, '6100', 'expense');

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('is not an expense category');

        ExpenseClassification::assign($this->first, $account, 'bonuses');
    }

    // ── Narrowing a query ───────────────────────────────────────────────────────────────

    #[Test]
    public function narrowing_by_no_categories_leaves_the_query_untouched(): void
    {
        $query = AccountingEntryLine::query()->withoutGlobalScopes();
        $before = $query->toSql();

        self::assertSame($before, ExpenseClassification::constrain($query, 'accounting_entry_lines', [])->toSql());
    }

    #[Test]
    public function narrowing_by_an_unknown_category_is_refused_rather_than_ignored(): void
    {
        // Silently ignoring it is the dangerous spelling: `constrain(..., ['payrol'], negate: true)`
        // would then withhold nothing and look like it had worked.
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Not an expense category');

        ExpenseClassification::constrain(
            AccountingEntryLine::query()->withoutGlobalScopes(),
            'accounting_entry_lines',
            ['payrol'],
        );
    }

    #[Test]
    public function narrowing_follows_an_account_a_chart_shares_between_companies(): void
    {
        // `AccountMapper` resolves Odoo 19's multi-company `company_ids` down to "the first entry
        // we can resolve", so a shared chart is mirrored as ONE account row owned by whichever
        // company the sync resolved first, with the siblings' journal lines pointing at that same
        // row. Only the owner can classify it — `assign()` sees to that — and a narrowing that
        // also matched the company would therefore withhold the owner's salaries and disclose the
        // sibling's identical ones, by an accident of sync order.
        $shared = $this->account($this->first, '6300', 'expense');
        ExpenseClassification::assign($this->first, $shared, ExpenseCategory::PAYROLL);

        $this->line($shared, 1);
        $this->line($shared, 2, company: $this->second);

        $kept = ExpenseClassification::constrain(
            AccountingEntryLine::query()->withoutGlobalScopes(),
            'accounting_entry_lines',
            [ExpenseCategory::PAYROLL],
            negate: true,
        )->count();

        self::assertSame(0, $kept, 'a sibling company\'s postings on a shared payroll account were not withheld');
    }

    #[Test]
    public function narrowing_joins_on_the_account_and_not_on_the_company(): void
    {
        $sql = ExpenseClassification::constrain(
            AccountingEntryLine::query()->withoutGlobalScopes(),
            'accounting_entry_lines',
            [ExpenseCategory::PAYROLL],
        )->toSql();

        self::assertStringContainsString('"classification"."accounting_account_id"', $sql);
        self::assertStringNotContainsString('"classification"."company_id"', $sql);
    }

    #[Test]
    public function negating_excludes_the_classified_lines_and_keeps_the_unclassified_ones(): void
    {
        $payroll = $this->account($this->first, '6200', 'expense');
        $rent = $this->account($this->first, '6100', 'expense');
        ExpenseClassification::assign($this->first, $payroll, ExpenseCategory::PAYROLL);

        $this->line($payroll, 1);
        $this->line($rent, 2);

        $kept = ExpenseClassification::constrain(
            AccountingEntryLine::query()->withoutGlobalScopes(),
            'accounting_entry_lines',
            [ExpenseCategory::PAYROLL],
            negate: true,
        )->pluck('accounting_account_id')->all();

        // The unclassified line stays. This is deliberately the opposite of what a `whereNotIn`
        // over a fetched id list would do with a null, and the opposite of the §18 figure
        // decision: there the three-valued behaviour defines a number and has to match the
        // dashboard's; here it decides what a reader may see, and an account nobody has
        // classified as payroll is not payroll.
        self::assertSame([$rent->id], $kept);
    }

    // ── Helpers ─────────────────────────────────────────────────────────────────────────

    private function account(Company $company, string $code, string $accountType): AccountingAccount
    {
        return AccountingAccount::query()->withoutGlobalScopes()->create([
            'odoo_connection_id' => $company->odoo_connection_id,
            'odoo_id' => crc32($company->id.'-'.$code),
            'company_id' => $company->id,
            'code' => $code,
            'name' => 'Account '.$code,
            'account_type' => $accountType,
            'internal_group' => 'expense',
            'reconcile' => false,
            'deprecated' => false,
            'synced_at' => now(),
        ]);
    }

    private function line(AccountingAccount $account, int $odooId, ?Company $company = null): AccountingEntryLine
    {
        return AccountingEntryLine::query()->create([
            'odoo_connection_id' => $account->odoo_connection_id,
            'odoo_id' => $odooId,
            // Not always the account's own company: a chart Odoo shares between companies is
            // mirrored as one account row, and the siblings post against it.
            'company_id' => $company?->id ?? $account->company_id,
            'move_odoo_id' => 9000 + $odooId,
            'move_name' => 'JE/'.$odooId,
            'move_type' => 'entry',
            'move_state' => 'posted',
            'accounting_account_id' => $account->id,
            'account_code' => $account->code,
            'account_type' => $account->account_type,
            'internal_group' => 'expense',
            'journal_type' => 'purchase',
            'date' => '2026-06-10',
            'name' => 'Line '.$odooId,
            'debit' => '100',
            'credit' => '0',
            'balance' => '100.000',
            'currency_code' => 'KWD',
            'company_currency_code' => 'KWD',
            'amount_residual' => '0',
            'reconciled' => false,
            'synced_at' => now(),
        ]);
    }
}
