<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Receivables;

use App\Domain\Access\Permissions;
use App\Domain\Analytics\Kpi\CounterpartyKey;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Kpi\PartnerIdentity;
use App\Domain\Analytics\Support\Unavailable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * How long a customer actually takes to pay.
 *
 * Measured from the accounting records, not inferred from anything. For every customer invoice
 * that is fully settled, the settlement date is the date of the last reconciliation that
 * closed it — Odoo's own `max_date` on the partial reconciliation — and the delay is that date
 * minus the invoice's due date. Nothing here reads a payment's own date and guesses which
 * invoice it was for.
 *
 * Three distinctions the figures depend on.
 *
 * An invoice that is still open has no settlement date, so it is counted as unmeasured rather
 * than as paid late. A customer sitting on six months of unpaid invoices will show a short
 * average and a large open balance; the two are reported together for that reason.
 *
 * An invoice settled by a credit note was not paid. The counterpart of each reconciliation is
 * checked for a bank or cash journal, and an invoice closed without one is counted apart.
 *
 * An invoice with no due date cannot produce a delay. Odoo leaves the field empty when there
 * is no payment term, and measuring from the invoice date instead would quietly turn "due on
 * receipt" into a policy nobody set.
 *
 * WHAT THIS IS NOT. It is a record of when invoices were settled. It is not a credit score, a
 * risk rating, or a prediction, and nothing in this class produces one. The caveat travels
 * with every answer so that it reaches the screen rather than staying in the source.
 */
final class PaymentBehaviour
{
    /** Below this many settled invoices an average says more about luck than about habit. */
    public const MIN_INVOICES = 3;

    private const CAVEAT = 'Settlement dates recorded in the ledger, not a credit assessment. Open invoices are not counted as late, and invoices closed by a credit note are counted apart.';

    private const CAVEAT_AR = 'تواريخ سداد مسجَّلة في القيود، وليست تقييمًا ائتمانيًا. الفواتير المفتوحة لا تُحسب متأخرة، والفواتير التي أُغلقت بإشعار دائن تُحسب على حدة.';

    public function __construct(private readonly PartnerIdentity $partners) {}

    /**
     * The customer identity on `invoices as i`: the pair, as a token.
     *
     * A method rather than a constant because it interpolates into a heredoc-style `selectRaw`
     * beside other `i.` columns, and spelling it twice is how two places end up grouping on
     * different things.
     */
    private static function identity(): string
    {
        return "i.odoo_connection_id || '".CounterpartyKey::SEPARATOR."' || "
            .'COALESCE(i.commercial_partner_odoo_id, i.partner_odoo_id)';
    }

    /**
     * One customer's settlement history.
     *
     * @return array<string, mixed>
     */
    public function forCustomer(MetricContext $context, CounterpartyKey $identity): array
    {
        if (($guard = $this->guard($context)) !== null) {
            return $guard;
        }

        $row = $this->aggregate($context->companyIds, $identity)->first();
        $unmeasured = $this->unmeasured($context->companyIds, $identity);

        return $this->present($row, $unmeasured);
    }

    /**
     * The slowest payers first, for the customer list.
     *
     * Only customers with enough settled invoices to average appear; the rest are counted in
     * `excluded_too_few` so the ranking cannot be mistaken for the whole customer base.
     *
     * @return array<string, mixed>
     */
    public function ranking(MetricContext $context, int $limit = 20): array
    {
        if (($guard = $this->guard($context)) !== null) {
            return [...$guard, 'rows' => [], 'minimum_invoices' => self::MIN_INVOICES, 'excluded_too_few' => 0];
        }

        $rows = $this->aggregate($context->companyIds);
        $enough = $rows->filter(fn ($row): bool => (int) $row->invoices >= self::MIN_INVOICES);
        $profiles = $this->partners->profilesFor(
            $enough->pluck('identity')->map(fn ($value): string => (string) $value)->all(),
            $context->companyIds,
        );

        $ranked = $enough
            ->sortByDesc(fn ($row): float => (float) $row->average_days)
            ->take($limit)
            ->map(function ($row) use ($profiles): array {
                $identity = (string) $row->identity;

                return [
                    'id' => $identity,
                    'name' => $profiles[$identity]['name'] ?? null,
                    'invoices' => (int) $row->invoices,
                    'average_days' => $this->round($row->average_days),
                    'median_days' => $this->round($row->median_days),
                    'worst_days' => (int) $row->worst_days,
                    'on_time' => (int) $row->on_time,
                    'late' => (int) $row->invoices - (int) $row->on_time,
                ];
            })
            ->values()
            ->all();

        return [
            'state' => 'ok',
            'reason' => null,
            'rows' => $ranked,
            'minimum_invoices' => self::MIN_INVOICES,
            'excluded_too_few' => $rows->count() - $enough->count(),
            'caveat' => self::CAVEAT,
            'caveat_ar' => self::CAVEAT_AR,
        ];
    }

