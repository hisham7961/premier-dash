<?php

declare(strict_types=1);

namespace App\Domain\Reporting\Statements;

use App\Domain\Analytics\Support\Freshness;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Money\Money;
use App\Models\AccountingEntryLine;
use App\Models\Company;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * One company's bank and cash journals at the end of a span: what the ledger says each one holds,
 * and what has gone through it that nothing has been matched to yet.
 *
 * **None of this is a bank statement.** The comparison every accountant wants is the financial audit's,
 * which reads the statements entered in Odoo. Here it is answered as missing, by name, on every
 * journal, and there is no column that could hold a statement's figure by mistake.
 */
final class LiquidityJournals
{
    private const JOURNAL_TYPES = ['bank', 'cash'];

    /**
     * @return array{
     *     state: string, reason_code: ?string, reason: ?string, reason_ar: ?string, currency: ?string,
     *     journals: list<array<string, mixed>>, what_this_is: array{en: string, ar: string}
     * }
     */
    public function of(Company $company, string $from, string $to): array
    {
        $books = StatementBooks::of($company, $from, $to, balances: true);
        $said = [
            'en' => 'These are the balances the ledger records, not bank statement balances. None of them is compared with a statement here. The financial audit does that, where statements are entered in Odoo.',
            'ar' => 'هذه أرصدة يسجّلها دفتر الأستاذ، وليست أرصدة كشوف حساب بنكية. ولا يُقارَن أيٌّ منها هنا بكشف، بل يفعل ذلك التدقيق المالي حيث تُدخَل الكشوف في أودو.',
        ];

        if ($books->problem !== null) {
            return [
                'state' => 'unavailable',
                'reason_code' => $books->problem['reason'],
                'reason' => $books->problem['en'],
                'reason_ar' => $books->problem['ar'],
                'currency' => null,
                'journals' => [],
                'what_this_is' => $said,
            ];
        }

        $currency = (string) $books->currency;
        $journals = $this->journals($company);
        $balances = $this->balances($company, $from, $to, $journals);
        $unmatched = $this->unmatched($company, $to);
        $rows = [];

        foreach ($balances as $key => $balance) {
            $journal = $journals[$key] ?? null;

            $rows[] = [
                'journal' => $key === 'none' ? null : (int) $key,
                'code' => $journal?->code,
                'name' => $journal?->name ?? 'Posted outside a bank or cash journal',
                'name_ar' => $journal?->name ?? 'مقيَّدة خارج دفاتر البنوك والصندوق',
                'type' => $journal?->type,
                'opening' => Metric::ok(Money::of($balance['opening'], $currency)),
                'money_in' => Metric::ok(Money::of($balance['in'], $currency)),
                'money_out' => Metric::ok(Money::of($balance['out'], $currency)),
                'recorded_balance' => Metric::ok(Money::of($balance['opening']->plus($balance['in'])->minus($balance['out']), $currency)),
                'not_matched_yet' => match (true) {
                    $unmatched === null => Metric::unavailable(
                        Unavailable::NEVER_SYNCED,
                        'Which entries have been matched has never been read from Odoo.',
                        [],
                        'لم تُقرأ من أودو قط القيود التي تمت مطابقتها.',
                    ),
                    $key === 'none' => Metric::unavailable(
                        Unavailable::DATA_NOT_AVAILABLE,
                        'Matching belongs to a journal, and these entries were posted outside one.',
                        [],
                        'المطابقة تخص دفتر يومية، وهذه القيود مقيَّدة خارجه.',
                    ),
                    default => Metric::ok(
                        Money::of($unmatched[$key]['amount'] ?? BigDecimal::zero(), $currency),
                        ['entries' => $unmatched[$key]['entries'] ?? 0],
                    ),
                },
                'statement_balance_compared' => Metric::unavailable(
                    Unavailable::DATA_NOT_AVAILABLE,
                    'This balance is not compared with a bank statement here. The financial audit does that, where statements are entered in Odoo.',
                    [],
                    'لا يُقارَن هذا الرصيد هنا بكشف البنك، بل يفعل ذلك التدقيق المالي حيث تُدخَل كشوف البنك في أودو.',
                ),
            ];
        }

        return [
            'state' => 'ok',
            'reason_code' => null,
            'reason' => null,
            'reason_ar' => null,
            'currency' => $currency,
            'journals' => $rows,
            'what_this_is' => $said,
        ];
    }

