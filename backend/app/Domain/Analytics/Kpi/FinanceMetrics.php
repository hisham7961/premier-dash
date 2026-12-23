<?php

declare(strict_types=1);

namespace App\Domain\Analytics\Kpi;

use App\Domain\Access\Permissions;
use App\Domain\Analytics\Support\ExpenseBasis;
use App\Domain\Analytics\Support\Freshness;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Money\Money;
use App\Models\AccountingEntryLine;
use App\Models\Company;
use App\Models\Invoice;
use App\Models\Scopes\CompanyScope;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * The accounting view: revenue, cost, profit, cash and what is owed.
 *
 * Two source tables, never mixed:
 *   - `invoices`               document-level totals, for revenue by document date.
 *   - `accounting_entry_lines` the general ledger, for everything else.
 *
 * `invoice_items` (product lines) is NOT a ledger and is never summed alongside it — the
 * same sale appears in both, and adding them would double-count.
 *
 * All ledger amounts are in the company's own currency, which is why conversion keys on
 * `company_currency_code` rather than the line's transaction currency.
 *
 * Every figure here is guarded twice: once for permission, and once for whether the table it
 * reads has ever been synchronised at all. The second guard exists because a sum over an
 * empty mirror is 0.000, and 0.000 is a claim about the business. See neverSynced(). Over several
 * Odoo accounts of which one was never read the sum is too small, and says so. See summed().
 *
 * Where several of the owner's companies are read at once, a cash transfer between two of them
 * is eliminated from the figures that would otherwise count it twice — `collections`,
 * `receivablesAsOf`, `payablesAsOf` and the ageing buckets — and deliberately not from
 * `cashPosition`, which is right without it. `IntercompanyTransfers` holds the rule and the
 * reasoning; a single company's own reading is untouched by construction.
 */
class FinanceMetrics
{
    /** The synchronisation step that fills `accounting_entry_lines`. */
    private const LEDGER_STEP = 'ledger_lines';

    /** The synchronisation step that fills `invoices`. */
    private const INVOICE_STEP = 'invoices';

    private const PARTLY_READ = 'The books of at least one Odoo account in view have never been read, so its companies are missing from this figure.';

    private const PARTLY_READ_AR = 'لم تُقرأ قط دفاتر حساب واحد على الأقل من حسابات أودو المعروضة، فشركاته غائبة عن هذا الرقم.';

    /**
     * Per-instance memo for accounts(), keyed by company scope and step.
     *
     * One finance view asks the same question of the ledger eight times. The answer cannot
     * change inside a single request — the sync runs in another process — so it is looked up
     * once.
     *
     * @var array<string, array{all: int, unread: int}>
     */
    private array $accounts = [];

    public function __construct(
        private readonly MoneyAggregator $aggregator,
        private readonly IntercompanyTransfers $intercompany,
    ) {}

    /**
     * Net invoiced sales: customer invoices less credit notes, excluding tax.
     *
     * `amount_untaxed_signed` already carries Odoo's sign convention, so credit notes are
     * negative and a plain sum is the net figure. Receipts (out_receipt) are excluded —
     * whether they represent revenue depends on how the company configures them.
     *
     * The population is `Invoice::INVOICED_SALES_TYPES`, which is the same constant the customer
     * directory reads, so the two figures published under the words "invoiced sales" answer one
     * question. It used to be a literal here and `CUSTOMER_TYPES` there.
     */
    public function netInvoicedSales(MetricContext $context): Metric
    {
        if (($guard = $this->guard($context, Permissions::FINANCE_VIEW)) !== null) {
            return $guard;
        }

        if (($missing = $this->neverSynced($context, self::INVOICE_STEP)) !== null) {
            return $missing;
        }

        return $this->summed(
            $context,
            self::INVOICE_STEP,
            $this->invoiceQuery($context, Invoice::INVOICED_SALES_TYPES),
            $context->includeTax ? 'amount_total_signed' : 'amount_untaxed_signed',
            'invoice_date',
        );
    }

