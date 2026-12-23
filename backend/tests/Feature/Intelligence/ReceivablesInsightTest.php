<?php

declare(strict_types=1);

namespace Tests\Feature\Intelligence;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\Permissions;
use App\Domain\Analytics\Kpi\FinanceMetrics;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Intelligence\Insights\Detectors\Receivables;
use App\Domain\Intelligence\Insights\Insight;
use App\Domain\Intelligence\Insights\Reading;
use App\Domain\Intelligence\Insights\Unavailable;
use App\Models\AccountingEntry;
use App\Models\AccountingEntryLine;
use App\Models\AccountingReconciliation;
use App\Models\Invoice;
use App\Models\User;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * The receivables insight, against a business whose debt does not move.
 *
 * The fixture is one steady trading pattern, written once and read two ways, because the whole
 * defect this file exists for was the difference between them. Every month the business
 * invoices 200.000 KWD on the 10th; every invoice is settled in two instalments, 130.000 in the
 * following month and the remaining 70.000 the month after. Nothing about that pattern changes
 * between January and June.
 *
 * Read as a **balance as at a date** — every unpaid receivable line, less whatever had been
 * reconciled against it by then — the figure is 270.000 KWD at the end of May and 270.000 KWD
 * at the end of June. Worked by hand: the current month is wholly unpaid (200.000), the month
 * before it has one instalment left (70.000), and everything older has been settled.
 *
 * Read as **the residual of the invoices dated inside the window**, which is what the
 * `outstanding_balance` metric measures, June shows 200.000 and May shows 70.000 — because
 * May's invoice has had a month longer to be paid, not because anything grew. That comparison
 * reports 185.7% growth on a business that did not change, and it reported it every month.
 */
final class ReceivablesInsightTest extends TestCase
{
    use RefreshDatabase;

    private int $companyId;

    private int $connectionId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedPermissions();

