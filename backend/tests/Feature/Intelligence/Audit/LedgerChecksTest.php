<?php

declare(strict_types=1);

namespace Tests\Feature\Intelligence\Audit;

use App\Domain\Access\Permissions;
use App\Domain\Business\ExpenseCategory;
use App\Domain\Business\ExpenseClassification;
use App\Domain\Intelligence\Audit\BooksAudit;
use App\Domain\Intelligence\Audit\CheckResult;
use App\Models\AccountingAccount;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\MirroredBooks;

/** Payments, the bank, revenue against invoices, and entries that do not look like the rest. */
final class LedgerChecksTest extends AuditTestCase
{
    // ─── Payments ───

    #[Test]
    public function a_matched_payment_is_clean_and_one_matched_to_nothing_is_found(): void
    {
        $party = $this->books->partner('Fixture Party A');
        $invoice = $this->books->invoice('INV/2026/00001', '2026-03-01', ['partner' => $party, 'untaxed' => '250.000']);
        $matched = $this->books->payment('PAY/1', '2026-03-05', '250.000', ['partner' => $party, 'memo' => 'INV/2026/00001']);
        $this->books->match($this->books->openLine($invoice), $matched->receivable_line, '250.000', '2026-03-05');
        self::assertSame(CheckResult::CLEAN, $this->examine('unmatched_payments')->status);

        $this->books->payment('PAY/2', '2026-04-05', '90.500', ['partner' => $party, 'memo' => 'deposit']);
        $this->books->payment('PAY/3', '2026-04-06', '40.000', ['partner' => $party, 'payment_type' => 'outbound']);

        $result = $this->examine('unmatched_payments');
        $rows = array_column($result->evidence, null, 'condition');

        self::assertSame(['unmatched_without_reference' => 1, 'unmatched' => 1], $this->conditions($result));
        self::assertSame(['PAY/2', '2026-04-05', '90.500000', 'KWD'], [
            $rows['unmatched']['reference'], $rows['unmatched']['date'], $rows['unmatched']['amount'], $rows['unmatched']['currency'],
        ]);
        self::assertSame(['Paid out', 'مدفوعة'], [
            $rows['unmatched_without_reference']['values'][0]['value'], $rows['unmatched_without_reference']['values'][0]['value_ar'],
        ]);
    }

    /** Matched in part, or recorded this week: open, and not without anything behind it. */
    #[Test]
    public function a_payment_that_is_only_still_open_is_counted_and_not_reported(): void
    {
        $party = $this->books->partner('Fixture Party A');
        $invoice = $this->books->invoice('INV/2026/00001', '2026-03-01', ['partner' => $party, 'untaxed' => '100.000']);
        $larger = $this->books->payment('PAY/1', '2026-03-05', '250.000', ['partner' => $party]);
        $this->books->match($this->books->openLine($invoice), $larger->receivable_line, '100.000', '2026-03-05');
        $this->books->payment('PAY/2', '2026-07-14', '90.000', ['partner' => $party]);
        $this->books->payment('PAY/3', '2026-03-09', '70.000', ['partner' => $party, 'move_odoo_id' => null]);
        $this->books->payment('PAY/4', '2026-03-09', '70.000', ['partner' => $party, 'is_internal_transfer' => true]);

        $result = $this->examine('unmatched_payments', to: '2026-07-31');

        self::assertSame(CheckResult::CLEAN, $result->status);
        self::assertSame(3, $result->examined, 'A transfer between the company\'s own accounts is not a payment to anybody.');
        self::assertSame([1, 1, 1], array_column($result->unjudged, 'count'));
    }

    #[Test]
    public function a_payment_to_nobody_is_found_whether_or_not_it_is_matched(): void
    {
        $this->books->payment('PAY/1', '2026-03-05', '250.000', ['is_reconciled' => true]);

        self::assertSame(['no_party' => 1], $this->conditions($this->examine('unmatched_payments')));
    }