    /**
     * Credit notes on their own, as a positive figure, so the gross-up is visible.
     *
     * Read on the same tax basis as netInvoicedSales(), which is published beside it on the
     * finance revenue card. The two tiles are meant to add back to the period's gross
     * invoicing; they only do so if both answer the reader's tax switch, and a credit note's
     * untaxed amount is not one of §11's exemptions — the customer is credited the tax too.
     */
    public function creditNotes(MetricContext $context): Metric
    {
        if (($guard = $this->guard($context, Permissions::FINANCE_VIEW)) !== null) {
            return $guard;
        }

        if (($missing = $this->neverSynced($context, self::INVOICE_STEP)) !== null) {
            return $missing;
        }

        return $this->summed(
            $context,
            self::INVOICE_STEP,
            $this->invoiceQuery($context, ['out_refund']),
            'ABS('.($context->includeTax ? 'amount_total_signed' : 'amount_untaxed_signed').')',
            'invoice_date',
        );
    }

    /**
     * Revenue recognised in the ledger: credits less debits on income accounts.
     *
     * This is the figure that ties to the trial balance. It can differ from net invoiced
     * sales when revenue is posted by something other than a customer invoice, which is
     * exactly why both are reported.
     */
    public function ledgerRevenue(MetricContext $context): Metric
    {
        if (($guard = $this->guard($context, Permissions::FINANCE_VIEW)) !== null) {
            return $guard;
        }

        if (($missing = $this->neverSynced($context, self::LEDGER_STEP)) !== null) {
            return $missing;
        }

        return $this->summed(
            $context,
            self::LEDGER_STEP,
            $this->ledgerQuery($context)->income(),
            'credit - debit',
            'date',
        );
    }

    /**
     * Cost of goods sold.
     *
     * Preferred basis is the ledger itself: in anglo-saxon accounting Odoo posts a COGS
     * entry against the stock interim account when goods leave. That is a recorded fact, not
     * an estimate.
     *
     * Where no COGS account is posted to, the figure is unavailable with reason
     * no_cost_basis, and nothing stands in for it. This comment used to promise an
     * `estimatedCostOfSales()` alongside, which has never existed; what an estimate would
     * have to be built from is quantity × today's standard cost, and presenting that as the
     * cost of goods that left the warehouse months ago is the one thing section 16 names
     * outright — current cost is not verified historical cost. An estimate of stock still on
     * hand is a different question and a defensible one, which is why
     * `InventoryMetrics::estimatedStockValue()` does exist: today's cost is the right basis
     * for what is in the warehouse today.
     *
     * So gross profit and margin go unavailable with it rather than being computed against a
     * cost of zero, which would read as a 100% margin.
     */
    public function costOfSales(MetricContext $context): Metric
    {
        return $this->withKindsWeighed($context, $this->costPosted($context));
    }

    /** The cost of sales the ledger names as such. */
    private function costPosted(MetricContext $context): Metric
    {
        if (($guard = $this->guard($context, Permissions::FINANCE_VIEW_PROFIT)) !== null) {
            return $guard;
        }

        if (($missing = $this->neverSynced($context, self::LEDGER_STEP)) !== null) {
            return $missing;
        }

        $query = $this->ledgerQuery($context)->cogs();

        if ((clone $query)->doesntExist()) {
            return $this->expensesOfUnknownKind($context) === 0
                ? Metric::unavailable(
                    Unavailable::NO_COST_BASIS,
                    'No cost-of-revenue entries were posted in this period.',
                    detailAr: 'لم تُرحَّل في هذه الفترة أي قيود لتكلفة الإيراد.',
                )
                : Metric::missing(
                    Unavailable::ACCOUNTS_NOT_CLASSIFIED,
                    'No entry of this period is known to be the cost of what was sold, and Odoo does not say what kind of expense some of the others are.',
                    'لا يُعرف في هذه الفترة قيد لتكلفة ما بيع، ولا يقول أودو ما نوع المصروف في بعض القيود الأخرى.',
                );
        }

        return $this->summed(
            $context,
            self::LEDGER_STEP,
            $query,
            'debit - credit',
            'date',
        );
    }

    /**
     * Gross profit = ledger revenue − cost of sales.
     *
     * Both sides must be available. A gross profit built from revenue alone, with cost
     * treated as zero, would read as a 100% margin.
     */
    public function grossProfit(MetricContext $context): Metric
    {
        return $this->withKindsWeighed($context, $this->grossPosted($context));
    }

