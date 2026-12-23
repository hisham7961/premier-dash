<?php

declare(strict_types=1);

namespace Tests\Feature\Intelligence\Audit;

use App\Domain\Access\Permissions;
use App\Domain\Intelligence\Audit\BooksAudit;
use App\Domain\Intelligence\Audit\CheckResult;
use App\Models\OdooCapability;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\MirroredBooks;

/** The books against the bank's own record, with that record here and without it. */
final class BankStatementAgreementTest extends AuditTestCase
{
    private const CHECK = 'bank_statement_agreement';

    private object $bank;

    protected function setUp(): void
    {
        parent::setUp();
        $this->books->read('bank_statements', 'bank_statement_lines');
        $this->bank = $this->books->bankJournal('BNK1');
    }

    // ─── With the bank's record ───

    #[Test]
    public function months_in_which_both_sides_agree_are_clean(): void
    {
        $this->books->statement($this->bank, '0', [['2026-01-05', '100.000'], ['2026-01-20', '-30.000']]);
        $this->books->statement($this->bank, '70.000', [['2026-02-03', '50.000']]);

        $result = $this->examine(self::CHECK, to: '2026-02-28');

        self::assertSame([CheckResult::CLEAN, 7], [$result->status, $result->examined]);
        self::assertSame([3, 2, 2], [$result->figures['lines_examined'], $result->figures['statements_examined'], $result->figures['month_ends_compared']]);
        self::assertSame([['BNK1', '2026-02-28', '120', '120', '0']], self::plain($result->figures['table']['rows']));
        self::assertSame(Permissions::FINANCE_VIEW_BANK_BALANCES, app(BooksAudit::class)->check(self::CHECK)?->permission());
    }

    #[Test]
    public function a_line_nobody_matched_and_one_matched_in_part_are_found_with_what_is_left_of_them(): void
    {
        $ids = $this->books->statement($this->bank, '0', [
            ['2026-03-04', '50.000', self::open('-50.000')],
            ['2026-03-05', '-20.000', self::open('5.000')],
            ['2026-03-06', '200.000', ['foreign_currency_code' => 'USD', 'amount_currency' => '650.00', ...self::open('-150.00')]],
            ['2026-03-07', '1.000'],
        ])->line_odoo_ids;

        $result = $this->examine(self::CHECK, from: '2026-03-01', to: '2026-03-31');

        self::assertSame(['statement_line_not_matched' => 1, 'statement_line_matched_in_part' => 2], $this->conditions($result));
        self::assertSame([
            ['BNK1/'.$ids[0], 'statement_line_not_matched', '50', 'KWD', ['BNK1', 'Money in', '50.000000']],
            ['BNK1/'.$ids[1], 'statement_line_matched_in_part', '5', 'KWD', ['BNK1', 'Money out', '20.000000']],
            // What is left of a line in another currency is left in that currency.
            ['BNK1/'.$ids[2], 'statement_line_matched_in_part', '150', 'USD', ['BNK1', 'Money in', '200.000000', '650.000000']],
        ], collect($result->evidence)->sortBy('reference')->values()->map(static fn (array $row): array => [
            $row['reference'], $row['condition'], self::bare($row['amount']), $row['currency'], self::values($row),
        ])->all());
    }

    /** The same difference stands at every month end until it is put right, so no row adds up with another. */
    #[Test]
    public function a_balance_that_differs_is_shown_with_the_month_it_arose_in_and_without_an_amount_to_add_up(): void
    {
        $this->books->statement($this->bank, '0', [['2026-01-05', '100.000']]);
        $this->withoutTheBank('2026-02-09', '7.000');
        $this->books->statement($this->bank, '100.000', [['2026-02-10', '10.000']]);
        $this->books->statement($this->bank, '110.000', [['2026-03-04', '1.000']]);

        $result = $this->examine(self::CHECK, to: '2026-03-31');

        self::assertSame(['balance_differs_from_bank' => 2], $this->conditions($result));
        self::assertSame([
            ['BNK1 2026-02', null, ['BNK1', '110', '103', '7', '7']],
            ['BNK1 2026-03', null, ['BNK1', '111', '104', '7', '0']],
        ], array_map(static fn (array $row): array => [$row['reference'], $row['amount'], array_map(self::bare(...), self::values($row))], $result->evidence));
    }

