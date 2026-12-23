<?php

declare(strict_types=1);

namespace App\Domain\Reporting\Statements;

use App\Models\AccountingEntryLine;
use Brick\Math\BigDecimal;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * The balances behind every statement, read once and the same way.
 *
 * One company at a time, posted lines only, in the currency its books are kept in. There is no
 * reading over several companies here on purpose: two books are two statements, and a method that
 * took a list of companies would be one careless call away from adding a dirham to a dinar.
 *
 * The classification is the one each ledger line carries, which is what the profit figures on the
 * dashboard read too. A statement that looked the account up instead could disagree with them over
 * an account whose type was changed in Odoo.
 */
final class LedgerBalances
{
    /** Earlier than any ledger, for "from the first entry onward". */
    private const BEGINNING = '0001-01-01';

    public const BY_DAY = 'day';

    public const BY_MONTH = 'month';

    /**
     * Every account that carries anything up to `$to`, in account-code order.
     *
     * @param  string|null  $from  the first day of the span, or null to count everything as movement
     * @return list<AccountBalance>
     */
    public function accounts(int $companyId, ?string $from, string $to): array
    {
        $from ??= self::BEGINNING;

        return self::posted($companyId)
            ->leftJoin('accounting_accounts as a', 'a.id', '=', 'l.accounting_account_id')
            ->where('l.date', '<=', $to)
            ->groupBy('l.account_odoo_id', 'l.account_code', DB::raw(AccountingEntryLine::kindSql('l')), 'l.internal_group', 'l.company_currency_code')
            ->select('l.account_odoo_id', 'l.account_code', 'l.internal_group', 'l.company_currency_code')
            ->selectRaw(AccountingEntryLine::kindSql('l').' as account_type')
            ->selectRaw('min(a.name) as account_name')
            ->selectRaw('coalesce(sum(l.debit - l.credit) filter (where l.date < ?), 0) as opening', [$from])
            ->selectRaw('coalesce(sum(l.debit) filter (where l.date >= ?), 0) as debit', [$from])
            ->selectRaw('coalesce(sum(l.credit) filter (where l.date >= ?), 0) as credit', [$from])
            ->selectRaw('count(*) filter (where l.date >= ?) as lines', [$from])
            ->orderByRaw('l.account_code nulls last')
            ->orderBy('l.account_odoo_id')
            ->orderBy('l.company_currency_code')
            ->get()
            ->map(static function (object $row): AccountBalance {
                $opening = BigDecimal::of((string) $row->opening);
                $debit = BigDecimal::of((string) $row->debit);
                $credit = BigDecimal::of((string) $row->credit);

                return new AccountBalance(
                    accountOdooId: $row->account_odoo_id === null ? null : (int) $row->account_odoo_id,
                    code: (string) ($row->account_code ?? ''),
                    name: (string) ($row->account_name ?? ''),
                    type: $row->account_type === null ? null : (string) $row->account_type,
                    group: $row->internal_group === null ? null : (string) $row->internal_group,
                    currency: strtoupper((string) $row->company_currency_code),
                    opening: $opening,
                    debit: $debit,
                    credit: $credit,
                    closing: $opening->plus($debit)->minus($credit),
                    lines: (int) $row->lines,
                );
            })
            ->values()
            ->all();
    }

    /**
     * What named accounts moved by in each stretch of time up to `$to`, day by day or month by month.
     *
     * For whoever has to take each stretch at its own rate. A month is cut at every one of `$cuts`, so
     * what came before a span that opens inside it is told apart from what is in it. Still one company,
     * and in the currency its books are kept in.
     *
     * @param  list<int>  $accountOdooIds
     * @param  non-empty-list<string>  $cuts  the days on which something begins, earliest first
     * @return list<AccountMovement>
     */
    public function movements(int $companyId, array $accountOdooIds, array $cuts, string $to, string $by): array
    {
        if ($accountOdooIds === []) {
            return [];
        }

        return self::posted($companyId)
            ->whereIn('l.account_odoo_id', $accountOdooIds)
            ->where('l.date', '<=', $to)
            ->select('l.account_odoo_id', 'l.account_code', DB::raw(AccountingEntryLine::kindSql('l').' as account_type'), 'l.internal_group')
            ->selectRaw($by === self::BY_DAY ? 'l.date::text as stretch' : "to_char(l.date, 'YYYY-MM') as stretch")
            ->selectRaw(implode(' + ', array_fill(0, count($cuts), '(l.date >= ?)::int')).' as span', $cuts)
            ->selectRaw('sum(l.debit - l.credit) as net')
            ->groupByRaw('1, 2, 3, 4, 5, 6')
            ->orderByRaw('5, 1')
            ->get()
            ->map(static fn (object $row): AccountMovement => new AccountMovement(
                AccountBalance::keyOf((int) $row->account_odoo_id, $row->account_code, $row->account_type, $row->internal_group),
                (string) $row->stretch,
                (int) $row->span,
                BigDecimal::of((string) $row->net),
            ))
            ->values()
            ->all();
    }

    /**
     * The currencies this company's posted lines are kept in. More than one means its books were
     * restated at some point, and no single column of figures describes them.
     *
     * Looked up one after the other in the index that has them in order. Asking for them with
     * `distinct` reads every line there is, to find one currency nearly every time.
     *
     * @return list<string>
     */
    public function currencies(int $companyId, string $to): array
    {
        $posted = "from accounting_entry_lines as l where l.company_id = ? and l.move_state = 'posted' and l.removed_at is null";

        $found = DB::select(
            "with recursive kept (code) as (
                select min(l.company_currency_code) {$posted}
                union all
                select (select min(l.company_currency_code) {$posted} and l.company_currency_code > kept.code) from kept where kept.code is not null
            )
            select code from kept
            where code is not null and exists (select 1 {$posted} and l.company_currency_code = kept.code and l.date <= ?)
            order by code",
            [$companyId, $companyId, $companyId, $to],
        );

        return array_map(static fn (object $row): string => strtoupper((string) $row->code), $found);
    }

    /** Whether any posted line at all is held for this company. */
    public function holdsAnything(int $companyId): bool
    {
        return self::posted($companyId)->exists();
    }

    /** Posted lines Odoo still has, for one company. */
    private static function posted(int $companyId): Builder
    {
        return DB::table('accounting_entry_lines as l')
            ->where('l.company_id', $companyId)
            ->where('l.move_state', 'posted')
            ->whereNull('l.removed_at');
    }
}
