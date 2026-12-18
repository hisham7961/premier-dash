<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\CashFlow;

use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Kpi\MoneyAggregator;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Money\Money;
use App\Models\AccountingEntryLine;
use App\Models\Scopes\CompanyScope;
use Illuminate\Database\Eloquent\Builder;

/**
 * What is owed to the business and by it, laid out on the dates it falls due.
 *
 * V3 §35's "open customer receivables ... supplier payables; due dates". Read from the ledger
 * rather than from the invoice table, for two reasons that both change the answer.
 *
 * **Instalments.** An invoice with a payment term has one `invoice_date_due` and several receivable
 * lines, each with its own `date_maturity`. A schedule built on the document's due date puts the
 * whole balance on one day; the ledger puts each instalment on the day it is actually due, which is
 * the question a cash forecast is asking. This is a deliberate departure from `SupplierDirectory`,
 * whose supplier ageing buckets on `invoices.invoice_date_due` — that is a per-supplier summary and
 * the document date is the right grain for it.
 *
 * **What is still open.** The amount is the line's residual as at the as-of date — its own balance
 * less whatever had been reconciled against it by then — and not `debit - credit`. A payment posts
 * its own credit line to the same receivable account, so summing the raw balance counts the invoice
 * on its due date and the payment on the payment's date: two entries for one piece of money, which
 * is exactly the double counting §35 forbids. The residual makes a settled line contribute nought
 * to whichever bucket it falls in, so a paid invoice simply is not in the forecast.
 *
 * Every amount is converted at the rate for the date the debt was *raised*, not for the date it
 * falls due. §35 forbids repricing a historical accounting value at a current rate, and there is no
 * rate for a future date at all: an open invoice is a historical value with a future due date, and
 * the honest rate is the one that governed when it was recorded.
 */
final class OpenItemSchedule
{
    public function __construct(private readonly MoneyAggregator $aggregator) {}

    /**
     * Money coming in: open customer invoices, by the date each instalment falls due.
     *
     * @param  array<int, int>  $shiftDays  company id → days to move each due date by, for the
     *                                      expected basis; empty for the dates the records give
     * @return array{buckets: array<string, Metric>, overdue: Metric, beyond: Metric, total: Metric}
     */
    public function receivables(MetricContext $context, Horizon $horizon, array $shiftDays = []): array
    {
        return $this->schedule($context, $horizon, $shiftDays, AccountingEntryLine::RECEIVABLE_TYPE, false);
    }

    /**
     * Money going out: open supplier bills, by the date each instalment falls due.
     *
     * No shift is offered. §35 asks for the supplier's due dates and this platform does not measure
     * when the business actually pays its own bills — so the outflow sits on the date the bill says,
     * which is also the prudent direction for cash. That asymmetry with the inflow side is stated on
     * the statement rather than left for a reader to notice.
     *
     * @return array{buckets: array<string, Metric>, overdue: Metric, beyond: Metric, total: Metric}
     */
    public function payables(MetricContext $context, Horizon $horizon): array
    {
        return $this->schedule($context, $horizon, [], AccountingEntryLine::PAYABLE_TYPE, true);
    }

    /**
     * @param  array<int, int>  $shiftDays
     * @return array{buckets: array<string, Metric>, overdue: Metric, beyond: Metric, total: Metric}
     */
    private function schedule(
        MetricContext $context,
        Horizon $horizon,
        array $shiftDays,
        string $accountType,
        bool $negate,
    ): array {
        $asOf = $horizon->asOfLiteral();
        // A payable's residual is a credit balance and comes out negative. Negating it here keeps
        // every figure in this module a positive magnitude with its direction named, so no reader
        // has to remember whether an outflow of 500 is 500 or −500.
        $residual = ($negate ? '-' : '').'('
            .AccountingEntryLine::residualAsOfSql($asOf, AccountingEntryLine::RECONCILED_ALIAS)
            .')';

        $due = $this->dueDateSql($shiftDays);
        $bucket = $horizon->bucketSql($due);

        $inWindow = $this->open($context, $horizon, $accountType)
            ->whereRaw($horizon->windowSql($due));

        $buckets = $this->aggregator->sumByKey(
            $inWindow,
            $bucket,
            $residual,
            'company_currency_code',
            'date',
            $context->reportingCurrency,
        );

        return [
            'buckets' => $this->onEveryBucket($buckets, $horizon, $context),
            // How much of the opening bucket is money that should already have arrived. A reader
            // who cannot see this reads the first bucket as this period's billing.
            'overdue' => $this->aggregator->sum(
                $this->open($context, $horizon, $accountType)
                    ->whereRaw('COALESCE(date_maturity, date) < '.$asOf),
                $residual,
                'company_currency_code',
                'date',
                $context->reportingCurrency,
            ),
            // Owed, but after this statement ends. Reported so that a horizon is understood as a
            // window rather than as the end of the obligations.
            'beyond' => $this->aggregator->sum(
                $this->open($context, $horizon, $accountType)
                    ->whereRaw('NOT ('.$horizon->windowSql($due).')'),
                $residual,
                'company_currency_code',
                'date',
                $context->reportingCurrency,
            ),
            'total' => $this->aggregator->sum(
                $inWindow,
                $residual,
                'company_currency_code',
                'date',
                $context->reportingCurrency,
            ),
        ];
    }

