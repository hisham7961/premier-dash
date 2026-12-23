<?php

declare(strict_types=1);

namespace Tests\Feature\Intelligence\Audit;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\Permissions;
use App\Domain\Intelligence\Audit\AuditCoverage;
use App\Domain\Intelligence\Audit\AuditScope;
use App\Domain\Intelligence\Audit\BooksAudit;
use App\Domain\Intelligence\Audit\CheckResult;
use App\Domain\Intelligence\Audit\Evidence;
use App\Domain\Intelligence\Audit\Fact;
use App\Domain\Intelligence\Audit\LedgerCheck;
use App\Models\Company;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\MirroredBooks;

/**
 * What every check inherits: one company at a time, money never added across two sets of books, and
 * a period nobody has read never called clean.
 */
final class BooksAuditEngineTest extends AuditTestCase
{
    // ─── Two companies, two currencies ───

    #[Test]
    public function two_companies_are_reported_beside_each_other_and_never_added(): void
    {
        $sister = new MirroredBooks($this->sister, 5000);
        $this->unbalanced($this->books, 'HOME/1', '10.000');
        $this->unbalanced($sister, 'SIST/1', '40.00');

        $result = $this->examine('entries_balance', [$this->home, $this->sister]);

        self::assertSame(2, $result->affected);
        self::assertNull($result->amount, 'Ten dinars and forty dirhams have no total.');
        self::assertNull($result->currency);
        self::assertSame(
            [[$this->home->id, '10.000000', 'KWD'], [$this->sister->id, '40.000000', 'AED']],
            array_map(
                static fn (array $row): array => [$row['company_id'], $row['amount'], $row['currency']],
                $result->figures['by_company'],
            ),
        );
        self::assertSame([$this->home->id, $this->sister->id], array_column($result->evidence, 'company_id'));
    }

    #[Test]
    public function one_company_that_cannot_be_examined_is_said_beside_the_one_that_was(): void
    {
        $this->unbalanced($this->books, 'HOME/1', '10.000');

        $report = $this->audit([$this->home, $this->sister]);

        $finding = $this->finding($report, 'entries_balance');
        self::assertSame(1, $finding['affected']);
        self::assertSame('10.000000', $finding['amount'], 'One company produced it, so it has a total.');

        $missing = $this->notChecked($report, 'entries_balance');
        self::assertSame(CheckResult::NOTHING_TO_EXAMINE, $missing['code']);
        self::assertSame([$this->sister->id], $missing['companies']);
    }

    // ─── Two Odoo accounts with the same numbers ───

    #[Test]
    public function the_same_odoo_id_in_another_account_is_another_record(): void
    {
        $other = (new MirroredBooks($this->other))->readEverything();

        // Record for record, the two accounts number everything identically.
        $here = $this->books->invoice('INV/2026/00001', '2026-03-05', ['untaxed' => '100.000', 'tax' => '5.000']);
        $there = $other->invoice('INV/2026/00001', '2026-03-05', ['untaxed' => '100.00', 'tax' => '9.00', 'tax_line' => false]);
        self::assertSame($here->odoo_id, $there->odoo_id);

        self::assertSame(CheckResult::CLEAN, $this->examine('invoice_tax_agreement', [$this->home])->status);

        $theirs = $this->examine('invoice_tax_agreement', [$this->other]);
        self::assertSame(1, $theirs->affected);
        self::assertSame('SAR', $theirs->currency);
    }

    #[Test]
    public function a_dataset_read_in_one_account_says_nothing_about_another(): void
    {
        // `$this->books` has read everything. The second account has read nothing at all.
        (new MirroredBooks($this->other))->invoice('INV/2026/00001', '2026-03-05', ['tax' => '9.00']);

        $result = $this->examine('invoice_tax_agreement', [$this->other]);

        self::assertSame(CheckResult::NOT_CHECKED, $result->status);
        self::assertSame(CheckResult::NEVER_SYNCHRONISED, $result->code);
    }

    // ─── The reader's own companies ───

    #[Test]
    public function a_company_the_reader_may_not_see_is_dropped_before_any_check_runs(): void
    {
        $sister = new MirroredBooks($this->sister, 5000);
        $this->unbalanced($sister, 'SIST/SECRET', '40.00');

        // Asked for by id, by a caller that forgot to intersect.
        $reader = $this->userWith([Permissions::FINANCE_VIEW], [$this->home->id]);
        $report = app(BooksAudit::class)->run($this->scope([$this->home, $this->sister]), $reader);

        self::assertSame([$this->home->id], $report['companies']);
        self::assertStringNotContainsString('SIST/SECRET', self::written($report));
        self::assertSame([$this->home->id], array_column($report['coverage'], 'company_id'));
    }

