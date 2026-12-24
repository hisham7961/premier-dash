<?php

declare(strict_types=1);

namespace App\Domain\Reporting\Statements;

use App\Models\AccountingEntryLine;
use Brick\Math\BigDecimal;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * What one company's ledger holds with named contacts, account by account.
 *
 * What they owe each other is everything on the accounts of customers and suppliers. Of the rest it is
 * what the two did with each other: what was earned on an invoice and spent on a bill, and whatever an
 * entry says, a loan, a dividend or interest. Left out are the money itself with the accounts a payment
 * waits on, the tax of an invoice, which is owed to an authority, and what goods cost their seller.
 *
 * Odoo writes the contact by itself on some entries that are the company's own, and those are left out
 * as well: what goods are worth as they go in and out of the stock, what equipment loses in worth, and
 * what currencies did to an amount that was owed. A bill that is spread over months is not one of them.
 *
 * Posted lines only, one company at a time, in the currency its books are kept in. A line that names
 * no contact is not found here, and cannot be.
 */
final class PartnerBalances
{
    /** What customers and suppliers owe and are owed. */
    public const OWED = [AccountingEntryLine::RECEIVABLE_TYPE, AccountingEntryLine::PAYABLE_TYPE];

    private const MONEY = ['asset_cash', 'liability_credit_card'];

    private const SALES = ['out_invoice', 'out_refund', 'out_receipt'];

    private const PURCHASES = ['in_invoice', 'in_refund', 'in_receipt'];

    /** Equipment is told by the type of its account, and what currencies did to an amount is nought in the currency of the amount. */
    private const NOT_ITS_OWN = <<<'SQL'
        coalesce(l.account_type, l.classified_kind, '') not in ('asset_fixed', 'expense_depreciation')
        and not (coalesce(l.internal_group, '') in ('income', 'expense') and coalesce(l.currency_code, l.company_currency_code) <> l.company_currency_code and coalesce(l.amount_currency, 1) = 0)
        SQL;

    /**
     * @param  list<int>  $contacts  the numbers Odoo gives them
     * @param  list<int>  $entries  spoken of elsewhere, by the numbers Odoo gives them: of these only what is owed is read
     * @return array<int, list<AccountBalance>> the number of the contact => account by account, debit less credit
     */
    public function of(int $companyId, array $contacts, string $from, string $to, array $entries = []): array
    {
        if ($contacts === []) {
            return [];
        }

        $found = [];

        foreach (self::lines($companyId, $contacts, $to, $entries)
            ->leftJoin('accounting_accounts as a', 'a.id', '=', 'l.accounting_account_id')
            ->groupBy('l.partner_odoo_id', 'l.account_odoo_id', 'l.account_code', DB::raw(AccountingEntryLine::kindSql('l')), 'l.internal_group', 'l.company_currency_code')
            ->select('l.partner_odoo_id', 'l.account_odoo_id', 'l.account_code', DB::raw(AccountingEntryLine::kindSql('l').' as account_type'), 'l.internal_group', 'l.company_currency_code')
            ->selectRaw('min(a.name) as account_name')
            ->selectRaw('coalesce(sum(l.debit - l.credit) filter (where l.date < ?), 0) as opening', [$from])
            ->selectRaw('coalesce(sum(l.debit) filter (where l.date >= ?), 0) as debit', [$from])
            ->selectRaw('coalesce(sum(l.credit) filter (where l.date >= ?), 0) as credit', [$from])
            ->selectRaw('count(*) filter (where l.date >= ?) as lines', [$from])
            ->orderBy('l.partner_odoo_id')->orderByRaw('l.account_code nulls last')->orderBy('l.account_odoo_id')
            ->get() as $row) {
            [$opening, $debit, $credit] = [BigDecimal::of((string) $row->opening), BigDecimal::of((string) $row->debit), BigDecimal::of((string) $row->credit)];

            $found[(int) $row->partner_odoo_id][] = new AccountBalance(
                accountOdooId: $row->account_odoo_id === null ? null : (int) $row->account_odoo_id,
                code: (string) ($row->account_code ?? ''),
                name: (string) ($row->account_name ?? ''),
                type: $row->account_type === null ? null : (string) $row->account_type,
                group: $row->internal_group === null ? null : (string) $row->internal_group,
                currency: strtoupper((string) $row->company_currency_code),
                opening: $opening, debit: $debit, credit: $credit,
                closing: $opening->plus($debit)->minus($credit),
                lines: (int) $row->lines,
            );
        }

        return $found;
    }