    /** The other account matched its own line 1,005, and this one has a line 1,005 of its own. */
    #[Test]
    public function a_match_recorded_in_another_odoo_account_settles_nothing_here(): void
    {
        $other = (new MirroredBooks($this->other))->readEverything();
        $party = $this->books->partner('Fixture Party A');
        $payment = $this->books->payment('PAY/1', '2026-03-05', '250.000', ['partner' => $party]);
        $other->match(1, $payment->receivable_line, '250.000', '2026-03-05');

        self::assertSame(['PAY/1'], $this->references($this->examine('unmatched_payments')));
    }

    #[Test]
    public function an_unmatched_payment_is_not_claimed_while_the_matching_is_still_being_read(): void
    {
        $this->books->payment('PAY/1', '2026-03-05', '250.000', ['partner' => $this->books->partner('Fixture Party A')]);
        DB::table('sync_checkpoints')->where('step_key', 'reconciliations')->update(['backfill_complete' => false]);
        self::assertSame(CheckResult::OUTSIDE_COVERAGE, $this->examine('unmatched_payments')->code);

        DB::table('sync_checkpoints')->where('step_key', 'reconciliations')->update(['last_success_at' => null]);
        self::assertSame(CheckResult::NEVER_SYNCHRONISED, $this->examine('unmatched_payments')->code);
    }

    // ─── The bank ───

    #[Test]
    public function an_item_left_open_on_a_clearing_account_is_found_once_it_is_old_enough(): void
    {
        $clearing = $this->clearingAccount();
        $bank = $this->books->account('asset_cash', 'Fixture bank');
        $post = fn (string $name, string $date, string $residual): object => $this->books->entry($name, $date, [
            [$clearing, '100.000', '0', ['amount_residual' => $residual]], [$bank, '0', '100.000'],
        ], ['journal' => 'bank']);

        $post('BNK/1', '2026-03-01', '0');
        self::assertSame(CheckResult::CLEAN, $this->examine('unreconciled_items')->status);

        $post('BNK/2', '2026-03-02', '100.000');
        $post('BNK/3', '2026-03-03', '25.000');
        $post('BNK/4', '2026-07-10', '100.000');

        $result = $this->examine('unreconciled_items', to: '2026-07-31');

        self::assertSame(['nothing_matched' => 1, 'matched_with_a_remainder' => 1], $this->conditions($result));
        self::assertSame(['BNK/2', 'BNK/3'], $this->references($result));
        self::assertSame('25.000000', $result->evidence[1]['amount']);
        self::assertSame(1, $result->unjudged[0]['count'], 'Five days old, and the bank may only not have confirmed it.');
    }

    #[Test]
    public function a_period_with_nothing_on_a_clearing_account_is_not_called_reconciled(): void
    {
        $this->books->payment('PAY/1', '2026-03-05', '250.000');

        self::assertSame(CheckResult::NOTHING_TO_EXAMINE, $this->examine('unreconciled_items')->code);
    }

    /** With books that agree with themselves in every way, the bank is still not compared. */
    #[Test]
    public function the_bank_side_is_never_called_clean_because_no_statement_is_held(): void
    {
        $this->books->payment('PAY/1', '2026-03-05', '250.000', ['is_reconciled' => true]);

        $result = $this->examine('bank_statement_agreement');

        self::assertSame([CheckResult::NOT_CHECKED, CheckResult::SOURCE_NOT_HELD], [$result->status, $result->code]);
        self::assertStringContainsString('Bank statements', $result->said['en']);
        self::assertStringContainsString('كشوف البنك', $result->said['ar']);
    }

    // ─── Revenue ───