    /**
     * Posted ledger lines on one side of the books that still have something outstanding.
     *
     * What makes a line open is the residual recomputed as at the as-of date, which is the same
     * expression that is then summed. Odoo's own `amount_residual` column is deliberately not used
     * as a cheaper pre-filter: it is the residual *today*, so a line settled between the as-of date
     * and now would be dropped from a statement that should still contain it, and filter and figure
     * would be answering as at two different dates.
     *
     * @return Builder<AccountingEntryLine>
     */
    private function open(MetricContext $context, Horizon $horizon, string $accountType): Builder
    {
        $query = AccountingEntryLine::query()
            ->withoutGlobalScope(CompanyScope::class)
            ->whereIn('company_id', $context->companyIds)
            ->posted()
            ->where('account_type', $accountType)
            ->where('date', '<=', $horizon->from->toDateString());

        // Joined once here, then read by the filter below AND by every amount expression this
        // builder is handed to. The filter and the figure must use the same residual — they are
        // the same question asked as at the same date — and sharing one join is also what keeps
        // a statement off the per-row correlated form: this query runs four times per account
        // type, and each run used to re-evaluate the subquery once per ledger line.
        AccountingEntryLine::joinReconciledUpTo(
            $query,
            $horizon->asOfLiteral(),
            AccountingEntryLine::RECONCILED_ALIAS,
            $context->companyIds,
        );

        return $query->whereRaw(
            '('.AccountingEntryLine::residualAsOfSql(
                $horizon->asOfLiteral(),
                AccountingEntryLine::RECONCILED_ALIAS,
            ).') <> 0',
        );
    }

    /**
     * The due date a line falls on, optionally moved by a measured delay.
     *
     * `date_maturity` is the ledger's own maturity for that line, falling back to the line's date
     * where Odoo recorded none — which it does when there is no payment term, and which means due
     * on receipt rather than due at some unknown time.
     *
     * The shift is written as a CASE over company ids rather than bound, because the aggregator
     * interpolates this expression into a GROUP BY query of its own where a placeholder's binding
     * would land in the wrong position. Every value in it is cast to an integer in PHP first, so
     * nothing a caller sends reaches the statement as text.
     *
     * @param  array<int, int>  $shiftDays
     */
    private function dueDateSql(array $shiftDays): string
    {
        $due = 'COALESCE(date_maturity, date)';

        if ($shiftDays === []) {
            return $due;
        }

        $cases = '';

        foreach ($shiftDays as $companyId => $days) {
            $cases .= ' WHEN '.(int) $companyId.' THEN '.(int) $days;
        }

        return "({$due} + (CASE company_id{$cases} ELSE 0 END) * INTERVAL '1 day')";
    }

    /**
     * Every bucket the horizon has, whether or not anything fell in it.
     *
     * A week in which nothing is due is an answer. A week missing from the table is a hole a reader
     * fills in from memory, and the memory is usually optimistic.
     *
     * @param  array<array-key, Metric>  $found
     * @return array<string, Metric>
     */
    private function onEveryBucket(array $found, Horizon $horizon, MetricContext $context): array
    {
        $out = [];

        foreach ($horizon->buckets() as $bucket) {
            $out[$bucket] = $found[$bucket] ?? Metric::ok(Money::zero($context->reportingCurrency));
        }

        return $out;
    }
}