    /**
     * How late each company's customers pay, as one distribution rather than per customer.
     *
     * The cash flow forecast (V3 §35) needs a company's habit, not a customer's: it moves every
     * open invoice's due date by the same measured delay, because attaching a per-customer delay to
     * a per-customer invoice would multiply a small sample by a small sample and publish the
     * product as a date. Three settled invoices are enough to say something about one customer's
     * habit; they are nowhere near enough to date that customer's next payment to the day.
     *
     * Three percentiles rather than one, because §35 asks for optimistic, base and conservative
     * scenarios and this is the only place in the question where a range can be *measured* instead
     * of invented. The quartiles are this company's own settled invoices: a quarter of them were
     * settled by the first figure, half by the second, three quarters by the third.
     *
     * Every figure is rounded **up** to a whole day. A delay is a wait, and rounding a wait down is
     * the one direction that flatters a cash forecast — the same reasoning that rounds a supplier's
     * lead time up in Smart Reorder. It applies to the optimistic quartile too: prudence in both
     * directions is a floor on optimism rather than a bias.
     *
     * Same `settlements()` as everything else here, so there is one definition of "when did they
     * pay" and not a second one written for the forecast.
     *
     * @return array<int, array{
     *     invoices: int, sufficient: bool, median_days: ?int, optimistic_days: ?int,
     *     conservative_days: ?int, average_days: ?string, on_time: int, late: int
     * }> keyed by company id; a company with no settled invoices is absent
     */
    public function delayByCompany(MetricContext $context): array
    {
        if ($this->guard($context) !== null) {
            return [];
        }

        $rows = DB::query()
            ->fromSub($this->settlements($context->companyIds), 's')
            ->where('payment_links', '>', 0)
            ->selectRaw('company_id,
                COUNT(*) as invoices,
                AVG(settled_on - invoice_date_due) as average_days,
                PERCENTILE_CONT(0.25) WITHIN GROUP (ORDER BY settled_on - invoice_date_due) as optimistic_days,
                PERCENTILE_CONT(0.5) WITHIN GROUP (ORDER BY settled_on - invoice_date_due) as median_days,
                PERCENTILE_CONT(0.75) WITHIN GROUP (ORDER BY settled_on - invoice_date_due) as conservative_days,
                COUNT(*) FILTER (WHERE settled_on <= invoice_date_due) as on_time')
            ->groupBy('company_id')
            ->get();

        $out = [];

        foreach ($rows as $row) {
            $invoices = (int) $row->invoices;
            $enough = $invoices >= self::MIN_INVOICES;

            $out[(int) $row->company_id] = [
                'invoices' => $invoices,
                'sufficient' => $enough,
                // Withheld below the minimum rather than shown small: a forecast that moved every
                // invoice by a delay read off two settlements would be precise about nothing.
                'median_days' => $enough ? $this->wholeDays($row->median_days) : null,
                'optimistic_days' => $enough ? $this->wholeDays($row->optimistic_days) : null,
                'conservative_days' => $enough ? $this->wholeDays($row->conservative_days) : null,
                'average_days' => $enough ? $this->round($row->average_days) : null,
                'on_time' => (int) $row->on_time,
                'late' => $invoices - (int) $row->on_time,
            ];
        }

        return $out;
    }

    /**
     * @param  list<int>  $companyIds
     * @return Collection<int, object>
     */
    private function aggregate(array $companyIds, ?CounterpartyKey $identity = null)
    {
        $settlements = $this->settlements($companyIds, $identity);

        return DB::query()
            ->fromSub($settlements, 's')
            ->where('payment_links', '>', 0)
            ->selectRaw('identity,
                COUNT(*) as invoices,
                AVG(settled_on - invoice_date_due) as average_days,
                PERCENTILE_CONT(0.5) WITHIN GROUP (ORDER BY settled_on - invoice_date_due) as median_days,
                MIN(settled_on - invoice_date_due) as best_days,
                MAX(settled_on - invoice_date_due) as worst_days,
                COUNT(*) FILTER (WHERE settled_on <= invoice_date_due) as on_time')
            ->groupBy('identity')
            ->get();
    }

    /**
     * Fully settled customer invoices, with the date the last reconciliation closed them.
     *
     * The receivable line of the invoice is one side of each reconciliation; the other side
     * is read back to learn whether it came from a payment journal.
     *
     * @param  list<int>  $companyIds
     */
    private function settlements(array $companyIds, ?CounterpartyKey $identity = null): Builder
    {
        $counterpart = 'CASE WHEN r.debit_move_line_odoo_id = l.odoo_id
            THEN r.credit_move_line_odoo_id ELSE r.debit_move_line_odoo_id END';

        return DB::table('invoices as i')
            ->join('accounting_entry_lines as l', function ($join): void {
                $join->on('l.invoice_id', '=', 'i.id')
                    ->where('l.account_type', '=', 'asset_receivable');
            })
            /*
             * Both of these walk Odoo ids, and an Odoo id is only unique within its own account.
             *
             * `accounting_reconciliations` and `accounting_entry_lines` are each unique on
             * `(odoo_connection_id, odoo_id)`, so two connected accounts number their journal
             * items from one and collide by construction. Matching on the id alone let a
             * reconciliation in one account settle an invoice in another: `MAX(r.max_date)`
             * would take the foreign settlement date and `payment_links` would count the foreign
             * bank line, which is days-to-pay — a financial figure, and §58 forbids fabricating
             * one. Scoping the invoices alone does not help, because the join reaches past them.
             *
             * The direction pair stays grouped. `on(...)->orOn(...)` beside a third `on` would
             * read as `a OR (b AND c)` under SQL precedence, which scopes one direction and
             * leaves the other open — the nested closure keeps it `(a OR b) AND c`.
             */
            ->join('accounting_reconciliations as r', function ($join): void {
                $join->on(function ($either): void {
                    $either->on('r.debit_move_line_odoo_id', '=', 'l.odoo_id')
                        ->orOn('r.credit_move_line_odoo_id', '=', 'l.odoo_id');
                })->on('r.odoo_connection_id', '=', 'l.odoo_connection_id');
            })
            ->leftJoin('accounting_entry_lines as cp', function ($join) use ($counterpart): void {
                $join->whereRaw("cp.odoo_id = {$counterpart}")
                    ->on('cp.odoo_connection_id', '=', 'l.odoo_connection_id');
            })
            ->whereIn('i.company_id', $companyIds)
            ->where('i.move_type', 'out_invoice')
            ->where('i.state', 'posted')
            ->whereNotNull('i.invoice_date_due')
            // Fully settled. A partially paid invoice has no settlement date yet, and dating
            // it from the first instalment would reward a customer who paid a tenth on time.
            ->where('i.amount_residual', '=', 0)
            ->whereNull('i.removed_at')
            ->whereNull('l.removed_at')
            ->whereNull('r.removed_at')
            /*
             * The identity is the PAIR, not the commercial Odoo id. The joins above were already
             * scoped by connection — that was an earlier fix, and the comment on them explains
             * why a foreign reconciliation settling a local invoice fabricates a days-to-pay
             * figure. The grouping key beside them was not: two accounts' partner 42 averaged
             * into one settlement record, so one business's punctuality was published as the
             * other's. Same column, same account, different mistake.
             */
            ->when($identity !== null, fn ($q) => $q->whereRaw(self::identity().' = ?', [(string) $identity]))
            ->selectRaw('i.id as invoice_id,
                i.company_id,
                '.self::identity()." as identity,
                i.invoice_date_due,
                MAX(r.max_date) as settled_on,
                COUNT(*) FILTER (WHERE cp.journal_type IN ('bank', 'cash')) as payment_links")
            // The company is grouped alongside the invoice id, which already determines it, so
            // this adds a column for `delayByCompany()` without splitting a row for `aggregate()`.
            ->groupBy('i.id', 'i.company_id', 'identity', 'i.invoice_date_due');
    }

    /**
     * The invoices that could not be measured, by the reason they could not.
     *
     * @param  list<int>  $companyIds
     * @return array<string, int>
     */
    private function unmeasured(array $companyIds, ?CounterpartyKey $identity = null): array
    {
        $base = DB::table('invoices as i')
            ->whereIn('i.company_id', $companyIds)
            ->where('i.move_type', 'out_invoice')
            ->where('i.state', 'posted')
            ->whereNull('i.removed_at')
            ->when($identity !== null, fn ($q) => $q->whereRaw(self::identity().' = ?', [(string) $identity]));

        /*
         * `closed_and_dated` is counted, not inferred.
         *
         * It used to be `total - still_open - no_due_date`, which treats the two buckets as
         * disjoint — and an invoice that is both open AND undated satisfies both predicates, so
         * it was subtracted twice. `no_reconciliation_in_mirror` was then short by the number of
         * such invoices and clamped at zero: the bucket whose whole job is to surface a
         * synchronisation gap was the one hiding it.
         */
        $row = (clone $base)->selectRaw('
            COUNT(*) FILTER (WHERE i.amount_residual <> 0) as still_open,
            COUNT(*) FILTER (WHERE i.invoice_date_due IS NULL) as no_due_date,
            COUNT(*) FILTER (WHERE i.amount_residual = 0 AND i.invoice_date_due IS NOT NULL) as closed_and_dated,
            COUNT(*) as total')->first();

        $settled = DB::query()
            ->fromSub($this->settlements($companyIds, $identity), 's')
            ->selectRaw('COUNT(*) as measured, COUNT(*) FILTER (WHERE payment_links = 0) as without_payment')
            ->first();

        $closed = (int) ($row->closed_and_dated ?? 0);

        return [
            'still_open' => (int) ($row->still_open ?? 0),
            'no_due_date' => (int) ($row->no_due_date ?? 0),
            'settled_without_payment' => (int) ($settled->without_payment ?? 0),
            // Closed, dated, and yet no reconciliation reached the mirror. Reporting it as
            // nothing to measure would hide a synchronisation gap behind a clean average.
            'no_reconciliation_in_mirror' => max(0, $closed - (int) ($settled->measured ?? 0)),
        ];
    }

    /**
     * @param  array<string, int>  $unmeasured
     * @return array<string, mixed>
     */
    private function present(?object $row, array $unmeasured): array
    {
        $invoices = (int) ($row->invoices ?? 0);

        return [
            'state' => 'ok',
            'reason' => null,
            'invoices_measured' => $invoices,
            'minimum_invoices' => self::MIN_INVOICES,
            // Below the minimum the measurements are still shown; the averages are not, so
            // nobody reads a habit out of two invoices.
            'sufficient' => $invoices >= self::MIN_INVOICES,
            'average_days' => $invoices >= self::MIN_INVOICES ? $this->round($row?->average_days) : null,
            'median_days' => $invoices >= self::MIN_INVOICES ? $this->round($row?->median_days) : null,
            'best_days' => $invoices > 0 ? (int) $row->best_days : null,
            'worst_days' => $invoices > 0 ? (int) $row->worst_days : null,
            'on_time' => $invoices > 0 ? (int) $row->on_time : 0,
            'late' => $invoices > 0 ? $invoices - (int) $row->on_time : 0,
            'unmeasured' => $unmeasured,
            'caveat' => self::CAVEAT,
            'caveat_ar' => self::CAVEAT_AR,
        ];
    }

    /** @return array<string, mixed>|null */
    private function guard(MetricContext $context): ?array
    {
        $reason = match (true) {
            ! $context->hasCompanies() => Unavailable::NO_COMPANY_IN_SCOPE,
            ! $context->can(Permissions::FINANCE_VIEW_RECEIVABLES) => Unavailable::NOT_PERMITTED,
            default => null,
        };

        return $reason === null ? null : [
            'state' => 'unavailable',
            'reason' => $reason,
            'invoices_measured' => 0,
            'sufficient' => false,
            'average_days' => null,
            'median_days' => null,
            'best_days' => null,
            'worst_days' => null,
            'on_time' => 0,
            'late' => 0,
            'unmeasured' => [],
            'caveat' => self::CAVEAT,
            'caveat_ar' => self::CAVEAT_AR,
        ];
    }

    private function round(mixed $value): ?string
    {
        return $value === null ? null : number_format((float) $value, 1, '.', '');
    }

    /**
     * A measured delay as a whole number of days, never rounded towards today.
     *
     * A negative delay — settled before it was due — is kept as it is. Flooring it at nought would
     * turn a company whose customers pay early into one whose customers pay on the day, which is a
     * different and worse forecast.
     */
    private function wholeDays(mixed $value): ?int
    {
        return $value === null ? null : (int) ceil((float) $value);
    }
}