    #[Test]
    public function a_statement_that_does_not_add_up_or_does_not_continue_the_one_before_is_found(): void
    {
        $this->books->statement($this->bank, '0', [['2026-01-05', '100.000']]);
        $this->books->statement($this->bank, '100.000', [['2026-02-10', '10.000']], ['stated_balance' => '115.000']);
        $this->books->statement($this->bank, '110.000', [['2026-03-04', '5.000']]);

        $result = $this->examine(self::CHECK, to: '2026-03-31');
        $rows = array_column($result->evidence, null, 'condition');

        self::assertSame(
            ['statement_does_not_add_up' => 1, 'statement_does_not_continue' => 1, 'balance_differs_from_bank' => 1],
            $this->conditions($result),
        );
        self::assertSame(['5', ['BNK1', '115', '110']], [
            self::bare($rows['statement_does_not_add_up']['amount']), array_map(self::bare(...), self::values($rows['statement_does_not_add_up'])),
        ]);
        self::assertSame(['BNK1 2026-03-04', ['BNK1', '110', '115']], [
            $rows['statement_does_not_continue']['reference'], array_map(self::bare(...), self::values($rows['statement_does_not_continue'])),
        ]);
    }

    /** What nobody entered is a finding of its own, and is never taken for a balance of nought. */
    #[Test]
    public function a_month_with_nothing_from_the_bank_is_found_and_no_difference_is_claimed_for_it(): void
    {
        $this->books->statement($this->bank, '0', [['2026-01-05', '100.000']]);
        $this->withoutTheBank('2026-02-09', '7.000');
        $this->books->statement($this->bank, '93.000', [['2026-04-04', '1.000']]);

        $result = $this->examine(self::CHECK, to: '2026-04-30');

        self::assertSame(['statement_does_not_continue' => 1, 'month_without_the_bank' => 1], $this->conditions($result));
        self::assertSame(['BNK1 2026-04-04', 'BNK1 2026-02'], $this->references($result));
        self::assertSame([1], array_column($result->unjudged, 'count'), 'In March nothing moved and nothing was recorded.');
    }

    #[Test]
    public function the_month_odoo_was_last_read_in_is_not_judged(): void
    {
        $this->books->statement($this->bank, '0', [['2026-06-05', '100.000'], ['2026-07-05', '3.000', self::open('-3.000')]]);

        $result = $this->examine(self::CHECK, from: '2026-06-01', to: '2026-07-31');
        self::assertSame([CheckResult::CLEAN, [1]], [$result->status, array_column($result->unjudged, 'count')]);
        self::assertSame(CheckResult::NOTHING_TO_EXAMINE, $this->examine(self::CHECK, from: '2026-07-01', to: '2026-07-31')->code);
    }

    /** A journal another company uses, an account with two currencies, and one no journal is kept on. */
    #[Test]
    public function an_account_that_has_no_one_balance_is_counted_and_not_compared(): void
    {
        $this->books->statement($this->bank, '0', [['2026-03-04', '50.000']]);
        (new MirroredBooks($this->sister, 50000))->bankLine($this->bank, '2026-03-05', '9.000');
        $this->books->statement($this->books->bankJournal('USD1', ['currency_code' => 'USD']), '0', [['2026-03-04', '50.00']]);
        $this->books->entry('MISC/1', '2026-03-09', [
            [$this->books->account('asset_cash', 'Fixture petty cash'), '7.000', '0'], [$this->books->account('income', 'Fixture sales'), '0', '7.000'],
        ]);

        $result = $this->examine(self::CHECK, from: '2026-03-01', to: '2026-03-31');

        self::assertSame([[], 0, [3]], [$this->conditions($result), $result->figures['month_ends_compared'], array_column($result->unjudged, 'count')]);
    }

    /** The other account has a statement with the same id, of a journal with the same id. */
    #[Test]
    public function what_another_odoo_account_recorded_changes_no_balance_here(): void
    {
        $this->books->statement($this->bank, '0', [['2026-01-05', '100.000']]);
        $before = $this->examine(self::CHECK, to: '2026-01-31');

        $other = (new MirroredBooks($this->other))->readEverything()->read('bank_statements', 'bank_statement_lines');
        $other->statement($other->bankJournal('BNK1'), '900.000', [['2026-01-06', '1.000', self::open('-1.000')]], ['stated_balance' => '5.000']);

        self::assertSame(CheckResult::CLEAN, $before->status);
        self::assertEquals($before, $this->examine(self::CHECK, to: '2026-01-31'));
        self::assertSame(CheckResult::FOUND, $this->examine(self::CHECK, [$this->other], to: '2026-01-31')->status);
    }

