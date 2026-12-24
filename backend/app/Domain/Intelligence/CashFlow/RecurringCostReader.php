<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\CashFlow;

use App\Domain\Access\Permissions;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\ExpenseBasis;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Business\ExpenseCategory;
use App\Domain\Business\ExpenseClassification;
use App\Domain\Intelligence\Grain;
use App\Domain\Money\CurrencyConverter;
use App\Domain\Money\MissingExchangeRateException;
use App\Domain\Money\Money;
use App\Models\AccountingEntryLine;
use App\Models\Scopes\CompanyScope;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Costs that have repeated often enough and regularly enough to be worth expecting again.
 *
 * V3 §35 lists recurring expenses among the inputs and this platform has no record of one: nothing
 * in Odoo's accounting models says "this is the rent", and §26's expense classification maps
 * accounts to categories without saying anything about cadence. So a recurring cost here is
 * **inferred from the ledger's own history** and labelled `assumed` for exactly that reason. It is
 * the only figure in this module that is not on a document, and it is kept in a layer of its own so
 * that no closing balance mixes it into the record-based figures silently.
 *
 * ## What a series is
 *
 * One company, one expense account, one partner. The amounts on each date are summed first, so a
 * rent split across two lines is one occurrence rather than two, and a series is then the sequence
 * of those dates. A null partner is its own series rather than being folded in with the named ones:
 * a utility bill posted without a partner is a real recurring cost, and merging it with the rent on
 * the same account would produce a sequence that is regular in neither.
 *
 * ## Four conditions, all of them required
 *
 * At least `MIN_OCCURRENCES` dates, so there are three intervals to judge. Every interval inside one
 * of `Cadence`'s bands, not the average of them — an average hides the series that arrived monthly
 * for a year and then twice in a week. The last occurrence no more than `Cadence::staleAfterDays()`
 * ago, because a cost that has stopped is not a cost. And a successful conversion into the reporting
 * currency, dated at the last occurrence: no rate, no figure, never a fallback of 1.0.
 *
 * ## The amount
 *
 * The median of what was actually charged, in the company's own currency, converted once at the rate
 * that governed the most recent occurrence. The median rather than the latest because one unusual
 * month would otherwise propagate across the whole horizon; the latest is published beside it so a
 * reader can see a rent that has gone up. Where the two disagree by more than
 * `VARIES_BY_PERCENT` the series is flagged as varying, because a "monthly cost" whose amount moves
 * by half is a cadence somebody can rely on and a figure nobody can.
 *
 * ## What is deliberately not projected
 *
 * A series whose next expected date has already passed without a record is **not** put in the first
 * bucket, which is where this module puts an overdue receivable. The two look alike and are not: an
 * overdue receivable is a recorded debt whose residual proves it is unpaid, while a missing
 * occurrence is not recorded at all, and whether it was paid in cash, recorded differently or simply
 * not synced yet is something the mirror cannot say. Putting money in a bucket on that guess would
 * stack a second assumption on top of the first. The date and the amount are reported instead, so a
 * reader who believes the bill is coming can add it themselves.
 */
final class RecurringCostReader
{
    /** Two years of history. Enough for three yearly occurrences to be impossible, which is why yearly needs four. */
    public const LOOKBACK_MONTHS = 24;

    /** Three intervals. Two is a coincidence and one is a pair of dates. */
    public const MIN_OCCURRENCES = 4;

    /** Beyond this gap between the median and the latest charge, the amount is called varying. */
    public const VARIES_BY_PERCENT = 20;

    /** What every figure in this class was measured from, carried on the figure itself. */
    private const BASIS = 'Inferred from how often this cost has repeated in the ledger. No record '
        .'in Odoo says it recurs, and nothing here is on a document.';

    private const BASIS_AR = 'مستنتَج من تكرار هذه التكلفة في القيود. ولا يوجد في أودو سجل يقول '
        .'إنها متكرّرة، ولا شيء هنا على مستند.';

    public function __construct(private readonly CurrencyConverter $converter) {}