    /** Revenue less the cost of sales the ledger names as such. */
    private function grossPosted(MetricContext $context): Metric
    {
        if (($guard = $this->guard($context, Permissions::FINANCE_VIEW_PROFIT)) !== null) {
            return $guard;
        }

        $revenue = $this->ledgerRevenue($context);

        if (! $revenue->isAvailable()) {
            return $revenue;
        }

        $cost = $this->costPosted($context);

        if (! $cost->isAvailable()) {
            return $cost;
        }

        $revenueMoney = $revenue->money();
        $costMoney = $cost->money();

        if ($revenueMoney === null || $costMoney === null) {
            return Metric::unavailable(Unavailable::DATA_NOT_AVAILABLE);
        }

        return Metric::ok($revenueMoney->minus($costMoney), [
            'revenue' => $revenueMoney->toResponseString(),
            'cost_of_sales' => $costMoney->toResponseString(),
        ])->asSureAs($revenue, $cost);
    }

    /**
     * Gross margin as a percentage, to two decimal places.
     *
     * With zero revenue there is no margin to express — not 0%, which would suggest the
     * business sold at cost.
     */
    public function grossMarginPercent(MetricContext $context): Metric
    {
        $gross = $this->grossProfit($context);

        if (! $gross->isAvailable()) {
            return $gross;
        }

        $revenue = $this->ledgerRevenue($context);
        $revenueMoney = $revenue->money();
        $grossMoney = $gross->money();

        if ($revenueMoney === null || $grossMoney === null || $revenueMoney->isZero()) {
            return Metric::unavailable(Unavailable::NO_ACTIVITY, 'No revenue in this period.', detailAr: 'لا إيراد في هذه الفترة.');
        }

        /*
         * A negative base, withheld rather than divided.
         *
         * A month dominated by reversals debits the income accounts, so net revenue is negative.
         * Dividing a negative gross profit by it cancels the signs and publishes a healthy-looking
         * percentage: revenue −2,100.000 and gross −2,900.000 read as a margin of 138.10%, with
         * state `ok`. Not clamped to zero and not taken as an absolute value — both of those put a
         * number where there is none. `Delta` withholds a percentage over a negative baseline for
         * the same reason and in the same words.
         */
        if (! $revenueMoney->isPositive()) {
            return Metric::unavailable(
                Unavailable::DATA_NOT_AVAILABLE,
                'Net revenue is negative in this period, so a margin percentage would not mean what it appears to mean.',
                detailAr: 'صافي الإيراد في هذه الفترة سالب، فلو حُسبت نسبة الهامش لدلّت على غير ما يبدو منها.',
            );
        }

        $percent = $grossMoney->amount
            ->dividedBy($revenueMoney->amount, 6, RoundingMode::HalfUp)
            ->multipliedBy(100)
            ->toScale(2, RoundingMode::HalfUp);

        return Metric::ok($percent, ['unit' => 'percent'])->asSureAs($gross, $revenue);
    }

    /**
     * Operating expenses: expense accounts other than cost of revenue.
     *
     * COGS is excluded here so that revenue − COGS − expenses is a clean chain and no amount
     * is subtracted twice. An expense whose kind Odoo does not say is counted here, so that none
     * is left out of the chain, and {@see ExpenseBasis} says so.
     */
    public function operatingExpenses(MetricContext $context): Metric
    {
        return $this->withKindsWeighed($context, $this->expensesPosted($context));
    }

    /** Every expense but the cost of sales the ledger names as such. */
    private function expensesPosted(MetricContext $context): Metric
    {
        if (($guard = $this->guard($context, Permissions::FINANCE_VIEW_EXPENSES)) !== null) {
            return $guard;
        }

        if (($missing = $this->neverSynced($context, self::LEDGER_STEP)) !== null) {
            return $missing;
        }

        return $this->summed(
            $context,
            self::LEDGER_STEP,
            $this->ledgerQuery($context)->operatingExpense(),
            'debit - credit',
            'date',
        );
    }

    /**
     * Net profit = ledger revenue − cost of sales − operating expenses.
     *
     * An expense of unknown kind is subtracted once whichever of the two it is, so it does not make
     * this figure an estimate as it does the two before it.
     */
    public function netProfit(MetricContext $context): Metric
    {
        if (($guard = $this->guard($context, Permissions::FINANCE_VIEW_PROFIT)) !== null) {
            return $guard;
        }

        $gross = $this->grossPosted($context);

        if (! $gross->isAvailable()) {
            return $gross;
        }

        $expenses = $this->expensesPosted($context);

        if (! $expenses->isAvailable()) {
            return $expenses;
        }

        $grossMoney = $gross->money();
        $expenseMoney = $expenses->money();

        if ($grossMoney === null || $expenseMoney === null) {
            return Metric::unavailable(Unavailable::DATA_NOT_AVAILABLE);
        }

        return Metric::ok($grossMoney->minus($expenseMoney), [
            'gross_profit' => $grossMoney->toResponseString(),
            'operating_expenses' => $expenseMoney->toResponseString(),
        ])->asSureAs($gross, $expenses);
    }