    #[Test]
    public function revenue_and_sales_that_differ_show_both_figures_and_what_the_difference_is_made_of(): void
    {
        $sales = $this->books->account('income', 'Fixture sales');
        $later = $this->books->account('liability_current', 'Fixture deferred revenue');
        $this->books->invoice('INV/2026/00001', '2026-02-05', ['untaxed' => '100.000', 'tax' => '5.000']);
        $this->books->creditNote('RINV/2026/00001', '2026-02-06', ['untaxed' => '30.000']);
        // Invoiced in March to a deferral account, and a part of it released by an entry.
        $this->books->invoice('INV/2026/00002', '2026-03-05', ['untaxed' => '120.000', 'account' => $later]);
        $this->books->entry('MISC/2026/00001', '2026-03-31', [[$later, '10.000', '0'], [$sales, '0', '10.000']]);

        $result = $this->examine('ledger_revenue_agreement');

        self::assertSame(['2026-03'], $this->references($result), 'February agrees, its credit note included.');
        self::assertSame(
            ['10.000000', '120.000000', '-110.000000', '10.000000', '120.000000'],
            array_column($result->evidence[0]['values'], 'value'),
        );
        self::assertSame('110.000000', $result->amount);
        self::assertSame(
            ['80.000000', '190.000000', '-110.000000', 'KWD'],
            [$result->figures['ledger_revenue'], $result->figures['invoiced_sales'], $result->figures['difference'], $result->figures['currency']],
        );
        self::assertSame(2, $result->examined);
    }

    #[Test]
    public function one_smallest_coin_is_rounding_and_two_are_a_difference(): void
    {
        $sales = $this->books->account('income', 'Fixture sales');
        $bank = $this->books->account('asset_cash', 'Fixture bank');
        $this->books->invoice('INV/2026/00001', '2026-02-05', ['untaxed' => '100.000']);
        $this->books->entry('MISC/2026/00001', '2026-02-28', [[$bank, '0.001', '0'], [$sales, '0', '0.001']]);
        self::assertSame(CheckResult::CLEAN, $this->examine('ledger_revenue_agreement')->status);

        $this->books->entry('MISC/2026/00002', '2026-02-28', [[$bank, '0.001', '0'], [$sales, '0', '0.001']]);
        self::assertSame('0.002000', $this->examine('ledger_revenue_agreement')->amount);
    }

    // ─── Cut-off ───

    #[Test]
    public function a_sale_booked_in_another_month_is_found_and_a_late_bill_is_not(): void
    {
        $this->books->invoice('INV/2026/00001', '2026-01-30', ['date' => '2026-02-03']);
        $this->books->invoice('INV/2026/00002', '2026-01-30', ['date' => '2026-01-31']);
        $this->books->bill('BILL/2026/00001', '2026-01-30', ['date' => '2026-02-03']);
        $this->books->bill('BILL/2026/00002', '2026-03-02', ['date' => '2026-02-28']);

        $result = $this->examine('period_cutoff');

        self::assertSame(['sale_booked_in_another_month' => 1, 'bill_booked_before_its_date' => 1], $this->conditions($result));
        self::assertSame(['INV/2026/00001', 'BILL/2026/00002'], $this->references($result));
        self::assertSame(['2026-01-30', '2026-02-03'], array_column($result->evidence[0]['values'], 'value'));
    }

    // ─── Unusual entries ───

    #[Test]
    public function an_entry_typed_into_a_sales_journal_is_found_and_a_routine_one_is_not(): void
    {
        $this->books->invoice('INV/2026/00001', '2026-03-01');
        $this->routine('MISC/2026/00001', '2026-03-02');
        self::assertSame(CheckResult::CLEAN, $this->examine('unusual_entries')->status);

        $this->routine('INV/2026/00002', '2026-03-03', ['journal' => 'sale']);

        $result = $this->examine('unusual_entries');
        self::assertSame(['typed_into_a_document_journal' => 1], $this->conditions($result));
        self::assertSame(['INV/2026/00002'], $this->references($result));
    }

