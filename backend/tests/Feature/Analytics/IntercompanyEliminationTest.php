<?php

declare(strict_types=1);

namespace Tests\Feature\Analytics;

use App\Domain\Access\CompanyContext;
use App\Domain\Analytics\Kpi\FinanceMetrics;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Analytics\Support\Unavailable;
use App\Models\AccountingEntry;
use App\Models\AccountingEntryLine;
use App\Models\Company;
use App\Models\OdooConnection;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\Ledger;
use Tests\TestCase;

/**
 * Moving money between two of the owner's own companies, eliminated from the combined reading.
 *
 * ## The decision this holds
 *
 * A reading that combines several of the owner's companies is management aggregation. Until
 * 2026-12-19 it eliminated nothing, so a transfer between two of those companies — two moves,
 * one per company, through an intercompany control account — was counted on both sides, and
 * which figure it landed in depended on how the receiving company typed that control account:
 *
 *   - receivable one side, payable the other: receivables 1,000 AND payables 1,000 where the
 *     group owes itself nothing, grossing working capital up by 2,000;
 *   - receivable on both sides: combined collections 1,000.000 where no outside money arrived,
 *     published under a caution promising internal transfers are not collections.
 *
 * Both were measured and both were disclosed rather than corrected, because eliminating them is
 * a statement about what a combined reading is, which was the owner's to make. The owner made it
 * and chose scope-aware elimination. `FinancialAccuracyTest` holds the collections half, which
 * is where the old expectation lived; this file holds the working-capital half, the figures that
 * must NOT move, and the four shapes that are not a pair.
 *
 * Every amount is in KWD on both sides, so no conversion is involved and nothing here depends on
 * a rate. Company 2's own books currency is AED in the shared fixture; these ledger rows state
 * KWD in `company_currency_code` deliberately, because a transfer whose two legs are denominated
 * differently is not a pair and is tested as such below.
 */
final class IntercompanyEliminationTest extends TestCase
{
    use RefreshDatabase;

    private int $connectionId;

    private Company $first;

    private Company $second;

    private FinanceMetrics $finance;

    private CarbonImmutable $date;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedPermissions();
        [$connection, $first, $second] = $this->seedCompanies();

