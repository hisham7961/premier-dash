<?php

declare(strict_types=1);

namespace Tests\Feature\Analytics;

use App\Domain\Access\CompanyContext;
use App\Domain\Analytics\Kpi\FinanceMetrics;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\DateRange;
use App\Models\AccountingEntry;
use App\Models\AccountingEntryLine;
use App\Models\Payment;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Intelligence\CollectionsDefinitionTest;
use Tests\Support\Ledger;
use Tests\TestCase;

/**
 * What makes a liquidity debit a collection.
 *
 * "Cash collected (books)" reads the ledger rather than the payment register, and the test it
 * used to apply was structural in the wrong direction: a liquidity debit counted unless every
 * other line of its move was also liquidity. That excludes a bank-to-cash transfer, which was
 * the defect it was written for, and admits everything else — so a bank loan drawdown and an
 * owner's capital injection, both of them money arriving in a bank account against a liability
 * or an equity credit, were reported as cash collected from customers. On the fixture below
 * the figure read 71,000.000 against a hand-derived 1,000.000.
 *
 * Two surfaces made that a misstatement rather than a loose label. `DailySummaryDetector`
 * pushes the figure to the owner's phone as "collected", with no definition and no information
 * icon beside it, and `MetricRegistry`'s `collections` — inbound customer payments, which is
 * the right figure — tells the reader that the dashboard "answers the same question from the
 * ledger". Of the four places the word is used, three mean money from customers; only the
 * published formula described the gross inflow. The figure was therefore corrected to the
 * three rather than the three relabelled to the figure: a liquidity debit is a collection when
 * its move settles a receivable.
 *
 * The companion property — that the two engines now agree over one body of facts — is pinned in
 * {@see CollectionsDefinitionTest}, whose title has always promised it.
 */
final class CollectionsBasisTest extends TestCase
{
    use RefreshDatabase;

    private int $connectionId;

    private int $companyId;

    private MetricContext $context;

    private FinanceMetrics $finance;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedPermissions();
        [$connection, $first] = $this->seedCompanies();
        $this->connectionId = $connection->id;
        $this->companyId = $first->id;

        $user = $this->userWithEverything([$this->companyId]);
        $this->actingAs($user);

        $this->context = MetricContext::from(
            app(CompanyContext::class)->resolve($user, [$this->companyId]),
            DateRange::of('2026-06-01', '2026-06-30'),
            'KWD',
        );