        [$connection, $first] = $this->seedCompanies();
        $this->connectionId = $connection->id;
        $this->companyId = $first->id;
    }

    // ------------------------------------------------------------- the defect

    #[Test]
    public function a_business_whose_debt_did_not_move_is_told_nothing(): void
    {
        $this->steadyBusiness();

        self::assertSame([], $this->detect('2026-06-01', '2026-06-30'));
    }

    #[Test]
    public function the_two_cohorts_the_old_comparison_read_differ_by_185_percent_on_that_same_business(): void
    {
        // Kept as a test rather than as a comment: this is the measurement the detector used
        // to make, and the reason it is wrong is visible only when both readings of the same
        // fixture sit side by side. `outstanding_balance` is the residual of the invoices
        // *dated inside* the window, so the earlier window is a different cohort of invoices
        // that has simply had longer to be paid — 70.000 against 200.000, which is 185.7%
        // "growth" on a business invoicing and collecting exactly as it did the month before.
        $this->steadyBusiness();

        $user = $this->owner();
        $context = $this->context($user, '2026-06-01', '2026-06-30');
        $reading = app(Reading::class);

        $cohortNow = $reading->amount($reading->total('outstanding_balance', $context, $user));
        $cohortBefore = $reading->amount($reading->previous('outstanding_balance', $context, $user));

        self::assertNotNull($cohortNow);
        self::assertNotNull($cohortBefore);
        self::assertSame('200.000', $cohortNow->toScale(3)->__toString());
        self::assertSame('70.000', $cohortBefore->toScale(3)->__toString());
        self::assertSame('185.7', (string) $reading->change($cohortNow, $cohortBefore)?->toScale(1, RoundingMode::HalfUp));

        // And the balance the detector now reads, at the same two dates, is the same figure
        // twice. 200.000 unpaid for the current month plus 70.000 still open on the month
        // before it, at the end of May and again at the end of June.
        $finance = app(FinanceMetrics::class);
        self::assertSame(
            '270.000',
            $finance->receivablesAsOf($context, CarbonImmutable::parse('2026-06-30'))->money()?->toResponseString(),
        );
        self::assertSame(
            '270.000',
            $finance->receivablesAsOf($context, CarbonImmutable::parse('2026-05-31'))->money()?->toResponseString(),
        );
    }

    // ------------------------------------------------------- a genuine rise

    #[Test]
    public function a_balance_that_really_did_rise_is_reported_once_with_the_arithmetic_attached(): void
    {
        $this->steadyBusiness();

        // One extra invoice on 25 June that nobody has paid. The balance as at 30 June becomes
        // 310.000 against 270.000 as at 31 May: a rise of 40.000, which is 14.8%.
        $this->invoice(6100, '2026-06-25', '40.000', '40.000');
        $this->entry(6100, '2026-06-25', [
            [1, 'income', '0', '40.000', null],
            [2, 'asset_receivable', '40.000', '0', '2026-07-25'],
        ]);

        $insights = $this->detect('2026-06-01', '2026-06-30');

        self::assertCount(1, $insights);
        $insight = $insights[0];

        self::assertSame('receivables_growth', $insight->kind);
        self::assertSame('Receivables grew 14.8%', $insight->title['en']);
        // 14.8% is short of the 25% that makes this urgent, so it is worth a look rather than
        // an alarm — the severity is read off the size of the change, not off the detector.
        self::assertSame(Insight::NOTABLE, $insight->severity);
        self::assertSame(Insight::UP, $insight->direction);
        self::assertSame('310.000 KWD', $insight->figures['current']);
        self::assertSame('270.000 KWD', $insight->figures['previous']);
        self::assertSame('2026-06-30', $insight->figures['as_at']);
        self::assertSame('2026-05-31', $insight->figures['previously_as_at']);

        // The English title keeps its figure plain: left-to-right prose never reorders a
        // left-to-right figure, so an isolate there would be invisible characters travelling in
        // a push notification for nothing. The Arabic title is the one that needs them — a
        // per-cent sign at the end of an Arabic sentence migrates to the other end without one.
        self::assertStringContainsString("\u{2066}14.8%\u{2069}", $insight->title['ar']);

        // Same for the two dates: 2026-06-30 is three runs of digits joined by hyphens, and bidi
        // reorders the runs, so an Arabic sentence would name 30-06-2026 instead.
        self::assertStringContainsString("\u{2066}2026-06-30\u{2069}", $insight->body['ar']);
        self::assertStringContainsString("\u{2066}2026-05-31\u{2069}", $insight->body['ar']);
        self::assertStringNotContainsString("\u{2066}", $insight->title['en']);

        // And the structured figures stay clean, because a typed client reads them and nothing
        // invisible should travel in a field somebody might compare or export.
        foreach ($insight->figures as $figure) {
            self::assertSame($figure, preg_replace('/[\x{2066}-\x{2069}]/u', '', (string) $figure));
        }
    }

    #[Test]
    public function a_balance_that_misses_the_books_of_an_account_says_so_in_the_finding(): void
    {
        $this->steadyBusiness();
        $this->invoice(6100, '2026-06-25', '40.000', '40.000');
        $this->entry(6100, '2026-06-25', [
            [1, 'income', '0', '40.000', null],
            [2, 'asset_receivable', '40.000', '0', '2026-07-25'],
        ]);

        // A company of another Odoo account, whose books nobody has read.
        $unread = $this->seedTwoConnections()[4]->id;
        $user = $this->userWith([
            Permissions::FINANCE_VIEW_RECEIVABLES,
            Permissions::FINANCE_VIEW,
            Permissions::DASHBOARD_VIEW,
        ], [$this->companyId, $unread]);
        $found = (new Receivables(app(Reading::class), app(FinanceMetrics::class)))->detect(MetricContext::from(
            app(CompanyContext::class)->resolve($user, [$this->companyId, $unread]),
            DateRange::of('2026-06-01', '2026-06-30'),
            'KWD',
        ), $user);

        self::assertIsArray($found);
        self::assertStringContainsString('never been read', implode(' ', array_column($found[0]->limitations, 'en')));
        self::assertStringContainsString('لم تُقرأ منه قط', implode(' ', array_column($found[0]->limitations, 'ar')));
        self::assertStringNotContainsString('never been read', implode(' ', array_column($this->detect('2026-06-01', '2026-06-30')[0]->limitations, 'en')));
    }

    #[Test]
    public function the_method_sentence_names_the_two_dates_the_balance_was_read_at(): void
    {
        $this->steadyBusiness();
        $this->invoice(6100, '2026-06-25', '40.000', '40.000');
        $this->entry(6100, '2026-06-25', [
            [1, 'income', '0', '40.000', null],
            [2, 'asset_receivable', '40.000', '0', '2026-07-25'],
        ]);

        $method = $this->detect('2026-06-01', '2026-06-30')[0]->method;

        self::assertNotNull($method);
        // The sentence used to promise "a balance ... compared at two points" while the code
        // compared two cohorts of invoices. Whatever it says now has to be checkable against
        // what was actually read, so it names both as-at dates.
        self::assertStringContainsString('2026-06-30', $method['en']);
        self::assertStringContainsString('2026-05-31', $method['en']);
        self::assertStringContainsString('2026-06-30', $method['ar']);
        self::assertStringNotContainsString('as at the end of each period —', $method['en']);
    }

    // ----------------------------------------------------------- unavailable

    #[Test]
    public function a_ledger_that_was_never_synchronised_says_so_rather_than_reporting_no_debt(): void
    {
        // Invoices exist; the ledger the balance is read from does not. A sum over an empty
        // mirror is 0.000, and 0.000 beside a currency code is a claim about the business.
        $this->invoice(6200, '2026-06-10', '200.000', '200.000');

        $unavailable = (new Receivables(app(Reading::class), app(FinanceMetrics::class)))
            ->detect($this->context($this->owner(), '2026-06-01', '2026-06-30'), $this->owner());

        self::assertInstanceOf(Unavailable::class, $unavailable);
    }

    // -------------------------------------------------------------- fixtures

    /** @return list<Insight> */
    private function detect(string $start, string $end): array
    {
        $user = $this->owner();
        $found = (new Receivables(app(Reading::class), app(FinanceMetrics::class)))
            ->detect($this->context($user, $start, $end), $user);

        self::assertIsArray($found, 'The detector reported unavailable: '.json_encode($found));

        return $found;
    }

    private function owner(): User
    {
        return $this->userWith([
            Permissions::FINANCE_VIEW_RECEIVABLES,
            Permissions::FINANCE_VIEW,
            Permissions::DASHBOARD_VIEW,
        ], [$this->companyId]);
    }

    private function context(User $user, string $start, string $end): MetricContext
    {
        return MetricContext::from(
            app(CompanyContext::class)->resolve($user, [$this->companyId]),
            DateRange::of($start, $end),
            'KWD',
        );
    }

    /**
     * Six months of identical trade: 200.000 invoiced on the 10th, 130.000 of it collected the
     * following month and the last 70.000 the month after that.
     *
     * Both mirrors are written, because the two readings of this business are taken from two
     * tables: the invoice documents carry the residual as it stands today, and the ledger
     * carries the lines and reconciliations a balance as at a past date has to be rebuilt from.
     */
    private function steadyBusiness(): void
    {
        $months = ['2026-01', '2026-02', '2026-03', '2026-04', '2026-05', '2026-06'];

        foreach ($months as $index => $month) {
            $move = 6000 + $index;
            $date = $month.'-10';

            // What is still unpaid on this invoice today, which is the end of June: the last
            // two months' invoices, and nothing older.
            $residual = match ($index) {
                5 => '200.000',
                4 => '70.000',
                default => '0.000',
            };

            $this->invoice($move, $date, '200.000', $residual);
            $this->entry($move, $date, [
                [1, 'income', '0', '200.000', null],
                [2, 'asset_receivable', '200.000', '0', $month.'-25'],
            ]);
        }

        // The instalments, each reconciled against the receivable line of the invoice it pays.
        // 130.000 one month on and 70.000 two months on, so an invoice raised in April is
        // clear by the end of June and one raised in May is not.
        $instalments = [
            [6010, '2026-02-10', '130.000', 6000],
            [6011, '2026-03-10', '70.000', 6000],
            [6012, '2026-03-10', '130.000', 6001],
            [6013, '2026-04-10', '70.000', 6001],
            [6014, '2026-04-10', '130.000', 6002],
            [6015, '2026-05-10', '70.000', 6002],
            [6016, '2026-05-10', '130.000', 6003],
            [6017, '2026-06-10', '70.000', 6003],
            [6018, '2026-06-10', '130.000', 6004],
        ];

        foreach ($instalments as [$move, $date, $amount, $settles]) {
            $this->entry($move, $date, [
                [1, 'asset_cash', $amount, '0', null],
                [2, 'asset_receivable', '0', $amount, $date],
            ]);

            AccountingReconciliation::query()->create([
                'odoo_connection_id' => $this->connectionId,
                'odoo_id' => $move,
                'company_id' => $this->companyId,
                'debit_move_line_odoo_id' => $settles * 100 + 2,
                'credit_move_line_odoo_id' => $move * 100 + 2,
                'amount' => $amount,
                'currency_code' => 'KWD',
                'max_date' => $date,
            ]);
        }
    }

    private function invoice(int $odooId, string $date, string $total, string $residual): void
    {
        Invoice::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => $odooId,
            'company_id' => $this->companyId,
            'name' => 'INV-'.$odooId,
            'move_type' => 'out_invoice',
            'state' => 'posted',
            'payment_state' => $residual === '0.000' ? 'paid' : 'partial',
            'partner_name' => 'A Customer',
            'invoice_date' => $date,
            'date' => $date,
            'invoice_date_due' => CarbonImmutable::parse($date)->addDays(15)->toDateString(),
            'currency_code' => 'KWD',
            'amount_untaxed' => $total,
            'amount_tax' => '0',
            'amount_total' => $total,
            'amount_residual' => $residual,
            'amount_untaxed_signed' => $total,
            'amount_total_signed' => $total,
            'amount_residual_signed' => $residual,
            'company_currency_code' => 'KWD',
            'rate_to_company' => '1',
        ]);
    }

    /**
     * @param  list<array{0:int, 1:string, 2:string, 3:string, 4:?string}>  $lines
     */
    private function entry(int $moveOdooId, string $date, array $lines): void
    {
        $entry = AccountingEntry::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => $moveOdooId,
            'company_id' => $this->companyId,
            'name' => 'JE-'.$moveOdooId,
            'date' => $date,
            'state' => 'posted',
            'move_type' => 'entry',
            'amount_total_signed' => '0',
            'currency_code' => 'KWD',
        ]);

        foreach ($lines as [$index, $accountType, $debit, $credit, $maturity]) {
            AccountingEntryLine::query()->create([
                'odoo_connection_id' => $this->connectionId,
                // Derived from the move id so a reconciliation can name the line it settles
                // in the fixture itself rather than after the rows exist.
                'odoo_id' => $moveOdooId * 100 + $index,
                'company_id' => $this->companyId,
                'move_odoo_id' => $moveOdooId,
                'accounting_entry_id' => $entry->id,
                'move_name' => $entry->name,
                'move_type' => 'entry',
                'move_state' => 'posted',
                'account_type' => $accountType,
                'internal_group' => str_starts_with($accountType, 'income') ? 'income' : 'asset',
                'journal_type' => $accountType === 'asset_cash' ? 'bank' : 'sale',
                'date' => $date,
                'date_maturity' => $maturity,
                'name' => $accountType,
                'debit' => $debit,
                'credit' => $credit,
                'balance' => (string) BigDecimal::of($debit)->minus($credit),
                'currency_code' => 'KWD',
                'company_currency_code' => 'KWD',
                'amount_residual' => '0',
                'reconciled' => false,
            ]);
        }
    }
}