    #[Test]
    public function a_reader_with_no_company_in_scope_gets_no_verdict(): void
    {
        $this->unbalanced($this->books, 'HOME/1', '10.000');

        $reader = $this->userWith([Permissions::FINANCE_VIEW], [$this->sister->id]);
        $report = app(BooksAudit::class)->run($this->scope([$this->home]), $reader);

        self::assertFalse($report['clean']);
        self::assertSame(0, $report['checks_run']);
        self::assertStringNotContainsString('HOME/1', self::written($report));
        self::assertSame([CheckResult::NO_COMPANY], array_values(array_unique(array_column($report['not_checked'], 'code'))));
    }

    /** A page asks for a check and goes on reading: for the companies it had, and for nobody else's. */
    #[Test]
    public function the_companies_a_caller_was_reading_are_the_ones_it_goes_on_reading(): void
    {
        $companies = app(CompanyContext::class);
        $companies->resolve($this->userWith([Permissions::FINANCE_VIEW], [$this->home->id]), [$this->home->id]);

        app(BooksAudit::class)->run($this->scope([$this->home]), $this->userWith([Permissions::FINANCE_VIEW], [$this->home->id, $this->sister->id]));
        self::assertSame([$this->home->id], $companies->ids());

        app(BooksAudit::class)->runForTheBooks($this->scope([$this->sister]));
        self::assertSame([$this->home->id], $companies->ids(), 'a close was checked and left its own company in scope');
        self::assertSame([$this->home->id], $companies->grantedIds());
    }

    // ─── How far back the copy reaches ───

    #[Test]
    public function a_period_before_the_first_record_is_uncovered_for_every_check(): void
    {
        $this->books->invoice('INV/2026/00001', '2026-03-05');

        $report = $this->audit([$this->home], '2025-01-01', '2025-12-31');

        self::assertSame(0, $report['checks_run']);
        self::assertFalse($report['clean']);
        self::assertSame([], $report['findings']);
        self::assertSame([CheckResult::OUTSIDE_COVERAGE], array_values(array_unique(array_column($report['not_checked'], 'code'))));
        self::assertCount(count(app(BooksAudit::class)->checks()), [...$report['not_checked'], ...$report['withheld']]);
        self::assertSame(AuditCoverage::NOT_COVERED, $report['coverage'][0]['state']);
        self::assertSame('2026-03-05', $report['coverage'][0]['earliest_record']);
    }

    #[Test]
    public function a_period_that_starts_before_the_copy_does_is_examined_and_says_so(): void
    {
        $this->books->invoice('INV/2026/00001', '2026-03-05');

        $report = $this->audit([$this->home]);

        self::assertSame(AuditCoverage::PARTIAL, $report['coverage'][0]['state']);
        self::assertStringContainsString('5 March 2026', $report['coverage'][0]['note']);
        self::assertStringContainsString('5 مارس 2026', $report['coverage'][0]['note_ar']);
        self::assertSame(1, $this->finding($report, 'posting_dates')['examined']);
    }

    /** An old record that arrived early proves itself and nothing about the months around it. */
    #[Test]
    public function an_unfinished_reading_limits_a_company_even_where_an_older_record_is_held(): void
    {
        $this->books->invoice('INV/2024/00001', '2024-02-01');
        $this->unfinished($this->home, 'invoices', '2026-04-01');

        $coverage = AuditCoverage::of($this->scope([$this->home]));

        self::assertSame(AuditCoverage::PARTIAL, $coverage[0]['state']);
        self::assertSame('2026-04-01', $coverage[0]['reading_reached']);

        self::assertSame(
            CheckResult::OUTSIDE_COVERAGE,
            $this->examine('posting_dates', [$this->home], '2024-01-01', '2024-12-31')->code,
        );
    }

    #[Test]
    public function another_account_still_being_read_does_not_limit_this_one(): void
    {
        $this->books->invoice('INV/2024/00001', '2024-02-01');
        $this->unfinished($this->other, 'invoices', '2026-04-01');

        $coverage = AuditCoverage::of($this->scope([$this->home]));

        self::assertSame(AuditCoverage::COVERED, $coverage[0]['state']);
        self::assertNull($coverage[0]['reading_reached']);
    }

    // ─── What a finding carries ───

    #[Test]
    public function a_finding_names_the_months_it_is_about_and_not_the_months_that_were_read(): void
    {
        $this->unbalanced($this->books, 'HOME/1', '10.000', '2026-02-10');
        $this->unbalanced($this->books, 'HOME/2', '5.000', '2026-05-20');

        $finding = $this->finding($this->audit([$this->home]), 'entries_balance');

        self::assertSame(['2026-02', '2026-05'], $finding['affected_periods']);
        self::assertSame(['companies' => [$this->home->id], 'from' => '2026-01-01', 'to' => '2026-06-30'], $finding['scope']);
    }

