<?php

declare(strict_types=1);

namespace App\Domain\Analytics\Kpi;

use App\Models\AccountingEntryLine;
use App\Models\Company;
use App\Models\Scopes\CompanyScope;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * Money the owner moved between two of their OWN companies, found in the ledger.
 *
 * ## Why this class exists
 *
 * Odoo books a transfer between two companies as two moves, one per company, through an
 * intercompany control account. Each move is correct on its own books, and each company read
 * alone is right: the paying company paid, the receiving company received. A reading that puts
 * both companies in one scope counts the movement twice, and which figure it lands in depends on
 * how the receiving company types that control account:
 *
 *   - receivable on one side, payable on the other — receivables 1,000 and payables 1,000
 *     where the group owes itself nothing, so working capital is grossed up by 2,000;
 *   - receivable on BOTH sides, the sister company carried as a debtor, which is an ordinary
 *     way to carry one — the receiving bank leg genuinely does settle a receivable, so
 *     `AccountingEntryLine::scopeFromCustomer()` counts it and combined collections read
 *     1,000.000 where no outside money arrived at all.
 *
 * The second is the worse of the two: a wrong collection figure, published under a caution that
 * promises internal transfers are not collections. Both were measured and both were pinned in
 * `Tests\Feature\Analytics\FinancialAccuracyTest` while the product only disclosed them. The
 * owner took the decision on 2026-12-19 and chose scope-aware elimination, which is this.
 *
 * ## What is detected
 *
 * A liquidity debit in one in-scope company against a liquidity credit of the SAME amount, the
 * SAME currency and the SAME accounting date in ANOTHER in-scope company of the SAME Odoo
 * connection. Nothing else: no amount-only match (two currencies whose numbers happen to agree
 * are not a pair) and never across connections (two unrelated businesses' transfers are not a
 * pair, and crossing that line would also be a hole in connection isolation).
 *
 * The rule is defined over the companies IN SCOPE, which is what makes it scope-aware without a
 * flag: a single company's reading cannot contain the far leg, so nothing matches and nothing is
 * eliminated. That is deliberate and a test forbids the alternative — from the receiving
 * company's own books that receipt is real, and a blanket suppression that emptied the
 * single-company reading too would be a worse answer, not a better one.
 *
 * ## The matching window: the same accounting date, and why
 *
 * `MATCH_WINDOW_DAYS` is 0 — the two legs must carry the same date. Three reasons, and the
 * constant is the one knob if the owner's own books ever contradict them:
 *
 *   1. Odoo posts both halves with the transfer's accounting date, and the mirror copies `date`
 *      off the line without deriving it, so nothing between Odoo and this query moves a leg.
 *   2. The only transfer the product's own fixture generator writes
 *      (`DemoDatasetGenerator`, "the classic double-count trap") puts both legs on one date, and
 *      there is no evidence anywhere in the mirror of a pair dated a day apart.
 *   3. A false positive here DELETES money from a published figure. Widening to a day either
 *      side triples the candidate pool per leg, and the shape it would start pairing is a
 *      genuine supplier payment in one company against a genuine customer receipt of the
 *      identical amount and currency in another — which would quietly drop a real collection.
 *      A missed elimination leaves a figure that is disclosed as not eliminated; a wrong
 *      elimination leaves a figure nobody can explain.
 *
 * The pairing below is written for any window rather than for zero, so widening it is a change
 * to the constant alone.
 *
 * ## What this does NOT claim
 *
 * It eliminates a cash transfer that mirrors exactly. It is not a consolidation: intercompany
 * trading — an invoice one company raises on another, a management fee, stock sold between them
 * — is untouched, and so is a transfer whose legs differ by a bank charge, land on different
 * dates, or cross a currency. A combined reading is still management aggregation, which is why
 * `intercompany_not_eliminated` stays on the payload.
 *
 * It is a heuristic over structure, because the discriminator is not in either move: the only
 * fact that would settle it is that the counterparty is another company in the same reading, and
 * the mirror holds no link between a company and its `res.partner`. If that link is ever
 * mirrored, this detector should demand partner corroboration as well, and it stops being a
 * heuristic.
 */
final class IntercompanyTransfers
{
    /**
     * How many days apart the two legs of one transfer may be dated. See the note above.
     */
    public const MATCH_WINDOW_DAYS = 0;