    /** Numbered after a document typed on 20 May, and dated in February. */
    #[Test]
    public function a_back_dated_entry_is_found_by_what_was_already_numbered_before_it(): void
    {
        $this->books->invoice('INV/2026/00001', '2026-01-02');
        $this->books->invoice('INV/2026/00002', '2026-05-20');
        $this->routine('MISC/2026/00001', '2026-02-10');
        $this->routine('MISC/2026/00002', '2026-04-25');
        $this->routine('MISC/2026/00003', '2026-05-21');

        $result = $this->examine('unusual_entries');

        self::assertSame(['recorded_long_after_its_date' => 1], $this->conditions($result));
        self::assertSame(['MISC/2026/00001'], $this->references($result));
        self::assertSame('2026-05-20', $result->evidence[0]['values'][1]['value']);
        self::assertSame(['2026-02'], $result->affectedPeriods, 'The month it was put into, which is the one a closed return covers.');
    }

    /** What was loaded when the books were opened is dated before anybody typed anything. */
    #[Test]
    public function an_opening_entry_and_a_bank_entry_imported_late_are_not_back_dated(): void
    {
        $this->books->invoice('INV/2026/00001', '2026-03-01');
        $this->books->invoice('INV/2026/00002', '2026-06-20');
        $this->routine('MISC/2026/00001', '2026-01-01');
        $this->routine('BNK/2026/00001', '2026-03-10', ['journal' => 'bank']);

        self::assertSame(CheckResult::CLEAN, $this->examine('unusual_entries')->status);
    }

    #[Test]
    public function nothing_is_concluded_from_numbers_that_do_not_follow_the_order_of_typing(): void
    {
        $this->books->invoice('INV/2026/00001', '2026-06-20');
        $this->books->invoice('INV/2026/00002', '2026-01-02');
        $this->routine('MISC/2026/00001', '2026-02-10');

        $result = $this->examine('unusual_entries');

        self::assertSame(CheckResult::CLEAN, $result->status);
        self::assertSame([null, null], array_column($result->unjudged, 'count'), 'About the check, and not a number of entries.');
        self::assertStringContainsString('numbering of the records', $result->unjudged[1]['en']);
    }

    #[Test]
    public function an_invoice_dated_months_before_it_was_typed_is_found(): void
    {
        $this->books->invoice('INV/2026/00001', '2026-01-02');
        $this->books->invoice('INV/2026/00002', '2026-01-31', ['odoo_create_date' => '2026-03-04 10:00:00']);
        $this->books->invoice('INV/2026/00003', '2026-03-05');
        $this->books->bill('BILL/2026/00001', '2026-01-31', ['odoo_create_date' => '2026-03-06 10:00:00']);

        $result = $this->examine('unusual_entries');

        self::assertSame(['invoice_recorded_long_after_its_date' => 1], $this->conditions($result));
        self::assertSame(['INV/2026/00002'], $this->references($result), 'A supplier\'s paper arrives when it arrives.');
        self::assertSame('2026-03-04', $result->evidence[0]['values'][0]['value']);
    }

    #[Test]
    public function a_large_round_amount_is_found_once_there_is_a_year_to_compare_it_with(): void
    {
        for ($number = 1; $number <= 19; $number++) {
            $this->routine(sprintf('MISC/2026/%05d', $number), '2026-02-'.sprintf('%02d', $number), ['amount' => (string) (100 + $number)]);
        }
        $this->routine('MISC/2026/00020', '2026-03-10', ['amount' => '5000.000']);
        self::assertSame(CheckResult::CLEAN, $this->examine('unusual_entries')->status, 'Nineteen entries are not a year.');

        $this->routine('MISC/2026/00021', '2026-02-20', ['amount' => '7000.500']);
        $this->routine('MISC/2026/00022', '2026-03-20', ['amount' => '5000.000']);

        $result = $this->examine('unusual_entries');

        self::assertSame(['large_round_amount' => 1], $this->conditions($result));
        self::assertSame(['MISC/2026/00020'], $this->references($result), 'The second of the same amount is a habit, and 7,000.500 is not round.');
    }