    /**
     * Every recurring cost in scope, with what it is expected to cost and when.
     *
     * @param  list<string>  $taxes  the entries, as account and number, that are a tax the statement knows the next period of by itself
     * @return array{
     *     series: list<array<string, mixed>>,
     *     buckets: array<string, Metric>,
     *     total: Metric,
     *     of_unknown_kind: Metric,
     *     expected_before_the_as_of_date: Metric,
     *     irregular: int,
     * }
     */
    public function schedule(MetricContext $context, Horizon $horizon, array $taxes = []): array
    {
        if (! $context->can(Permissions::FINANCE_VIEW_EXPENSES)) {
            return $this->withheld(
                $horizon,
                Unavailable::NOT_PERMITTED,
                'Recurring costs are read from the expense ledger, which needs the expenses permission.',
                'تُقرأ التكاليف المتكررة من دفتر المصروفات، ويحتاج ذلك إلى صلاحية «عرض المصروفات».',
            );
        }

        $series = [];
        $irregular = 0;
        // Postings of unknown kind behind the series that fall due, in each bucket and in the whole window.
        $unknown = [];
        $unknownKind = 0;
        $buckets = array_fill_keys($horizon->buckets(), Money::zero($context->reportingCurrency));
        $ofUnknownKind = $buckets;
        $missed = Money::zero($context->reportingCurrency);
        $broken = null;

        foreach ($this->candidates($context, $horizon, $taxes) as $candidate) {
            $dates = array_map(
                static fn (string $date): CarbonImmutable => CarbonImmutable::parse($date),
                explode(',', (string) $candidate->dates),
            );

            if (count($dates) < self::MIN_OCCURRENCES) {
                continue;
            }

            $cadence = Cadence::of($this->intervals($dates));

            if ($cadence === null) {
                $irregular++;

                continue;
            }

            $last = $dates[count($dates) - 1];

            if ((int) $last->diffInDays($horizon->from) > Cadence::staleAfterDays($cadence)) {
                continue;
            }

            try {
                $amount = $this->converter->convertRaw(
                    (string) $candidate->median_amount,
                    (string) $candidate->company_currency_code,
                    $context->reportingCurrency,
                    $last,
                    (int) $candidate->company_id,
                    (int) $candidate->odoo_connection_id,
                );
                $latest = $this->converter->convertRaw(
                    (string) $candidate->last_amount,
                    (string) $candidate->company_currency_code,
                    $context->reportingCurrency,
                    $last,
                    (int) $candidate->company_id,
                    (int) $candidate->odoo_connection_id,
                );
            } catch (MissingExchangeRateException) {
                // One series nobody can value makes the assumed layer unavailable rather than
                // smaller. An assumed outflow short of one of its costs is not a cautious estimate.
                $broken ??= Unavailable::MISSING_EXCHANGE_RATE;

                continue;
            }

            [$due, $skipped] = $this->occurrences($last, $cadence, $horizon);
            // An account said to be of a kind part of the way through has postings of both sorts: what
            // it will be charged with next is what it was charged with last.
            $untold = $candidate->last_is_untold ? max(1, (int) $candidate->{ExpenseBasis::UNKNOWN}) : 0;

            foreach ($due as $bucket => $count) {
                $buckets[$bucket] = $buckets[$bucket]->plus($amount->multipliedBy($count));
                $unknown[$bucket] = ($unknown[$bucket] ?? 0) + $untold;
                $ofUnknownKind[$bucket] = $untold === 0 ? $ofUnknownKind[$bucket] : $ofUnknownKind[$bucket]->plus($amount->multipliedBy($count));
            }

            $unknownKind += $due === [] ? 0 : $untold;
            $missed = $missed->plus($amount->multipliedBy($skipped));

            $series[] = [
                'company_id' => (int) $candidate->company_id,
                'account_code' => $candidate->account_code,
                'account_name' => $candidate->account_name,
                'partner_name' => $candidate->partner_name,
                'cadence' => $cadence,
                'cadence_label' => Cadence::labels()[$cadence],
                'period_days' => Cadence::periodDays($cadence),
                'occurrences' => count($dates),
                'first_seen' => $dates[0]->toDateString(),
                'last_seen' => $last->toDateString(),
                'amount' => $amount->rounded()->toDecimalString(),
                'last_amount' => $latest->rounded()->toDecimalString(),
                'varies' => $this->varies($amount, $latest),
                'kind_is_known' => $untold === 0,
                'currency' => $context->reportingCurrency,
                'expected_in_window' => array_sum($due),
                'expected_before_the_as_of_date' => $skipped,
                'stratum' => Stratum::ASSUMED,
            ];
        }

        if ($broken !== null) {
            return $this->withheld(
                $horizon,
                $broken,
                'A recurring cost could not be valued in the reporting currency, so the assumed '
                    .'outflow would be short by whatever it costs.',
                'تعذّر تحويل إحدى التكاليف المتكررة إلى عملة التقرير، فلو احتُسبت المدفوعات المفترضة لنقصت بمقدارها.',
            );
        }

        $figures = [];

        foreach ($buckets as $bucket => $money) {
            $figures[$bucket] = self::estimate($money, $unknown[$bucket] ?? 0);
        }

        return [
            'series' => $series,
            'buckets' => $figures,
            'total' => self::estimate(array_reduce(
                $buckets,
                static fn (Money $carry, Money $m): Money => $carry->plus($m),
                Money::zero($context->reportingCurrency),
            ), $unknownKind),
            // The part of that total whose kind of expense is not known, so that it can stand by itself.
            'of_unknown_kind' => self::estimate(array_reduce(
                $ofUnknownKind,
                static fn (Money $carry, Money $m): Money => $carry->plus($m),
                Money::zero($context->reportingCurrency),
            ), $unknownKind),
            'expected_before_the_as_of_date' => self::estimate($missed),
            'irregular' => $irregular,
        ];
    }