    /** Up to version 15 Odoo says of neither a line nor a statement which place it has among the others. */
    #[Test]
    public function statements_without_their_order_are_counted_and_held_against_nothing(): void
    {
        foreach (['0' => '2026-01-05', '999.000' => '2026-02-03'] as $opening => $day) {
            $this->books->statement($this->bank, (string) $opening, [[$day, '50.000', ['order_key' => null]]], ['order_key' => null]);
        }

        $result = $this->examine(self::CHECK, to: '2026-02-28');

        self::assertSame([[], 2, 0, 0], [
            $this->conditions($result), $result->figures['lines_examined'], $result->figures['statements_examined'], $result->figures['month_ends_compared'],
        ]);
        self::assertSame([1, 2], array_column($result->unjudged, 'count'), 'The account that was not compared, and the two statements.');
    }

    // ─── Without it ───

    #[Test]
    public function where_the_bank_side_is_not_here_the_reason_is_said_and_it_is_never_clean(): void
    {
        $this->withoutTheBank('2026-02-09', '7.000');
        $this->notChecked(CheckResult::SOURCE_NOT_HELD, 'Nobody has entered a bank statement', 'لم يُدخِل أحد كشف حساب');

        $this->books->statement($this->bank, '0', [['2026-01-05', '100.000']]);
        self::assertSame(CheckResult::FOUND, $this->examine(self::CHECK)->status, 'With one, the same books are compared.');

        $this->offered('account.bank.statement.line', available: false, readable: false);
        $this->notChecked(CheckResult::SOURCE_NOT_HELD, 'do not exist in this Odoo database', 'لا توجد كشوف البنك');

        $this->offered('account.bank.statement.line', available: true, readable: false);
        $this->notChecked(CheckResult::SOURCE_NOT_HELD, 'may not be read by the Odoo user', 'لا يملك مستخدم أودو');

        OdooCapability::query()->delete();
        DB::table('sync_checkpoints')->where('step_key', 'bank_statement_lines')->update(['backfill_complete' => false]);
        self::assertSame(CheckResult::OUTSIDE_COVERAGE, $this->examine(self::CHECK)->code);

        DB::table('sync_checkpoints')->where('step_key', 'bank_statement_lines')->delete();
        $this->notChecked(CheckResult::SOURCE_NOT_HELD, 'have not been read from Odoo for this company yet', 'لم تُقرأ كشوف البنك');
    }

    #[Test]
    public function where_only_the_lines_are_offered_they_are_judged_and_no_balance_is(): void
    {
        $this->books->statement($this->bank, '0', [['2026-03-04', '50.000', self::open('-50.000')]], ['stated_balance' => '999.000']);
        $this->offered('account.bank.statement', available: true, readable: false);

        $result = $this->examine(self::CHECK, from: '2026-03-01', to: '2026-03-31');

        self::assertSame(['statement_line_not_matched' => 1], $this->conditions($result));
        self::assertSame(0, $result->figures['month_ends_compared']);
        self::assertStringContainsString('no balance was compared', self::written($result->unjudged));
    }

    // ─── Helpers ───

    /** @return array<string, mixed> a line that is not settled, with what is left of it in Odoo's sign */
    private static function open(string $left): array
    {
        return ['is_reconciled' => false, 'amount_residual' => $left];
    }

    /** Money that left the account in the books and never at the bank. */
    private function withoutTheBank(string $date, string $amount): void
    {
        $this->books->entry('MISC/1', $date, [
            [$this->books->account('expense', 'Fixture running costs'), $amount, '0'], [$this->bank->account, '0', $amount],
        ]);
    }

    private function offered(string $model, bool $available, bool $readable): void
    {
        OdooCapability::query()->updateOrCreate(
            ['odoo_connection_id' => $this->connection->id, 'model' => $model],
            ['available' => $available, 'readable' => $readable, 'fields' => [], 'missing_fields' => [], 'probed_at' => now()],
        );
    }

    private function notChecked(string $code, string $en, string $ar): void
    {
        $result = $this->examine(self::CHECK);

        self::assertSame([CheckResult::NOT_CHECKED, $code, 0], [$result->status, $result->code, $result->affected]);
        self::assertStringContainsString($en, $result->said['en']);
        self::assertStringContainsString($ar, $result->said['ar']);
    }
}