    /**
     * The same of named accounts, day by day, for whoever takes each day at its own rate.
     *
     * @param  list<int>  $contacts
     * @param  list<int>  $accountOdooIds
     * @param  list<int>  $entries
     * @return array<int, array<string, array<string, BigDecimal>>> contact => account => day => debit less credit
     */
    public function days(int $companyId, array $contacts, array $accountOdooIds, string $to, array $entries = []): array
    {
        if ($contacts === [] || $accountOdooIds === []) {
            return [];
        }

        $found = [];

        foreach (self::lines($companyId, $contacts, $to, $entries)
            ->whereIn('l.account_odoo_id', $accountOdooIds)
            ->select('l.partner_odoo_id', 'l.account_odoo_id', 'l.account_code', DB::raw(AccountingEntryLine::kindSql('l').' as account_type'), 'l.internal_group')
            ->selectRaw('l.date::text as on_day')
            ->selectRaw('sum(l.debit - l.credit) as net')
            ->groupByRaw('1, 2, 3, 4, 5, 6')
            ->orderByRaw('6')
            ->get() as $row) {
            $account = AccountBalance::keyOf((int) $row->account_odoo_id, $row->account_code, $row->account_type, $row->internal_group);
            $found[(int) $row->partner_odoo_id][$account][(string) $row->on_day] = BigDecimal::of((string) $row->net);
        }

        return $found;
    }

    /**
     * Whether an entry of these days took something out of the equity of the company and names one of
     * these contacts on any of its lines. What is paid out is often named only where it is owed.
     *
     * @param  list<int>  $contacts
     */
    public function tookFromEquity(int $companyId, array $contacts, string $from, string $to): bool
    {
        return $contacts !== [] && DB::table('accounting_entry_lines as l')
            ->where('l.company_id', $companyId)
            ->where('l.move_state', 'posted')
            ->whereNull('l.removed_at')
            ->whereBetween('l.date', [$from, $to])
            ->whereRaw('l.partner_odoo_id = any (?::bigint[])', ['{'.implode(',', $contacts).'}'])
            ->whereExists(static fn (Builder $equity): Builder => $equity->selectRaw('1')->from('accounting_entry_lines as e')
                ->whereColumn('e.odoo_connection_id', 'l.odoo_connection_id')->whereColumn('e.move_odoo_id', 'l.move_odoo_id')
                ->where('e.company_id', $companyId)->whereNull('e.removed_at')
                ->where('e.internal_group', 'equity')->whereColumn('e.debit', '>', 'e.credit'))
            ->exists();
    }

    /**
     * @param  list<int>  $contacts
     * @param  list<int>  $entries
     */
    private static function lines(int $companyId, array $contacts, string $to, array $entries): Builder
    {
        $named = '{'.implode(',', $contacts).'}';

        return DB::table('accounting_entry_lines as l')
            ->where('l.company_id', $companyId)
            ->where('l.move_state', 'posted')
            ->whereNull('l.removed_at')
            ->where('l.date', '<=', $to)
            ->whereRaw('l.partner_odoo_id = any (?::bigint[])', [$named])
            ->where(static fn (Builder $kept): Builder => $kept
                ->whereIn('l.account_type', self::OWED)
                ->orWhere(static fn (Builder $rest): Builder => self::whereDone($rest, $companyId, $named, $entries)));
    }

    /** @param  list<int>  $entries */
    private static function whereDone(Builder $rest, int $companyId, string $named, array $entries): Builder
    {
        $marks = static fn (array $some): string => implode(', ', array_fill(0, count($some), '?'));

        return $rest
            ->whereRaw("coalesce(l.account_type, '') not in ({$marks(self::MONEY)})", self::MONEY)
            ->when($entries !== [], static fn (Builder $one): Builder => $one->whereRaw('l.move_odoo_id <> all (?::bigint[])', ['{'.implode(',', $entries).'}']))
            ->whereRaw(
                "case when l.move_type in ({$marks(self::SALES)}) then l.internal_group = 'income' when l.move_type in ({$marks(self::PURCHASES)}) then l.internal_group = 'expense' else ".self::NOT_ITS_OWN.' end',
                [...self::SALES, ...self::PURCHASES],
            )
            ->whereNotExists(static fn (Builder $tax): Builder => $tax->selectRaw('1')->from('invoice_taxes as t')
                ->whereColumn('t.odoo_connection_id', 'l.odoo_connection_id')->whereColumn('t.odoo_id', 'l.odoo_id'))
            // A line that says what goods are worth names them after the number of their delivery.
            ->whereNotExists(static fn (Builder $goods): Builder => $goods->selectRaw('1')->from('shipments as s')
                ->whereColumn('s.odoo_connection_id', 'l.odoo_connection_id')->where('s.company_id', $companyId)
                ->where('l.move_type', 'entry')->whereNotNull('l.product_odoo_id')
                ->whereRaw("s.name = split_part(l.name, ' - ', 1)"))
            // The other half of a payment waits on an account of its own until the bank statement comes.
            ->whereNotExists(static fn (Builder $waits): Builder => $waits->selectRaw('1')->from('accounting_entry_lines as m')
                ->join('payments as p', static fn ($join) => $join->on('p.odoo_connection_id', '=', 'm.odoo_connection_id')->on('p.move_odoo_id', '=', 'm.move_odoo_id'))
                ->where('m.company_id', $companyId)
                ->whereRaw('m.partner_odoo_id = any (?::bigint[])', [$named])
                ->whereNotIn('m.account_type', self::OWED)
                ->whereIn('m.internal_group', ['asset', 'liability'])
                ->whereColumn('m.account_odoo_id', 'l.account_odoo_id'));
    }
}