    /**
     * Cash collected from customers in the period.
     *
     * Read from the ledger's liquidity lines rather than from `payments`, so a receipt
     * entered directly in a bank journal counts too, and a payment that was never posted
     * does not.
     *
     * `fromCustomer()` is what makes this the figure its name claims: a liquidity debit counts
     * when its move settles a receivable. It replaced `fromOutside()`, which only asked whether
     * the move had some counterpart that was not itself liquidity — enough to exclude a
     * bank-to-cash transfer, and not enough to exclude anything else. Under that test a drawdown
     * on the overdraft facility and a shareholder's capital injection were both reported here as
     * cash collected, and on a month with either the card rose by the whole financing while the
     * daily push called it "collected" on the owner's phone. The gross inflow is a real figure
     * and is not this one; nothing on either surface asked for it.
     *
     * This is the same question `Payment::scopeCollections()` answers over the payment register
     * — inbound, settled, not an internal transfer, and from a customer — which is what
     * `MetricRegistry`'s `collections` already tells the reader the dashboard answers from the
     * ledger. `CollectionsDefinitionTest` pins the agreement.
     *
     * ## Intercompany, eliminated from a combined reading since 2026-12-19
     *
     * `fromCustomer()` judges one move at a time, and a transfer between two of the owner's own
     * companies is two moves. Where the receiving company types its intercompany control account
     * as a receivable — the sister company carried as a debtor — that company's bank leg really
     * does settle a receivable, so this figure published the owner's own money as cash collected
     * from a customer: 1,000.000 for a combined scope where the truth was nothing. It was
     * measured, pinned and disclosed rather than fixed, because eliminating it is a statement
     * about what a combined reading IS. The owner took that decision and chose scope-aware
     * elimination, so `IntercompanyTransfers` now finds the mirrored pair and both legs leave
     * this figure.
     *
     * Scope-aware, and the two halves matter equally. The detection is defined over the
     * companies in scope, so one company's own reading still counts the receipt — on its own
     * books it is real, and a suppression that emptied it too would be the worse answer.
     * `FinancialAccuracyTest` holds both halves.
     */
    public function collections(MetricContext $context): Metric
    {
        if (($guard = $this->guard($context, Permissions::FINANCE_VIEW)) !== null) {
            return $guard;
        }

        if (($missing = $this->neverSynced($context, self::LEDGER_STEP)) !== null) {
            return $missing;
        }

        return $this->summed(
            $context,
            self::LEDGER_STEP,
            $this->withoutIntercompanyLegs(
                $this->ledgerQuery($context)->liquidity()->fromCustomer()->where('debit', '>', 0),
                $context,
            ),
            'debit',
            'date',
        );
    }

    /**
     * What customers owed as at a date.
     *
     * The residual of the receivable account's lines up to that date: each line's balance
     * less whatever had been reconciled against it by then.
     *
     * Summing the raw balance gives the same answer in a company's own currency, because a
     * payment posts its own credit line to the same account. It does NOT give the same
     * answer once a second currency is involved, and that is the whole reason this reads
     * residual instead. The aggregator converts each (currency, date) group at the rate for
     * its own date, so a March invoice and the June payment that settled it were converted
     * at two different rates and left a residue behind in a figure that should have been
     * nothing at all. On the demo dataset the residue was 8,329.597 KWD against a receivable
     * of 3.1 million — small as a share, and entirely fictional.
     *
     * Residual makes a settled line contribute zero whatever the rate, so the pair cancels
     * before conversion rather than after it.
     *
     * Over a combined scope the control-account side of a detected intercompany transfer is
     * eliminated with it — see `withoutIntercompanyCounterparts()`. That is what takes the
     * 1,000 the group owed itself out of the receivable book, and the matching 1,000 out of
     * payables, instead of grossing working capital up by 2,000.
     */
    public function receivablesAsOf(MetricContext $context, ?CarbonImmutable $asOf = null): Metric
    {
        if (($guard = $this->guard($context, Permissions::FINANCE_VIEW_RECEIVABLES)) !== null) {
            return $guard;
        }

        if (($missing = $this->neverSynced($context, self::LEDGER_STEP)) !== null) {
            return $missing;
        }

        $asOf ??= $context->range->end;

        return $this->summed(
            $context,
            self::LEDGER_STEP,
            $this->ledgerWithResidualAsOfQuery($context, $asOf)->receivable(),
            AccountingEntryLine::residualAsOfSql(
                $this->quoteDate($asOf).'::date',
                AccountingEntryLine::RECONCILED_ALIAS,
            ),
            'date',
        );
    }