    /** The finding costs one permission and a salary costs another. */
    #[Test]
    public function the_amount_of_an_entry_is_shown_only_to_a_reader_of_every_account_it_touches(): void
    {
        $wages = $this->books->account('expense', 'Fixture wages');
        ExpenseClassification::assign($this->home, AccountingAccount::query()->withoutGlobalScopes()->findOrFail($wages->id), ExpenseCategory::PAYROLL);
        $this->books->entry('INV/2026/00002', '2026-03-03', [
            [$wages, '8000.000', '0'], [$this->books->account('asset_cash', 'Fixture bank'), '0', '8000.000'],
        ], ['journal' => 'sale']);

        $raw = $this->examine('unusual_entries');
        self::assertNull($raw->amount);
        self::assertNull($raw->evidence[0]['amount'], 'Not beside the finding, where no permission guards it.');
        self::assertStringNotContainsString('8000', self::written($raw->figures));

        $base = [Permissions::FINANCE_VIEW, Permissions::FINANCE_VIEW_EXPENSES, Permissions::FINANCE_VIEW_BANK_BALANCES];
        $clerk = $this->userWith($base, [$this->home->id]);
        $owner = $this->userWith([...$base, Permissions::FINANCE_VIEW_PAYROLL_EXPENSES], [$this->home->id]);

        $seen = fn ($reader): array => collect(app(BooksAudit::class)->run($this->scope(), $reader)['findings'])
            ->firstWhere('check', 'unusual_entries')['evidence'][0]['values'][1];

        self::assertSame([null, true], [$seen($clerk)['value'], $seen($clerk)['withheld']]);
        self::assertSame(['8000.000000', false], [$seen($owner)['value'], $seen($owner)['withheld']]);
        self::assertArrayNotHasKey('needs', $seen($clerk));
    }

    // ─── Account totals ───

    #[Test]
    public function a_month_far_from_an_accounts_own_habit_and_a_month_without_any_are_found(): void
    {
        $travel = $this->books->account('expense', 'Fixture travel', '520200');
        $bank = $this->books->account('asset_cash', 'Fixture bank');

        foreach (range(1, 12) as $back) {
            $date = CarbonImmutable::parse('2026-06-10')->subMonthsNoOverflow($back)->toDateString();
            $amount = $back === 2 ? '900.000' : (string) (100 + $back % 3);
            $this->books->entry('T/'.$back, $date, [[$travel, $amount, '0'], [$bank, '0', $amount]]);
        }

        $result = $this->examine('unusual_account_totals');

        // June ended a fortnight ago with nothing on the account, which is a bill that may be missing.
        self::assertSame(['total_far_from_usual' => 1, 'nothing_posted' => 1], $this->conditions($result));
        self::assertSame(['2026-04', '2026-06'], $result->affectedPeriods);
        self::assertSame(['520200 Fixture travel', '2026-04-30'], [$result->evidence[0]['reference'], $result->evidence[0]['date']]);
        self::assertSame('900.000000', $result->evidence[0]['values'][0]['value']);
        self::assertSame(101, (int) $result->evidence[0]['values'][1]['value']);

        // July is still running, and a month that has not ended is short of itself, not unusual.
        self::assertSame($result->affectedPeriods, $this->examine('unusual_account_totals', to: '2026-07-31')->affectedPeriods);
    }

    /** @param  array<string, mixed>  $with */
    private function routine(string $name, string $date, array $with = []): object
    {
        $amount = $with['amount'] ?? '12.500';

        return $this->books->entry($name, $date, [
            [$this->books->account('expense', 'Fixture running costs'), $amount, '0'],
            [$this->books->account('asset_cash', 'Fixture bank'), '0', $amount],
        ], array_diff_key($with, ['amount' => 0]));
    }

    private function clearingAccount(): object
    {
        $account = $this->books->account('asset_current', 'Fixture outstanding receipts');
        DB::table('accounting_accounts')->where('id', $account->id)->update(['reconcile' => true]);

        return $account;
    }
}