        $this->finance = app(FinanceMetrics::class);
    }

    /**
     * Financing is money arriving, and it is not money collected.
     *
     * A drawdown on the overdraft facility and a shareholder putting money in are both a bank
     * debit against a non-liquidity credit, which is all the old test asked for. An owner whose
     * collections card rises by the facility they drew on concludes their customers paid.
     */
    #[Test]
    public function a_loan_drawdown_and_a_capital_injection_are_not_cash_collected(): void
    {
        $date = CarbonImmutable::parse('2026-06-10');

        // A genuine customer receipt: bank debit against the receivable it settles.
        $this->entry($date, [
            ['bank', 'asset_cash', '1000', '0', 'bank'],
            ['recv', 'asset_receivable', '0', '1000', 'bank'],
        ]);

        // A bank loan drawdown: bank debit against a non-current liability.
        $this->entry($date, [
            ['bank', 'asset_cash', '50000', '0', 'bank'],
            ['loan', 'liability_non_current', '0', '50000', 'bank'],
        ]);

        // An owner's capital injection: bank debit against equity.
        $this->entry($date, [
            ['bank', 'asset_cash', '20000', '0', 'bank'],
            ['capital', 'equity', '0', '20000', 'bank'],
        ]);

        $collections = $this->finance->collections($this->context);

        self::assertSame('ok', $collections->state);
        self::assertSame('1000.000', $collections->money()->toResponseString());
    }

    /**
     * The shape Odoo posts when a receipt is routed through an outstanding-payments account.
     *
     * Bank → Outstanding Receipts → Bank: two legs, one of them `asset_current`, no customer
     * anywhere and no internal-transfer flag to read. The old test passed it because the
     * outstanding account is not liquidity; it reported 5,000.000 of cash collected on a move
     * in which nobody paid anything.
     */
    #[Test]
    public function a_receipt_routed_through_an_outstanding_account_is_not_a_collection(): void
    {
        $this->entry(CarbonImmutable::parse('2026-06-12'), [
            ['outstanding', 'asset_current', '0', '5000', 'bank'],
            ['bank', 'asset_cash', '5000', '0', 'bank'],
        ]);

        $collections = $this->finance->collections($this->context);

        self::assertSame('ok', $collections->state);
        self::assertSame('0.000', $collections->money()->toResponseString());
    }

    /**
     * The defect the old test was written for must stay closed.
     *
     * Both legs liquidity, nothing in or out. Counted once on the way and again on the way back.
     */
    #[Test]
    public function a_bank_to_cash_transfer_is_still_not_a_collection(): void
    {
        $this->entry(CarbonImmutable::parse('2026-06-12'), [
            ['cash', 'asset_cash', '7000', '0', 'cash'],
            ['bank', 'asset_cash', '0', '7000', 'bank'],
        ]);

        self::assertSame('0.000', $this->finance->collections($this->context)->money()->toResponseString());
    }

    /**
     * And the virtue the ledger basis exists for must survive the narrowing.
     *
     * The reason this figure is read from the ledger rather than from `payments` is that a
     * bookkeeper can enter a receipt straight into the bank journal without raising an
     * `account.payment` at all. No payment row is written here, and the receipt still counts —
     * so the fix cannot have been made by requiring a payment record, and the test cannot pass
     * by answering zero to everything.
     */
    #[Test]
    public function a_receipt_entered_straight_into_the_bank_journal_is_still_collected(): void
    {
        $date = CarbonImmutable::parse('2026-06-15');

        $this->entry($date, [
            ['bank', 'asset_cash', '2500', '0', 'bank'],
            ['recv', 'asset_receivable', '0', '2500', 'bank'],
        ]);

        // A cash receipt in the cash journal, for the same reason.
        $this->entry($date, [
            ['cash', 'asset_cash', '400', '0', 'cash'],
            ['recv', 'asset_receivable', '0', '400', 'cash'],
        ]);

        self::assertSame(0, Payment::withoutGlobalScopes()->count());
        self::assertSame('2900.000', $this->finance->collections($this->context)->money()->toResponseString());
    }

    /**
     * A customer paying by card, where the receipt also carries the processor's fee.
     *
     * One move, three lines: the bank is debited net, the fee is an expense debit and the
     * receivable is credited gross. The collection is the cash that arrived, and the move
     * settles a receivable, so the narrowing must not drop a move merely for having a third
     * line that is neither liquidity nor receivable.
     */
    #[Test]
    public function a_receipt_posted_net_of_a_bank_charge_is_still_collected(): void
    {
        $this->entry(CarbonImmutable::parse('2026-06-18'), [
            ['bank', 'asset_cash', '990', '0', 'bank'],
            ['fee', 'expense', '10', '0', 'bank'],
            ['recv', 'asset_receivable', '0', '1000', 'bank'],
        ]);

        self::assertSame('990.000', $this->finance->collections($this->context)->money()->toResponseString());
    }

    /**
     * @param  list<array{0: string, 1: string, 2: string, 3: string, 4?: string}>  $lines
     */
    private function entry(CarbonImmutable $date, array $lines): void
    {
        static $sequence = 9200;
        $sequence++;

        $entry = AccountingEntry::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => $sequence,
            'company_id' => $this->companyId,
            'name' => 'JE-'.$sequence,
            'date' => $date->toDateString(),
            'state' => 'posted',
            'move_type' => 'entry',
            'amount_total_signed' => '0',
            'currency_code' => 'KWD',
        ]);

        foreach ($lines as $index => [$label, $accountType, $debit, $credit]) {
            AccountingEntryLine::query()->create([
                'odoo_connection_id' => $this->connectionId,
                'odoo_id' => $sequence * 100 + $index,
                'company_id' => $this->companyId,
                'move_odoo_id' => $sequence,
                'accounting_entry_id' => $entry->id,
                'move_name' => $entry->name,
                'move_type' => 'entry',
                'move_state' => 'posted',
                'account_code' => strtoupper($label),
                'account_type' => $accountType,
                'internal_group' => match (true) {
                    str_starts_with($accountType, 'income') => 'income',
                    str_starts_with($accountType, 'expense') => 'expense',
                    str_starts_with($accountType, 'asset') => 'asset',
                    str_starts_with($accountType, 'liability') => 'liability',
                    default => 'equity',
                },
                'journal_type' => $lines[$index][4] ?? 'general',
                'date' => $date->toDateString(),
                'name' => $label,
                'debit' => $debit,
                'credit' => $credit,
                'balance' => Ledger::balance($debit, $credit),
                'currency_code' => 'KWD',
                'company_currency_code' => 'KWD',
                'amount_residual' => '0',
                'reconciled' => false,
            ]);
        }
    }
}