    /** What the companies owed suppliers as at a date, as a positive figure. */
    public function payablesAsOf(MetricContext $context, ?CarbonImmutable $asOf = null): Metric
    {
        if (($guard = $this->guard($context, Permissions::FINANCE_VIEW_PAYABLES)) !== null) {
            return $guard;
        }

        if (($missing = $this->neverSynced($context, self::LEDGER_STEP)) !== null) {
            return $missing;
        }

        $asOf ??= $context->range->end;

        // Negated, because a payable's residual is negative in the same sense a receivable's
        // is positive: the account is credited when the bill arrives. Same reasoning as
        // receivablesAsOf() for why this is residual rather than `credit - debit`.
        return $this->summed(
            $context,
            self::LEDGER_STEP,
            $this->ledgerWithResidualAsOfQuery($context, $asOf)->payable(),
            '-('.AccountingEntryLine::residualAsOfSql(
                $this->quoteDate($asOf).'::date',
                AccountingEntryLine::RECONCILED_ALIAS,
            ).')',
            'date',
        );
    }

    /**
     * Bank and cash balances as recorded in Odoo.
     *
     * Labelled that way deliberately throughout the interface: this is the ledger balance,
     * not a bank statement balance, and the two differ whenever something is unreconciled.
     *
     * ## Converted once, at the closing rate
     *
     * The conversion date is the as-of date, not each movement's own date, and that is what
     * `docs/KPI_DEFINITIONS.md` specifies for this figure. The distinction is not academic. A
     * balance is a *stock*: what is in the account at one moment. Translating it movement by
     * movement prices each deposit and withdrawal at the rate of its own day and then adds the
     * results, which for an account whose money went in at one rate and out at another produces a
     * figure that is not the balance at any date. The fixture that found it: 1,000 SAR in on 31 May
     * at 12.0 and 1,000 SAR out on 1 June at 12.5, reported in SAR — an account that is empty,
     * reported as −500.00.
     *
     * The *flow* figures beside it — `ledgerRevenue`, `costOfSales`, `collections`,
     * `netInvoicedSales` — stay on each entry's own date, because a flow genuinely is the sum of
     * things that happened on different days at different rates. `receivablesAsOf`,
     * `payablesAsOf` and the ageing buckets also stay on the per-entry date: that is a balance too,
     * but it is the basis their own published formula states, and changing what a receivable means
     * is the owner's decision rather than a defect to be corrected here. Only this figure
     * contradicted its own specification.
     *
     * ## And no intercompany elimination, on purpose
     *
     * The figures around it eliminate a transfer between two of the owner's own companies. This
     * one does not, because it is the one figure the transfer does not disturb: the money really
     * did leave one bank and arrive in another, the combined position nets the two legs itself,
     * and each company's own balance is a fact about a real account. Taking a leg out here would
     * put the cash figure at odds with the bank statement it is read against.
     * `FinancialAccuracyTest` holds that, for a transfer inside one company and between two.
     */
    public function cashPosition(MetricContext $context, ?CarbonImmutable $asOf = null): Metric
    {
        if (($guard = $this->guard($context, Permissions::FINANCE_VIEW_BANK_BALANCES)) !== null) {
            return $guard;
        }

        if (($missing = $this->neverSynced($context, self::LEDGER_STEP)) !== null) {
            return $missing;
        }

        $asOf ??= $context->range->end;

        return $this->summed(
            $context,
            self::LEDGER_STEP,
            $this->ledgerAsOfQuery($context, $asOf)->liquidity(),
            'debit - credit',
            $this->quoteDate($asOf).'::date',
        );
    }