    /**
     * Memo, keyed by scope and window. One finance view asks for the same elimination five
     * times — collections, receivables, payables and each ageing bucket — and the answer cannot
     * change inside one request.
     *
     * @var array<string, array{liquidity: list<int>, counterparts: list<int>}>
     */
    private array $pairs = [];

    /**
     * The liquidity legs of every matched pair, for the FLOW figures.
     *
     * `collections` reads the receiving leg (a liquidity debit settling a receivable); the
     * paying leg is a credit and never reached that figure. Both are returned because the
     * elimination is of the transfer, not of one side of it.
     *
     * @return list<int> ledger line ids
     */
    public function liquidityLegs(MetricContext $context, ?CarbonImmutable $from, CarbonImmutable $to): array
    {
        return $this->matched($context, $from, $to)['liquidity'];
    }

    /**
     * The receivable and payable lines those legs were posted against, for the WORKING-CAPITAL
     * figures.
     *
     * Taken from the two matched moves themselves, which is what makes this an elimination of
     * the transfer and not of a balance that resembles it. Odoo posts one move per payment and
     * one per bank-statement line, so a move's non-liquidity side is the transfer's own
     * counterpart; a fixture can build a move that batches a transfer together with a customer
     * receipt, and on that shape this would take the receipt's receivable out too. The same
     * known limit is named on `scopeFromCustomer()` for the same reason.
     *
     * @return list<int> ledger line ids
     */
    public function counterpartLines(MetricContext $context, ?CarbonImmutable $from, CarbonImmutable $to): array
    {
        return $this->matched($context, $from, $to)['counterparts'];
    }

    /**
     * @return array{liquidity: list<int>, counterparts: list<int>}
     */
    private function matched(MetricContext $context, ?CarbonImmutable $from, CarbonImmutable $to): array
    {
        $ids = $context->companyIds;
        sort($ids);

        $key = implode(',', $ids).'|'.($from?->toDateString() ?? 'any').'|'.$to->toDateString();

        if (array_key_exists($key, $this->pairs)) {
            return $this->pairs[$key];
        }

        // One company cannot hold both legs of a transfer between two companies, and two companies of
        // two Odoo accounts are never a pair, so there is nothing to look for and no query to run.
        $companies = $this->withASisterInScope($ids);

        if ($companies === []) {
            return $this->pairs[$key] = ['liquidity' => [], 'counterparts' => []];
        }

        $legs = $this->candidateLegs($companies, $from, $to);

        if ($legs === []) {
            return $this->pairs[$key] = ['liquidity' => [], 'counterparts' => []];
        }

        return $this->pairs[$key] = $this->pairOff($legs);
    }

    /**
     * The companies of the scope that share their Odoo account with another one of it.
     *
     * @param  list<int>  $ids
     * @return list<int>
     */
    private function withASisterInScope(array $ids): array
    {
        if (count($ids) < 2) {
            return [];
        }

        return Company::query()->whereKey($ids)->pluck('odoo_connection_id', 'id')
            ->groupBy(static fn (mixed $connection): int => (int) $connection, preserveKeys: true)
            ->filter(static fn ($companies): bool => $companies->count() > 1)
            ->flatMap(static fn ($companies): array => $companies->keys()->all())
            ->map(intval(...))->sort()->values()->all();
    }