    /** @return array<int, object> bank and cash journals by Odoo id */
    private function journals(Company $company): array
    {
        return DB::table('journals')
            ->where('odoo_connection_id', $company->odoo_connection_id)
            ->where('company_id', $company->id)
            ->whereIn('type', self::JOURNAL_TYPES)
            ->orderBy('type')
            ->orderBy('code')
            ->orderBy('odoo_id')
            ->get(['odoo_id', 'code', 'name', 'type', 'active'])
            ->keyBy('odoo_id')
            ->all();
    }

    /**
     * What moved on bank and cash accounts, by the journal it was posted in.
     *
     * A line on a bank account posted in a journal that is neither bank nor cash is a correction or
     * an opening entry. It is part of what the ledger says the business holds, so it has a row of its
     * own instead of being left out of the sum.
     *
     * A journal in use that nothing was ever posted to is listed with nought. That is a figure here
     * and not a gap: these balances are drawn only from books read back to their beginning.
     *
     * @param  array<int, object>  $journals
     * @return array<int|string, array{opening: BigDecimal, in: BigDecimal, out: BigDecimal}>
     */
    private function balances(Company $company, string $from, string $to, array $journals): array
    {
        $rows = DB::table('accounting_entry_lines as l')
            ->where('l.company_id', $company->id)
            ->where('l.move_state', 'posted')
            ->whereNull('l.removed_at')
            ->whereIn('l.account_type', AccountingEntryLine::LIQUIDITY_TYPES)
            ->where('l.date', '<=', $to)
            ->selectRaw('case when l.journal_type in (?, ?) then l.journal_odoo_id end as journal', self::JOURNAL_TYPES)
            ->selectRaw('coalesce(sum(l.debit - l.credit) filter (where l.date < ?), 0) as opening', [$from])
            ->selectRaw('coalesce(sum(l.debit) filter (where l.date >= ?), 0) as money_in', [$from])
            ->selectRaw('coalesce(sum(l.credit) filter (where l.date >= ?), 0) as money_out', [$from])
            ->groupBy('journal')
            ->orderByRaw('journal nulls last')
            ->get();

        $balances = [];
        $nothing = ['opening' => BigDecimal::zero(), 'in' => BigDecimal::zero(), 'out' => BigDecimal::zero()];

        foreach ($journals as $id => $journal) {
            if ($journal->active) {
                $balances[(int) $id] = $nothing;
            }
        }

        foreach ($rows as $row) {
            $balances[$row->journal === null ? 'none' : (int) $row->journal] = [
                'opening' => BigDecimal::of((string) $row->opening),
                'in' => BigDecimal::of((string) $row->money_in),
                'out' => BigDecimal::of((string) $row->money_out),
            ];
        }

        return $balances;
    }

    /**
     * What went through each journal on an account Odoo expects to be matched, and was not by the
     * last day of the span.
     *
     * Read from the matching records and their dates, not from what Odoo says is open today: a
     * receipt matched since then was still unmatched on the day being closed.
     *
     * @return array<int, array{amount: BigDecimal, entries: int}>|null null where matching was never read
     */
    private function unmatched(Company $company, string $to): ?array
    {
        if (! Freshness::hasEverSynced(['reconciliations'], [(int) $company->id])) {
            return null;
        }

        $asOf = "'".CarbonImmutable::parse($to)->toDateString()."'::date";
        $residual = AccountingEntryLine::residualAsOfSql($asOf, AccountingEntryLine::RECONCILED_ALIAS);

        $rows = AccountingEntryLine::joinReconciledUpTo(
            DB::table('accounting_entry_lines')
                ->join('accounting_accounts as a', 'a.id', '=', 'accounting_entry_lines.accounting_account_id'),
            $asOf,
            companyIds: [(int) $company->id],
        )
            ->where('accounting_entry_lines.company_id', $company->id)
            ->where('accounting_entry_lines.move_state', 'posted')
            ->whereNull('accounting_entry_lines.removed_at')
            ->whereIn('accounting_entry_lines.journal_type', self::JOURNAL_TYPES)
            ->whereNotNull('accounting_entry_lines.journal_odoo_id')
            ->whereNotIn('accounting_entry_lines.account_type', AccountingEntryLine::LIQUIDITY_TYPES)
            ->where('a.reconcile', true)
            ->where('accounting_entry_lines.date', '<=', $to)
            ->whereRaw($residual.' <> 0')
            ->groupBy('accounting_entry_lines.journal_odoo_id')
            ->selectRaw('accounting_entry_lines.journal_odoo_id as journal, sum('.$residual.') as amount, count(*) as entries')
            ->get();

        $unmatched = [];

        foreach ($rows as $row) {
            $unmatched[(int) $row->journal] = [
                'amount' => BigDecimal::of((string) $row->amount),
                'entries' => (int) $row->entries,
            ];
        }

        return $unmatched;
    }
}