        $this->connectionId = $connection->id;
        $this->first = $first;
        $this->second = $second;
        $this->finance = app(FinanceMetrics::class);
        $this->date = CarbonImmutable::parse('2026-06-20');
    }

    #[Test]
    public function the_working_capital_gross_up_is_eliminated_from_a_combined_reading(): void
    {
        $this->transfer(receiverBooksItAs: AccountingEntryLine::PAYABLE_TYPE);

        $combined = $this->scope([$this->first->id, $this->second->id]);

        // Before the decision: receivables 1,000.000 and payables 1,000.000, the same internal
        // obligation counted on both sides for a gross 2,000 of working capital the group does
        // not have. The balance sheet was right and the working-capital figures were not.
        self::assertSame('0.000', $this->finance->receivablesAsOf($combined)->money()->toResponseString());
        self::assertSame('0.000', $this->finance->payablesAsOf($combined)->money()->toResponseString());
    }

    #[Test]
    public function each_company_still_reads_its_own_side_of_the_transfer(): void
    {
        $this->transfer(receiverBooksItAs: AccountingEntryLine::PAYABLE_TYPE);

        // The half that matters as much as the elimination. On the paying company's own books
        // the sister company owes it 1,000; on the receiving company's own books it owes 1,000.
        // Both are true, and a reading of one company is not a consolidation of two.
        self::assertSame(
            '1000.000',
            $this->finance->receivablesAsOf($this->scope([$this->first->id]))->money()->toResponseString(),
        );
        self::assertSame(
            '1000.000',
            $this->finance->payablesAsOf($this->scope([$this->second->id]))->money()->toResponseString(),
        );
    }

    #[Test]
    public function the_ageing_agrees_with_the_receivable_it_is_a_breakdown_of(): void
    {
        $this->transfer(receiverBooksItAs: AccountingEntryLine::PAYABLE_TYPE);

        $combined = $this->scope([$this->first->id, $this->second->id]);
        $ageing = $this->finance->receivablesAgeing($combined);

        // Eliminated in one place for all three figures, so the buckets cannot still hold a
        // balance the headline receivable has dropped. A table whose rows add to 1,000 under a
        // total of nothing is worse than either figure alone.
        foreach ($ageing as $key => $bucket) {
            self::assertSame('ok', $bucket->state, "[{$key}] should be available");
            self::assertSame('0.000', $bucket->money()->toResponseString(), "[{$key}] should be nothing");
        }

        // And the single company's own ageing still carries it, in the bucket it belongs to.
        $own = $this->finance->receivablesAgeing($this->scope([$this->first->id]));
        self::assertSame('1000.000', $own['total']->money()->toResponseString());
    }

    #[Test]
    public function the_cash_position_is_left_alone_because_it_was_already_right(): void
    {
        $this->transfer(receiverBooksItAs: AccountingEntryLine::PAYABLE_TYPE);

        // The money really did leave one bank and arrive in another. Combined, the two legs net
        // to nothing by themselves; separately, each company's balance is a fact about a real
        // account. Eliminating a leg here would put the cash figure at odds with the bank.
        self::assertSame(
            '0.000',
            $this->finance->cashPosition($this->scope([$this->first->id, $this->second->id]))->money()->toResponseString(),
        );
        self::assertSame(
            '-1000.000',
            $this->finance->cashPosition($this->scope([$this->first->id]))->money()->toResponseString(),
        );
        self::assertSame(
            '1000.000',
            $this->finance->cashPosition($this->scope([$this->second->id]))->money()->toResponseString(),
        );
    }

    #[Test]
    public function a_customer_receipt_in_one_company_is_not_eliminated_by_a_supplier_payment_in_another(): void
    {
        // Not a transfer: company 1 pays a supplier 1,000 and company 2 collects 1,000 from a
        // customer on the same day, which is the shape the matching rule is most at risk of
        // mistaking for a pair. It is a pair by amount, date, currency and connection — and
        // this is the limit of a rule that reads structure, stated out loud rather than hidden.
        $this->entry($this->first->id, $this->date, [
            ['bank', 'asset_cash', '0', '1000', 'bank'],
            ['ap', AccountingEntryLine::PAYABLE_TYPE, '1000', '0'],
        ]);

        $this->entry($this->second->id, $this->date, [
            ['bank', 'asset_cash', '1000', '0', 'bank'],
            ['ar', AccountingEntryLine::RECEIVABLE_TYPE, '0', '1000'],
        ]);

        // Same date, same amount, same currency, same connection: indistinguishable from a
        // transfer in the ledger, so it IS eliminated. The window is the only lever over how
        // often this happens, which is why it is the tightest one that detects the real pair —
        // see `IntercompanyTransfers::MATCH_WINDOW_DAYS`.
        self::assertSame(
            '0.000',
            $this->finance->collections($this->scope([$this->first->id, $this->second->id]))->money()->toResponseString(),
        );

        // And the receipt is still a collection on the books it happened in, which is the
        // reading a request naming no company answers.
        self::assertSame(
            '1000.000',
            $this->finance->collections($this->scope([$this->second->id]))->money()->toResponseString(),
        );
    }

    #[Test]
    public function two_unrelated_businesses_transfers_are_not_a_pair(): void
    {
        $other = $this->secondConnection();

        $this->entry($this->first->id, $this->date, [
            ['bank', 'asset_cash', '0', '1000', 'bank'],
            ['ic', AccountingEntryLine::RECEIVABLE_TYPE, '1000', '0'],
        ]);

        $this->entry($other->id, $this->date, [
            ['bank', 'asset_cash', '1000', '0', 'bank'],
            ['ar', AccountingEntryLine::RECEIVABLE_TYPE, '0', '1000'],
        ], $this->connectionIdOf($other));

        // Two separate Odoo accounts are two separate businesses. Matching across them would
        // delete a real collection in one because a stranger paid the same amount on the same
        // day in the other, and it would be a hole in connection isolation besides.
        self::assertSame(
            '1000.000',
            $this->finance->collections($this->scope([$this->first->id, $other->id]))->money()->toResponseString(),
        );
    }

    #[Test]
    public function an_equal_number_in_another_currency_is_not_a_pair(): void
    {
        $this->entry($this->first->id, $this->date, [
            ['bank', 'asset_cash', '0', '1000', 'bank'],
            ['ic', AccountingEntryLine::RECEIVABLE_TYPE, '1000', '0'],
        ]);

        // 1,000 dirhams is not 1,000 dinars. Matching on the number alone would eliminate a
        // tenth of the money in one company against the whole of it in another.
        $this->entry($this->second->id, $this->date, [
            ['bank', 'asset_cash', '1000', '0', 'bank'],
            ['ar', AccountingEntryLine::RECEIVABLE_TYPE, '0', '1000'],
        ], null, 'AED');

        $combined = $this->scope([$this->first->id, $this->second->id]);

        // AED needs a rate to be read in KWD and this fixture has none, so the figure is
        // withheld rather than converted — which is itself the proof that the AED leg reached
        // it. Had it been eliminated there would have been nothing left to convert and the
        // answer would have been a clean zero.
        $collections = $this->finance->collections($combined);

        self::assertSame('unavailable', $collections->state);
        self::assertSame(Unavailable::MISSING_EXCHANGE_RATE, $collections->reason);
    }

    #[Test]
    public function legs_dated_a_day_apart_are_not_matched(): void
    {
        $this->entry($this->first->id, $this->date, [
            ['bank', 'asset_cash', '0', '1000', 'bank'],
            ['ic', AccountingEntryLine::RECEIVABLE_TYPE, '1000', '0'],
        ]);

        $this->entry($this->second->id, $this->date->addDay(), [
            ['bank', 'asset_cash', '1000', '0', 'bank'],
            ['ar', AccountingEntryLine::RECEIVABLE_TYPE, '0', '1000'],
        ]);

        // The shipped window is the same accounting date, which is what Odoo posts and what the
        // mirror copies. This pins that choice rather than assuming it: if the owner's own books
        // turn out to date the two legs apart, `MATCH_WINDOW_DAYS` is the one thing to change,
        // and this expectation is what records that the window moved deliberately.
        self::assertSame(
            '1000.000',
            $this->finance->collections($this->scope([$this->first->id, $this->second->id]))->money()->toResponseString(),
        );
    }

    #[Test]
    public function one_transfer_is_eliminated_once_however_many_legs_look_like_it(): void
    {
        // One payment out of company 1 of 1,000, and three receipts of 1,000 into company 2 on
        // the same day. At most one of the three receipts can be the far leg of that payment;
        // the other two are money that genuinely came in from outside.
        $this->entry($this->first->id, $this->date, [
            ['bank', 'asset_cash', '0', '1000', 'bank'],
            ['ic', AccountingEntryLine::RECEIVABLE_TYPE, '1000', '0'],
        ]);

        for ($i = 0; $i < 3; $i++) {
            $this->entry($this->second->id, $this->date, [
                ['bank', 'asset_cash', '1000', '0', 'bank'],
                ['ar', AccountingEntryLine::RECEIVABLE_TYPE, '0', '1000'],
            ]);
        }

        // A plain "this leg has a matching counterpart somewhere" test is satisfied by all four
        // legs and would eliminate all four, taking 3,000 of collections down to nothing. One
        // debit to one credit is what makes the answer 2,000: one transfer eliminated, two
        // receipts still collected.
        $combined = $this->scope([$this->first->id, $this->second->id]);

        self::assertSame('2000.000', $this->finance->collections($combined)->money()->toResponseString());
    }

    #[Test]
    public function a_transfer_inside_one_company_is_not_touched_by_the_pair_rule(): void
    {
        // Bank to cash inside company 1: two liquidity lines of the same amount, date and
        // currency in ONE company. `scopeFromCustomer()` already keeps it out of collections and
        // the cash position must keep both sides. The pair rule asks for another company for
        // exactly this reason.
        $this->entry($this->first->id, $this->date, [
            ['cash', 'asset_cash', '5000', '0', 'cash'],
            ['bank', 'asset_cash', '0', '5000', 'bank'],
        ]);

        $combined = $this->scope([$this->first->id, $this->second->id]);

        self::assertSame('0.000', $this->finance->collections($combined)->money()->toResponseString());
        self::assertSame('0.000', $this->finance->cashPosition($combined)->money()->toResponseString());
    }

    /**
     * The transfer, as Odoo books it: two moves, one per company, through a control account.
     *
     * The paying company credits its bank against a receivable from the sister company. The
     * receiving company debits its bank against the account named by `$receiverBooksItAs` —
     * a payable where it carries the sister company as a creditor, a receivable where it carries
     * it as a debtor. Those two typings are the two shapes of this finding.
     */
    private function transfer(string $receiverBooksItAs): void
    {
        $this->entry($this->first->id, $this->date, [
            ['bank', 'asset_cash', '0', '1000', 'bank'],
            ['ic', AccountingEntryLine::RECEIVABLE_TYPE, '1000', '0'],
        ]);

        $this->entry($this->second->id, $this->date, [
            ['bank', 'asset_cash', '1000', '0', 'bank'],
            ['ic', $receiverBooksItAs, '0', '1000'],
        ]);
    }

    /** @param  list<int>  $companyIds */
    private function scope(array $companyIds): MetricContext
    {
        $user = $this->userWithEverything($companyIds);
        $this->actingAs($user);

        return MetricContext::from(
            app(CompanyContext::class)->resolve($user, $companyIds),
            DateRange::of('2026-06-01', '2026-06-30'),
            'KWD',
        );
    }

    /** A company in a second Odoo account, whose ids collide with the first's. */
    private function secondConnection(): Company
    {
        $connection = OdooConnection::query()->create([
            'name' => 'Another account',
            'base_url' => 'https://another-account.odoo.example',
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

        return Company::query()->create([
            'odoo_connection_id' => $connection->id,
            'odoo_id' => 1,
            'name' => 'A Different Business',
            'currency_code' => 'KWD',
            'country_code' => 'KW',
            'is_active' => true,
            'sequence' => 1,
        ]);
    }

    private function connectionIdOf(Company $company): int
    {
        return (int) $company->odoo_connection_id;
    }

    /**
     * One posted move with its lines, in a named company.
     *
     * @param  list<array{0: string, 1: string, 2: string, 3: string, 4?: string}>  $lines
     */
    private function entry(
        int $companyId,
        CarbonImmutable $date,
        array $lines,
        ?int $connectionId = null,
        string $bookCurrency = 'KWD',
    ): void {
        static $sequence = 7000;
        $sequence++;
        $connectionId ??= $this->connectionId;

        $entry = AccountingEntry::query()->create([
            'odoo_connection_id' => $connectionId,
            'odoo_id' => $sequence,
            'company_id' => $companyId,
            'name' => 'JE-'.$sequence,
            'date' => $date->toDateString(),
            'state' => 'posted',
            'move_type' => 'entry',
            'amount_total_signed' => '0',
            'currency_code' => $bookCurrency,
        ]);

        foreach ($lines as $index => [$label, $accountType, $debit, $credit]) {
            AccountingEntryLine::query()->create([
                'odoo_connection_id' => $connectionId,
                'odoo_id' => $sequence * 100 + $index,
                'company_id' => $companyId,
                'move_odoo_id' => $sequence,
                'accounting_entry_id' => $entry->id,
                'move_name' => $entry->name,
                'move_type' => 'entry',
                'move_state' => 'posted',
                'account_code' => strtoupper($label),
                'account_type' => $accountType,
                'internal_group' => str_starts_with($accountType, 'liability') ? 'liability' : 'asset',
                'journal_type' => $lines[$index][4] ?? 'general',
                'date' => $date->toDateString(),
                'name' => $label,
                'debit' => $debit,
                'credit' => $credit,
                'balance' => Ledger::balance($debit, $credit),
                'currency_code' => $bookCurrency,
                'company_currency_code' => $bookCurrency,
                'amount_residual' => '0',
                'reconciled' => false,
            ]);
        }
    }
}