    /**
     * Liquidity legs in scope that have at least one mirror candidate.
     *
     * Asked once for the lines that received and once for those that paid. Each amount then stands
     * against one other, and the database can look it up. Asked together it compared every bank line
     * with every other of the account, which took minutes on two companies that share a currency.
     *
     * The `whereExists` is what keeps this cheap: without it every bank line in the period
     * would be read into PHP to be paired off, and on a real ledger that is most of the bank
     * journal. With it, only lines that genuinely have a counterpart somewhere in another
     * in-scope company come back, which on a ledger with no intercompany movement is nothing at
     * all. The exists clause cannot do the pairing itself — three debits against one credit
     * satisfy it three times and are one transfer — which is what `pairOff()` is for. That is
     * also why the elimination leaves here as a list of line ids rather than as a `NOT EXISTS`
     * the database could evaluate on its own: one debit to one credit is not a predicate on a
     * row. The list is as long as there are transfers in the window, which is a handful on any
     * real ledger and nothing on most.
     *
     * The subquery names its own `removed_at IS NULL`: raw column comparisons run under
     * `PresentInOdooScope`'s radar, and a bank line Odoo no longer has must not be allowed to
     * eliminate a collection that is still there.
     *
     * @param  list<int>  $companies
     * @return list<object{id: int, company_id: int, odoo_connection_id: int, move_odoo_id: int, date: string, currency: string, amount: string, side: string}>
     */
    private function candidateLegs(array $companies, ?CarbonImmutable $from, CarbonImmutable $to): array
    {
        $rows = $this->legsWithAMirror('debit', 'credit', $companies, $from, $to)
            ->concat($this->legsWithAMirror('credit', 'debit', $companies, $from, $to))
            ->unique('id')
            ->sortBy([['date', 'asc'], ['id', 'asc']]);

        $legs = [];

        foreach ($rows as $row) {
            $debit = (string) $row->debit;
            $credit = (string) $row->credit;
            $isDebit = bccomp($debit, '0', 6) > 0;

            $legs[] = (object) [
                'id' => (int) $row->id,
                'company_id' => (int) $row->company_id,
                'odoo_connection_id' => (int) $row->odoo_connection_id,
                'move_odoo_id' => (int) $row->move_odoo_id,
                'date' => CarbonImmutable::parse((string) $row->date)->toDateString(),
                'currency' => (string) $row->company_currency_code,
                'amount' => $isDebit ? $debit : $credit,
                'side' => $isDebit ? 'debit' : 'credit',
            ];
        }

        return $legs;
    }

    /**
     * The lines with an amount on one side that stands on the other side in a sister company.
     *
     * @param  list<int>  $companies
     * @return Collection<int, AccountingEntryLine>
     */
    private function legsWithAMirror(string $here, string $there, array $companies, ?CarbonImmutable $from, CarbonImmutable $to): Collection
    {
        return $this->liquidityQuery($companies)
            ->when(
                $from !== null,
                static fn (Builder $q): Builder => $q->where('date', '>=', $from->toDateString()),
            )
            ->where('date', '<=', $to->toDateString())
            ->where($here, '>', 0)
            ->whereExists(function ($sub) use ($here, $there, $companies): void {
                $sub->selectRaw('1')
                    ->from('accounting_entry_lines as mirror')
                    ->whereColumn('mirror.odoo_connection_id', 'accounting_entry_lines.odoo_connection_id')
                    ->whereColumn('mirror.company_id', '!=', 'accounting_entry_lines.company_id')
                    ->whereColumn('mirror.company_currency_code', 'accounting_entry_lines.company_currency_code')
                    ->whereColumn("mirror.{$there}", "accounting_entry_lines.{$here}")
                    ->whereIn('mirror.company_id', $companies)
                    ->where('mirror.move_state', 'posted')
                    ->whereIn('mirror.journal_type', ['bank', 'cash'])
                    ->whereIn('mirror.account_type', AccountingEntryLine::LIQUIDITY_TYPES)
                    ->whereNull('mirror.removed_at')
                    ->whereRaw($this->windowPredicate());
            })
            ->get(['id', 'company_id', 'odoo_connection_id', 'move_odoo_id', 'date', 'company_currency_code', 'debit', 'credit']);
    }