    #[Test]
    public function every_finding_carries_the_seven_things_a_reader_needs_to_act_on_it(): void
    {
        $this->unbalanced($this->books, 'HOME/1', '10.000');

        $finding = $this->finding($this->audit([$this->home]), 'entries_balance');

        foreach (['finding_type', 'scope', 'evidence', 'method', 'method_ar', 'confidence', 'affected_periods', 'remediation', 'remediation_ar'] as $attribute) {
            self::assertNotEmpty($finding[$attribute], "The finding does not say its {$attribute}.");
        }
    }

    /** The count is exact; it is the examples that are capped. */
    #[Test]
    public function examples_are_capped_and_the_count_is_not(): void
    {
        foreach (range(1, 7) as $number) {
            $this->unbalanced($this->books, 'HOME/'.$number, $number.'.000');
        }

        $result = $this->examine('entries_balance', limit: 3);

        self::assertSame(7, $result->affected);
        self::assertTrue($result->evidenceCapped);
        self::assertSame(['HOME/7', 'HOME/6', 'HOME/5'], $this->references($result), 'The largest first.');
        self::assertSame('28.000000', $result->amount, 'The amount is of all seven.');
    }

    #[Test]
    public function an_example_of_each_condition_is_shown_before_a_second_of_any(): void
    {
        $this->books->read('reconciliations');
        $account = $this->books->account('asset_receivable', 'Fixture customers');

        foreach (range(1, 4) as $number) {
            $this->line($account, 'SETTLED/'.$number, ['reconciled' => true, 'amount_residual' => $number.'00.000']);
        }

        $this->line($account, 'MATCHED/1', ['full_reconcile_odoo_id' => 77, 'amount_residual' => '0']);

        $result = $this->examine('reconciliation_consistency', limit: 3);

        self::assertSame(['settled_with_a_balance' => 4, 'matched_and_not_settled' => 1], $this->conditions($result));
        self::assertSame(['SETTLED/4', 'MATCHED/1', 'SETTLED/3'], $this->references($result));
        self::assertNull($result->amount, 'Two conditions over one ledger are not one amount.');
    }

    // ─── The engine changes nothing ───

    #[Test]
    public function a_run_writes_to_no_table(): void
    {
        $this->books->invoice('INV/2026/00001', '2026-03-05', ['tax' => '5.000', 'tax_line' => false]);
        $this->unbalanced($this->books, 'HOME/1', '10.000');
        $reader = $this->userWith($this->everyPermission(), [$this->home->id]);

        $writes = [];
        DB::listen(static function ($query) use (&$writes): void {
            if (preg_match('/^\s*(insert|update|delete|truncate|alter|create|drop)\b/i', $query->sql) === 1) {
                $writes[] = $query->sql;
            }
        });

        app(BooksAudit::class)->run($this->scope([$this->home]), $reader);

        self::assertSame([], $writes);
    }

    // ─── The run a close is held against ───

    /**
     * The checks that ask whether the books agree with themselves, and the one that holds them against
     * the bank. That one needs statements a business may not enter in Odoo, so it says that it was not
     * made and a close does not wait for it.
     */
    #[Test]
    public function a_close_is_held_against_the_seven_checks_the_engine_began_with_and_the_banks_own_record(): void
    {
        $this->books->invoice('INV/1', '2026-03-10');

        $report = app(BooksAudit::class)->runForTheBooks($this->scope());
        $asked = [...array_column($report['findings'], 'check'), ...array_column($report['not_checked'], 'check')];

        self::assertEqualsCanonicalizing([
            'entries_balance', 'reconciliation_consistency', 'invoice_tax_agreement', 'tax_settings_agreement',
            'exchange_rates_present', 'posting_dates', 'unposted_documents', 'bank_statement_agreement',
        ], array_values(array_unique($asked)));
        self::assertFalse($this->notChecked($report, 'bank_statement_agreement')['required']);
        self::assertSame(
            ['bank_statement_agreement'],
            array_column(array_filter($report['not_checked'], static fn (array $row): bool => ! $row['required']), 'check'),
        );
        self::assertSame([], $report['withheld']);
        self::assertSame(
            array_map(static fn (array $row): bool => $row['code'] === CheckResult::NOTHING_TO_EXAMINE, $report['not_checked']),
            array_column($report['not_checked'], 'nothing_to_check'),
        );
    }