    /**
     * Receivables split by how overdue they are.
     *
     * Buckets are driven by `date_maturity` (the due date), falling back to the line's own
     * date where no due date is recorded. Each bucket is converted independently, so one
     * missing rate makes that bucket unavailable rather than silently shrinking the total.
     *
     * What each bucket sums is the line's RESIDUAL as at the as-of date — its own balance
     * less whatever had been reconciled against it by then — and not `debit - credit`.
     * The difference is the whole correctness of this figure. A payment posts its own credit
     * line to the same receivable account, carrying the payment's date, so summing the raw
     * balance filed the invoice under how overdue the invoice was and the payment under how
     * overdue the *payment* was. A 10,000 invoice from four months ago, settled last week,
     * therefore sat in `90_plus` at +10,000 while its payment sat in `1_30` at -10,000: two
     * wrong buckets whose errors happened to cancel in the total. On the demo dataset that
     * showed as `overdue_1_30 = -35,028.202 KWD`. A negative ageing bucket is not a figure
     * anyone should have to interpret.
     *
     * Residual makes a settled line contribute zero to whichever bucket it falls in, so the
     * question "which bucket" stops mattering for anything already paid. An unapplied credit
     * note keeps its negative residual, which is right: it is a real negative receivable.
     *
     * The returned `total` is the sum of the buckets AS DISPLAYED — each rounded to the
     * reporting currency's precision and then added. Rounding the full-precision sum
     * instead can leave the printed buckets failing to add up to the printed total by a
     * thousandth, which in a financial table reads as an error. The dashboard's headline
     * receivables figure comes from receivablesAsOf(), which reads the same residual over
     * the same lines and is rounded once from full precision; the two can therefore differ
     * in the last digit, which is the honest consequence of rounding and not a discrepancy
     * in the data.
     *
     * @return array<string, Metric> the five buckets plus 'total'
     */
    public function receivablesAgeing(MetricContext $context, ?CarbonImmutable $asOf = null): array
    {
        if (($guard = $this->guard($context, Permissions::FINANCE_VIEW_RECEIVABLES)) !== null) {
            return ['current' => $guard];
        }

        // Every bucket, and the total, rather than one: an ageing table with five zeros and
        // a zero total is a statement that nothing is overdue, and over a ledger that has
        // never been read it is a statement nobody made.
        if (($missing = $this->neverSynced($context, self::LEDGER_STEP)) !== null) {
            return [
                'current' => $missing,
                'overdue_1_30' => $missing,
                'overdue_31_60' => $missing,
                'overdue_61_90' => $missing,
                'overdue_90_plus' => $missing,
                'total' => $missing,
            ];
        }

        $asOf ??= $context->range->end;

        $buckets = [
            'current' => [null, 0],
            'overdue_1_30' => [1, 30],
            'overdue_31_60' => [31, 60],
            'overdue_61_90' => [61, 90],
            'overdue_90_plus' => [91, null],
        ];

        $result = [];

        // The as-of date is a parsed date, never a raw string from a request, so it is safe
        // inside the expression — and it has to be inline rather than bound, because the
        // aggregator interpolates the amount expression into a GROUP BY query of its own.
        $asOfLiteral = $this->quoteDate($asOf).'::date';
        $residual = AccountingEntryLine::residualAsOfSql($asOfLiteral, AccountingEntryLine::RECONCILED_ALIAS);

        foreach ($buckets as $key => [$from, $to]) {
            $query = $this->ledgerWithResidualAsOfQuery($context, $asOf)->receivable();

            // Days overdue as at the as-of date, from the due date where there is one.
            $ageExpression = "({$asOfLiteral} - COALESCE(date_maturity, date))";

            if ($from === null) {
                $query->whereRaw("{$ageExpression} <= ?", [$to]);
            } elseif ($to === null) {
                $query->whereRaw("{$ageExpression} >= ?", [$from]);
            } else {
                $query->whereRaw("{$ageExpression} BETWEEN ? AND ?", [$from, $to]);
            }

            $result[$key] = $this->summed($context, self::LEDGER_STEP, $query, $residual, 'date');
        }

        $total = Money::zero($context->reportingCurrency);
        $incomplete = false;

        foreach ($result as $metric) {
            $money = $metric->money();

            if (! $metric->isAvailable() || $money === null) {
                $incomplete = true;

                continue;
            }

            $total = $total->plus($money->rounded());
        }

        $result['total'] = $incomplete
            ? Metric::unavailable(
                Unavailable::MISSING_EXCHANGE_RATE,
                'One or more ageing buckets could not be converted, so the total would be understated.',
                detailAr: 'تعذّر تحويل عملة شريحة واحدة على الأقل من شرائح الأعمار، فلو جُمعت الشرائح لجاء المجموع أقل من الحقيقة.',
            )
            : Metric::ok($total, ['basis' => 'sum_of_displayed_buckets'])->asSureAs(...array_values($result));

        return $result;
    }