    /**
     * One debit to one credit, which the SQL cannot do for itself.
     *
     * Three outbound transfers of 1,000 on one day against one inbound 1,000 is one transfer and
     * two payments that are somebody else's business: the exists clause matches all four legs,
     * and eliminating all four would take two real movements out of the figures. So each credit
     * is spent once and each debit takes the nearest unspent credit inside the window.
     *
     * Deterministic by date then id, so the same ledger always eliminates the same lines and two
     * readings of one period cannot disagree. Where several candidates tie — which is the usual
     * case, since a tie means the same amount, currency and date — the amount eliminated is the
     * same whichever is chosen. Which COUNTERPART goes with it is not, in the one shape where
     * three or more companies are in scope and two of them received the same amount on the same
     * day against differently typed accounts: the total eliminated is right and 1,000 of it could
     * sit under receivables rather than payables. Nothing in the move distinguishes them, so the
     * alternative is not a better guess but an arbitrary one made twice.
     *
     * @param  list<object>  $legs
     * @return array{liquidity: list<int>, counterparts: list<int>}
     */
    private function pairOff(array $legs): array
    {
        /** @var array<string, array{debit: list<object>, credit: list<object>}> $groups */
        $groups = [];

        foreach ($legs as $leg) {
            // Amount, currency and connection must agree exactly, so they are the group; the
            // date is matched inside the group because the window may be wider than a day.
            $key = $leg->odoo_connection_id.'|'.$leg->currency.'|'.$leg->amount;
            $groups[$key] ??= ['debit' => [], 'credit' => []];
            $groups[$key][$leg->side][] = $leg;
        }

        $liquidity = [];
        $moves = [];

        foreach ($groups as $group) {
            $spent = [];

            foreach ($group['debit'] as $debit) {
                foreach ($group['credit'] as $index => $credit) {
                    if (isset($spent[$index])) {
                        continue;
                    }

                    // The far leg has to be ANOTHER of the owner's companies. A bank-to-cash
                    // transfer inside one company is a pair of liquidity lines too, and it is
                    // already excluded from collections by `scopeFromCustomer()` and must stay
                    // in the cash position — eliminating it here would be the double-count trap
                    // sprung from the other side.
                    if ($credit->company_id === $debit->company_id) {
                        continue;
                    }

                    if (! $this->withinWindow($debit->date, $credit->date)) {
                        continue;
                    }

                    $spent[$index] = true;
                    $liquidity[] = $debit->id;
                    $liquidity[] = $credit->id;
                    $moves[$debit->odoo_connection_id.'|'.$debit->company_id][] = $debit->move_odoo_id;
                    $moves[$credit->odoo_connection_id.'|'.$credit->company_id][] = $credit->move_odoo_id;

                    break;
                }
            }
        }

        return [
            'liquidity' => array_values(array_unique($liquidity)),
            'counterparts' => $moves === [] ? [] : $this->counterpartsOf($moves),
        ];
    }

    /**
     * The receivable and payable lines of the matched moves.
     *
     * Grouped by (connection, company) rather than asked one move at a time: a scope has a
     * handful of companies and a period can have many transfers, so this is a few `whereIn`s
     * instead of a disjunction per pair. All three key columns, because `move_odoo_id` is only
     * unique within one Odoo account — two connections can each hold a move 41.
     *
     * @param  array<string, list<int>>  $moves  "connection|company" => move ids
     * @return list<int>
     */
    private function counterpartsOf(array $moves): array
    {
        $ids = AccountingEntryLine::query()
            ->withoutGlobalScope(CompanyScope::class)
            ->posted()
            ->whereIn('account_type', [AccountingEntryLine::RECEIVABLE_TYPE, AccountingEntryLine::PAYABLE_TYPE])
            ->where(static function (Builder $query) use ($moves): void {
                foreach ($moves as $key => $moveIds) {
                    [$connectionId, $companyId] = array_map('intval', explode('|', $key));

                    $query->orWhere(static function (Builder $one) use ($connectionId, $companyId, $moveIds): void {
                        $one->where('odoo_connection_id', $connectionId)
                            ->where('company_id', $companyId)
                            ->whereIntegerInRaw('move_odoo_id', array_values(array_unique($moveIds)));
                    });
                }
            })
            ->pluck('id');

        return array_values(array_map('intval', $ids->all()));
    }

    /**
     * @param  list<int>  $companies
     * @return Builder<AccountingEntryLine>
     */
    private function liquidityQuery(array $companies): Builder
    {
        return AccountingEntryLine::query()
            ->withoutGlobalScope(CompanyScope::class)
            ->whereIn('company_id', $companies)
            ->posted()
            ->liquidity();
    }

    /**
     * The window as SQL, correlated to the outer line's own date.
     *
     * The bound is a class constant cast to int, never request text. At the shipped value of 0
     * this is date equality, written as an interval so that the constant is the only thing a
     * wider window has to change.
     */
    private function windowPredicate(): string
    {
        $days = (int) self::MATCH_WINDOW_DAYS;

        return sprintf(
            "mirror.date BETWEEN accounting_entry_lines.date - INTERVAL '%d days' AND accounting_entry_lines.date + INTERVAL '%d days'",
            $days,
            $days,
        );
    }

    private function withinWindow(string $left, string $right): bool
    {
        $days = (int) round(
            (CarbonImmutable::parse($left)->startOfDay()->getTimestamp()
                - CarbonImmutable::parse($right)->startOfDay()->getTimestamp()) / 86400
        );

        return abs($days) <= self::MATCH_WINDOW_DAYS;
    }
}