    /** A rate for reading the books in another currency is a reader's concern, and not the close's. */
    #[Test]
    public function a_close_does_not_wait_for_a_rate_only_a_reader_would_need(): void
    {
        $sister = (new MirroredBooks($this->sister, 5000))->readEverything();
        $sister->invoice('INV/1', '2026-03-10');
        $scope = $this->scope([$this->sister]);

        self::assertSame(CheckResult::FOUND, $this->examine('exchange_rates_present', [$this->sister])->status);

        $report = app(BooksAudit::class)->runForTheBooks(new AuditScope($scope->companyIds, $scope->range, booksAlone: true));
        self::assertTrue($this->notChecked($report, 'exchange_rates_present')['nothing_to_check']);
    }

    /** With no reader to ask, a value that needs a permission stays shut, in both languages. */
    #[Test]
    public function evidence_shown_to_nobody_opens_nothing(): void
    {
        $rows = [['reference' => 'A', 'values' => [
            Fact::words('Open', 'مفتوح', 'yes', 'نعم'),
            Fact::behind(Fact::words('Shut', 'مغلق', 'no', 'لا'), Permissions::FINANCE_VIEW),
        ]]];

        $values = Evidence::allShownToNobody($rows)[0]['values'];

        self::assertSame(['yes', false, false], [$values[0]['value'], $values[0]['withheld'], $values[0]['restricted']]);
        self::assertSame([null, true, true], [$values[1]['value'], $values[1]['withheld'], $values[1]['restricted']]);
        self::assertStringNotContainsString('لا', (string) ($values[1]['value_ar'] ?? ''));

        $opened = Evidence::allShownTo($this->userWith([Permissions::FINANCE_VIEW]), $rows)[0]['values'];
        self::assertSame(['no', false, true], [$opened[1]['value'], $opened[1]['withheld'], $opened[1]['restricted']]);
    }

    #[Test]
    public function every_check_answers_to_its_key_once(): void
    {
        $keys = array_map(static fn (LedgerCheck $check): string => $check->key(), app(BooksAudit::class)->checks());

        self::assertSame($keys, array_values(array_unique($keys)));
        self::assertNull(app(BooksAudit::class)->check('no_such_check'));
    }

    #[Test]
    public function a_scope_only_ever_narrows(): void
    {
        $scope = new AuditScope([1, 2, 3], $this->scope()->range);

        self::assertSame([2, 3], $scope->within([2, 3, 9])->companyIds);
        self::assertTrue($scope->within([])->isEmpty());
    }

    // ─── Fixtures ───

    private function unbalanced(MirroredBooks $books, string $name, string $difference, string $date = '2026-03-10'): void
    {
        $books->entry($name, $date, [
            [$books->account('asset_cash', 'Fixture bank'), '100.000', '0'],
            [$books->account('income', 'Fixture sales'), '0', (string) (100 - (float) $difference)],
        ]);
    }

    /** @param  array<string, mixed>  $with */
    private function line(object $account, string $name, array $with): void
    {
        $this->books->ledgerLine($account, '500.000', false, [
            'move_odoo_id' => $this->books->odooId(), 'move_name' => $name, 'move_type' => 'out_invoice',
            'move_state' => 'posted', 'date' => '2026-03-10', ...$with,
        ]);
    }

    private function unfinished(Company $company, string $step, string $reached): void
    {
        DB::table('sync_checkpoints')->updateOrInsert(
            ['odoo_connection_id' => $company->odoo_connection_id, 'step_key' => $step, 'company_id' => null],
            ['model' => $step, 'last_success_at' => now(), 'backfill_complete' => false, 'backfill_oldest_date' => $reached,
                'created_at' => now(), 'updated_at' => now()],
        );
    }

    /**
     * @param  list<Company>  $companies
     * @return array<string, mixed>
     */
    private function audit(array $companies, string $from = '2026-01-01', string $to = '2026-06-30'): array
    {
        return app(BooksAudit::class)->run(
            $this->scope($companies, $from, $to),
            $this->userWith($this->everyPermission(), array_map(static fn (Company $c): int => (int) $c->id, $companies)),
        );
    }

    /**
     * @param  array<string, mixed>  $report
     * @return array<string, mixed>
     */
    private function finding(array $report, string $key): array
    {
        return collect($report['findings'])->firstWhere('check', $key) ?? self::fail("{$key} did not run.");
    }

    /**
     * @param  array<string, mixed>  $report
     * @return array<string, mixed>
     */
    private function notChecked(array $report, string $key): array
    {
        return collect($report['not_checked'])->firstWhere('check', $key) ?? self::fail("{$key} was not reported as unread.");
    }
}