    /**
     * Posted customer documents dated inside the range.
     *
     * `invoice_date` is the document date. Odoo allows a null invoice_date on a draft, but
     * a posted document always has one, and drafts are excluded here anyway.
     *
     * @param  list<string>  $moveTypes
     * @return Builder<Invoice>
     */
    private function invoiceQuery(MetricContext $context, array $moveTypes): Builder
    {
        return Invoice::query()
            ->withoutGlobalScope(CompanyScope::class)
            ->whereIn('company_id', $context->companyIds)
            ->where('state', 'posted')
            ->whereIn('move_type', $moveTypes)
            ->whereNotNull('invoice_date')
            ->whereBetween('invoice_date', [$context->range->startDate(), $context->range->endDate()]);
    }

    /** @return Builder<AccountingEntryLine> */
    private function ledgerQuery(MetricContext $context): Builder
    {
        return AccountingEntryLine::query()
            ->withoutGlobalScope(CompanyScope::class)
            ->whereIn('company_id', $context->companyIds)
            ->posted()
            ->whereBetween('date', [$context->range->startDate(), $context->range->endDate()]);
    }

    /**
     * Everything posted on or before a date — a balance, not a movement.
     *
     * @return Builder<AccountingEntryLine>
     */
    private function ledgerAsOfQuery(MetricContext $context, CarbonImmutable $asOf): Builder
    {
        return AccountingEntryLine::query()
            ->withoutGlobalScope(CompanyScope::class)
            ->whereIn('company_id', $context->companyIds)
            ->posted()
            ->where('date', '<=', $asOf->toDateString());
    }

    /**
     * The same query, with each line's reconciled-to-date total joined on.
     *
     * Only for the figures that need a per-line residual: receivables, payables and the ageing.
     * The liquidity balance does not — a bank account's balance is its balance — and joining it
     * there would be a scan of the reconciliations for nothing. The alias is read back through
     * `AccountingEntryLine::residualAsOfSql($literal, AccountingEntryLine::RECONCILED_ALIAS)`.
     */
    private function ledgerWithResidualAsOfQuery(MetricContext $context, CarbonImmutable $asOf): Builder
    {
        $query = $this->ledgerAsOfQuery($context, $asOf);

        AccountingEntryLine::joinReconciledUpTo(
            $query,
            $this->quoteDate($asOf).'::date',
            AccountingEntryLine::RECONCILED_ALIAS,
            $context->companyIds,
        );

        return $this->withoutIntercompanyCounterparts($query, $context, $asOf);
    }

    /**
     * A FLOW figure with the liquidity legs of a detected intercompany transfer taken out.
     *
     * Only `collections` needs it. The other flows read income, cost and expense accounts, which
     * a transfer between the owner's own bank accounts never touches.
     *
     * @param  Builder<AccountingEntryLine>  $query
     * @return Builder<AccountingEntryLine>
     */
    private function withoutIntercompanyLegs(Builder $query, MetricContext $context): Builder
    {
        $legs = $this->intercompany->liquidityLegs($context, $context->range->start, $context->range->end);

        return $legs === []
            ? $query
            : $query->whereIntegerNotInRaw('accounting_entry_lines.id', $legs);
    }

    /**
     * A BALANCE figure with the control-account lines of a detected intercompany transfer taken
     * out: receivables, payables and every ageing bucket, from one place so the ageing total
     * cannot disagree with the headline receivable.
     *
     * The window runs from the beginning of the ledger to the as-of date, not over the reading's
     * period: a transfer posted last March still sits in today's receivable balance, and a
     * balance that eliminated only this month's transfers would be a third answer belonging to
     * neither basis.
     *
     * `cashPosition()` is deliberately NOT given this treatment, and the figures are right
     * because of it rather than in spite of it: the money genuinely is in the receiving
     * company's bank, the combined position nets the two legs to zero on its own, and each
     * company's own balance is a fact about a real bank account. Eliminating there would make
     * the cash figure disagree with the bank.
     *
     * @param  Builder<AccountingEntryLine>  $query
     * @return Builder<AccountingEntryLine>
     */
    private function withoutIntercompanyCounterparts(
        Builder $query,
        MetricContext $context,
        CarbonImmutable $asOf,
    ): Builder {
        $lines = $this->intercompany->counterpartLines($context, null, $asOf);

        return $lines === []
            ? $query
            : $query->whereIntegerNotInRaw('accounting_entry_lines.id', $lines);
    }