    /**
     * Every figure this class publishes is an estimate, and says what it was estimated from.
     *
     * @param  int  $unknown  postings behind it whose kind of expense is not known: one of them may be a
     *                        charge nobody pays
     */
    private static function estimate(Money $money, int $unknown = 0): Metric
    {
        $figure = Metric::estimated($money, self::BASIS, basisAr: self::BASIS_AR);

        return $unknown === 0 ? $figure : $figure->doubted(
            'It is not known what kind of expense some of these costs are. They are counted, although one of them may be depreciation, which nobody pays.',
            'لا يُعرف ما نوع المصروف في بعض هذه التكاليف. وهي محسوبة هنا، وقد يكون منها إهلاك لا يدفعه أحد.',
            [ExpenseBasis::UNKNOWN => $unknown],
        );
    }

    /**
     * Expense history grouped into candidate series, one row each.
     *
     * The dates come back as one ordered, comma-separated string rather than as a row per
     * occurrence, so that a company with two years of weekly costs is a few dozen rows rather than
     * a few thousand. Cost of sales is excluded: it moves with what was sold rather than on a
     * cadence, and `operatingExpenses` excludes it for the same reason. Depreciation is excluded as
     * well: it is charged every month and paid never. So is an entry that somebody said is a tax,
     * where the statement names the next period of that tax: it would be there twice. A posting whose
     * kind is not known stays in, and the figure says so.
     *
     * @param  list<string>  $taxes
     * @return Collection<int, object>
     */
    private function candidates(MetricContext $context, Horizon $horizon, array $taxes)
    {
        $since = $horizon->from->subMonths(self::LOOKBACK_MONTHS)->toDateString();

        $paid = AccountingEntryLine::whereKindIsNot(
            AccountingEntryLine::query()
                ->withoutGlobalScope(CompanyScope::class)
                ->whereIn('company_id', $context->companyIds)
                ->posted()
                ->expense(),
            [...AccountingEntryLine::COGS_TYPES, AccountingEntryLine::DEPRECIATION_TYPE],
        );
        // Known by now to be one of those, whatever its earlier postings were taken for.
        $paid->whereNotExists(static fn ($said) => $said->selectRaw('1')->from('expense_kind_classifications as said')
            ->whereColumn('said.company_id', 'accounting_entry_lines.company_id')
            ->whereColumn('said.accounting_account_id', 'accounting_entry_lines.accounting_account_id')
            ->whereNull('accounting_entry_lines.account_type')
            ->where('said.state', 'approved')->whereNull('said.valid_to')
            ->whereIn('said.kind', [...AccountingEntryLine::COGS_TYPES, AccountingEntryLine::DEPRECIATION_TYPE]));
        // What the books do not call depreciation and somebody here did.
        ExpenseClassification::constrain($paid, 'accounting_entry_lines', [ExpenseCategory::DEPRECIATION], negate: true);
        $ofUnknownKind = ExpenseBasis::UNKNOWN;

        $perDate = $paid
            ->whereBetween('date', [$since, $horizon->from->toDateString()])
            ->when($taxes !== [], static fn ($lines) => $lines->whereNotIn(DB::raw("odoo_connection_id || ':' || move_odoo_id"), $taxes))
            ->selectRaw('company_id, odoo_connection_id, company_currency_code, account_odoo_id,
                COALESCE(partner_odoo_id, 0) as partner_key, date,
                SUM(debit - credit) as amount, '.ExpenseBasis::columns('accounting_entry_lines')[$ofUnknownKind].' as '.$ofUnknownKind)
            ->groupBy('company_id', 'odoo_connection_id', 'company_currency_code',
                'account_odoo_id', 'partner_key', 'date')
            // A credit note or a correction can leave a date summing to nothing or less. It is not
            // an occurrence of a cost, and counting it as one breaks the interval sequence around it.
            ->havingRaw('SUM(debit - credit) > 0')
            ->toBase();

        return DB::query()
            ->fromSub($perDate, 'o')
            ->leftJoin('accounting_accounts as a', function ($join): void {
                $join->on('a.odoo_id', '=', 'o.account_odoo_id')
                    ->on('a.odoo_connection_id', '=', 'o.odoo_connection_id');
            })
            ->leftJoin('partners as p', function ($join): void {
                $join->on('p.odoo_id', '=', 'o.partner_key')
                    ->on('p.odoo_connection_id', '=', 'o.odoo_connection_id');
            })
            ->selectRaw("o.company_id, o.odoo_connection_id, o.company_currency_code,
                a.code as account_code, a.name as account_name, p.name as partner_name,
                COUNT(*) as occurrences,
                STRING_AGG(o.date::text, ',' ORDER BY o.date) as dates,
                (PERCENTILE_CONT(0.5) WITHIN GROUP (ORDER BY o.amount))::numeric(20,6) as median_amount,
                (ARRAY_AGG(o.amount ORDER BY o.date DESC))[1] as last_amount,
                (ARRAY_AGG(o.{$ofUnknownKind} > 0 ORDER BY o.date DESC))[1] as last_is_untold,
                SUM(o.{$ofUnknownKind}) as {$ofUnknownKind}")
            ->groupBy('o.company_id', 'o.odoo_connection_id', 'o.company_currency_code',
                'o.account_odoo_id', 'o.partner_key', 'a.code', 'a.name', 'p.name')
            ->havingRaw('COUNT(*) >= '.self::MIN_OCCURRENCES)
            ->get();
    }

    /**
     * Days between consecutive occurrences.
     *
     * @param  list<CarbonImmutable>  $dates
     * @return list<int>
     */
    private function intervals(array $dates): array
    {
        $intervals = [];

        for ($i = 1, $n = count($dates); $i < $n; $i++) {
            $intervals[] = (int) $dates[$i - 1]->diffInDays($dates[$i]);
        }

        return $intervals;
    }

    /**
     * Where the next occurrences fall, stepping forward from the last one that was recorded.
     *
     * Because the first step is taken from the most recent *record*, no projected date can coincide
     * with a bill already on the payables schedule. That is the whole of this module's defence
     * against counting a recurring cost twice, and it is structural rather than a tolerance window:
     * there is nothing to reconcile, because the projection begins after the records end.
     *
     * @return array{0: array<string, int>, 1: int} bucket key → how many fall in it, and how many
     *                                              fell before the statement begins
     */
    private function occurrences(CarbonImmutable $last, string $cadence, Horizon $horizon): array
    {
        $period = Cadence::periodDays($cadence);
        $buckets = [];
        $skipped = 0;
        $cursor = $last->addDays($period);
        $end = $horizon->to();
        $first = $horizon->from;

        while ($cursor <= $end) {
            if ($cursor < $first) {
                $skipped++;
            } else {
                $bucket = Grain::bucketStart($horizon->grain, $cursor)->toDateString();
                $buckets[$bucket] = ($buckets[$bucket] ?? 0) + 1;
            }

            $cursor = $cursor->addDays($period);
        }

        return [$buckets, $skipped];
    }

    /** Whether the most recent charge is far enough from the typical one to be worth saying. */
    private function varies(Money $median, Money $latest): bool
    {
        if ($median->isZero()) {
            return ! $latest->isZero();
        }

        $gap = $latest->minus($median)->abs()->amount
            ->dividedBy($median->abs()->amount, 6, RoundingMode::HalfUp);

        return $gap->compareTo(BigDecimal::of(self::VARIES_BY_PERCENT)->dividedBy(100, 6)) > 0;
    }

    /**
     * @return array{series: list<array<string, mixed>>, buckets: array<string, Metric>, total: Metric, of_unknown_kind: Metric, expected_before_the_as_of_date: Metric, irregular: int}
     */
    private function withheld(Horizon $horizon, string $reason, string $detail, string $detailAr): array
    {
        $metric = Metric::unavailable($reason, $detail, detailAr: $detailAr);

        return [
            'series' => [],
            'buckets' => array_fill_keys($horizon->buckets(), $metric),
            'total' => $metric,
            'of_unknown_kind' => $metric,
            'expected_before_the_as_of_date' => $metric,
            'irregular' => 0,
        ];
    }
}