    /** A date literal for use inside a raw expression. Never from user input. */
    private function quoteDate(CarbonImmutable $date): string
    {
        return "'".$date->toDateString()."'";
    }

    private function guard(MetricContext $context, string $permission): ?Metric
    {
        if (! $context->hasCompanies()) {
            return Metric::unavailable(Unavailable::NO_COMPANY_IN_SCOPE);
        }

        if (! $context->can($permission)) {
            return Metric::unavailable(Unavailable::NOT_PERMITTED);
        }

        return null;
    }

    /**
     * Unavailable when the table this figure reads has never been synchronised from Odoo.
     *
     * The distinction this draws is the whole point of the guard, and it is not a formality:
     *
     *   - "No invoices were posted in this period" is a verified zero. A business that
     *     invoiced nothing in a week invoiced nothing, and that zero must stay a zero.
     *   - "The ledger has never been read from Odoo" is not a measurement. A sum over an
     *     empty mirror produces 0.000, and printing it next to a currency code states that
     *     the business holds no cash, is owed nothing and owes nothing.
     *
     * The sync checkpoint is what tells the two apart, which is why it, and not the row
     * count alone, decides. The probe is deliberately the WHOLE mirror for the companies in
     * scope rather than this metric's own filtered query: a company with sales but no
     * receivables has a real zero receivable, and the ledger plainly arrived.
     *
     * @param  'ledger_lines'|'invoices'  $stepKey
     */
    private function neverSynced(MetricContext $context, string $stepKey): ?Metric
    {
        ['all' => $all, 'unread' => $unread] = $this->accounts($context, $stepKey);

        return $unread < $all ? null : Metric::unavailable(Unavailable::NEVER_SYNCED);
    }

    /**
     * One figure over the companies in scope, and an estimate where an account of theirs was never read.
     *
     * What that account holds is missing from the sum. The sum is too small then and cannot show it.
     *
     * @param  'ledger_lines'|'invoices'  $stepKey
     * @param  Builder<Invoice>|Builder<AccountingEntryLine>  $query
     */
    private function summed(MetricContext $context, string $stepKey, Builder $query, string $amount, string $on): Metric
    {
        $figure = $this->aggregator->sum($query, $amount, 'company_currency_code', $on, $context->reportingCurrency);

        return $this->accounts($context, $stepKey)['unread'] === 0
            ? $figure
            : $figure->doubted(self::PARTLY_READ, self::PARTLY_READ_AR);
    }

    /** The same figure, doubted where some of the period's expenses are of unknown kind. */
    private function withKindsWeighed(MetricContext $context, Metric $figure): Metric
    {
        return $figure->isAvailable()
            ? ExpenseBasis::decide($figure, [ExpenseBasis::UNKNOWN => $this->expensesOfUnknownKind($context)])
            : $figure;
    }

    /** Asked anew each time: an index holds these postings alone, and most books have none. */
    private function expensesOfUnknownKind(MetricContext $context): int
    {
        return $this->ledgerQuery($context)->expense()->whereNull('account_type')->count();
    }

    /**
     * How many Odoo accounts stand behind the companies in scope, and how many were never read.
     *
     * @return array{all: int, unread: int}
     */
    private function accounts(MetricContext $context, string $stepKey): array
    {
        $ids = $context->companyIds;
        sort($ids);

        return $this->accounts[$stepKey.'|'.implode(',', $ids)] ??= (function () use ($ids, $stepKey): array {
            $accounts = Company::query()->whereIn('id', $ids)->get(['id', 'odoo_connection_id'])
                ->groupBy('odoo_connection_id')
                ->map(static fn (Collection $companies): array => $companies->modelKeys());

            return [
                'all' => $accounts->count(),
                'unread' => $accounts->reject(fn (array $companies): bool => $this->mirrorExists($companies, $stepKey)
                    || Freshness::hasEverSynced([$stepKey], $companies))->count(),
            ];
        })();
    }

    /**
     * Has anything at all landed in this mirror for these companies?
     *
     * @param  list<int>  $companies
     */
    private function mirrorExists(array $companies, string $stepKey): bool
    {
        $query = $stepKey === self::INVOICE_STEP
            ? Invoice::query()
            : AccountingEntryLine::query();

        return $query
            ->withoutGlobalScope(CompanyScope::class)
            ->whereIn('company_id', $companies)
            ->exists();
    }
}
