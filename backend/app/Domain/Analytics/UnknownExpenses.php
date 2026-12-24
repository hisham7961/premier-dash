<?php

declare(strict_types=1);

namespace App\Domain\Analytics;

use App\Domain\Access\Permissions;
use App\Models\AccountingEntryLine;
use Closure;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/** How much of what a company spent is of a kind nobody knows, and on which of its accounts it stands. */
final class UnknownExpenses
{
    /** What it costs to be told. */
    public const PERMISSION = Permissions::FINANCE_VIEW_EXPENSES;

    /**
     * Company by company, each in the currency its own books are kept in. Nothing is added across them.
     *
     * @param  list<int>  $companyIds
     * @param  (Closure(Builder, string): mixed)|null  $narrow  leaves out what a reader may not see, by the name of the table
     * @return array<int, list<array{currency: string, postings: int, accounts: int, without_an_account: int, amount: string, all: string, classified: string}>>
     */
    public function coverage(array $companyIds, ?Closure $narrow = null): array
    {
        $unknown = AccountingEntryLine::kindSql('l').' is null';
        $found = [];

        foreach ($this->expenses($companyIds, $narrow)
            ->groupBy('l.company_id', 'l.company_currency_code')
            ->orderBy('l.company_id')->orderBy('l.company_currency_code')
            ->select('l.company_id', 'l.company_currency_code')
            ->selectRaw("count(*) filter (where {$unknown}) as postings")
            ->selectRaw("count(distinct l.accounting_account_id) filter (where {$unknown}) as accounts")
            ->selectRaw("count(*) filter (where {$unknown} and l.accounting_account_id is null) as without_an_account")
            ->selectRaw("coalesce(sum(l.debit - l.credit) filter (where {$unknown}), 0) as amount")
            ->selectRaw('coalesce(sum(l.debit - l.credit) filter (where l.account_type is null and l.classified_kind is not null), 0) as classified')
            ->selectRaw('coalesce(sum(l.debit - l.credit), 0) as everything')
            ->get() as $row) {
            $found[(int) $row->company_id][] = [
                'currency' => strtoupper((string) $row->company_currency_code),
                'postings' => (int) $row->postings,
                'accounts' => (int) $row->accounts,
                'without_an_account' => (int) $row->without_an_account,
                'amount' => (string) $row->amount,
                'classified' => (string) $row->classified,
                'all' => (string) $row->everything,
            ];
        }

        return $found;
    }

    /**
     * The accounts Odoo gives no kind for: those with postings, and those something was said of here.
     *
     * @param  list<int>  $companyIds
     * @param  (Closure(Builder, string): mixed)|null  $narrow  leaves out what a reader may not see, by the name of the table
     * @return list<array{company_id: int, account_id: int, code: string, name: string, currency: ?string, postings: int, unknown: int, amount: string, unknown_amount: string, first_on: ?string, last_on: ?string, source_says: ?string}>
     */
    public function accounts(array $companyIds, ?Closure $narrow = null): array
    {
        $unknown = 'l.classified_kind is null';
        $posted = $this->expenses($companyIds, $narrow)
            ->whereNull('l.account_type')->whereNotNull('l.accounting_account_id')
            ->groupBy('l.company_id', 'l.accounting_account_id', 'l.company_currency_code')
            ->select('l.company_id', 'l.accounting_account_id', 'l.company_currency_code')
            ->selectRaw('count(*) as postings')
            ->selectRaw("count(*) filter (where {$unknown}) as unknown")
            ->selectRaw('sum(l.debit - l.credit) as amount')
            ->selectRaw("coalesce(sum(l.debit - l.credit) filter (where {$unknown}), 0) as unknown_amount")
            ->selectRaw('min(l.date)::text as first_on, max(l.date)::text as last_on');

        $said = DB::table('expense_kind_classifications as k')->whereIn('k.company_id', $companyIds)
            ->select('k.company_id', 'k.accounting_account_id')->distinct();

        if ($narrow !== null) {
            $narrow($said, 'k');
        }

        return DB::query()
            ->fromSub($posted, 'p')
            ->rightJoinSub(
                $said->union($this->expenses($companyIds, $narrow)->whereNull('l.account_type')->whereNotNull('l.accounting_account_id')
                    ->select('l.company_id', 'l.accounting_account_id')->distinct()),
                'w',
                static fn ($on) => $on->on('w.company_id', '=', 'p.company_id')->on('w.accounting_account_id', '=', 'p.accounting_account_id'),
            )
            ->join('accounting_accounts as a', 'a.id', '=', 'w.accounting_account_id')
            ->orderByRaw('(coalesce(p.unknown, 0) = 0), w.company_id, a.code nulls last, a.id, p.company_currency_code')
            ->get(['w.company_id', 'w.accounting_account_id', 'a.code', 'a.name', 'a.account_type', 'p.company_currency_code', 'p.postings', 'p.unknown', 'p.amount', 'p.unknown_amount', 'p.first_on', 'p.last_on'])
            ->map(static fn (object $row): array => [
                'company_id' => (int) $row->company_id,
                'account_id' => (int) $row->accounting_account_id,
                'code' => (string) $row->code,
                'name' => (string) $row->name,
                'currency' => $row->company_currency_code === null ? null : strtoupper((string) $row->company_currency_code),
                'postings' => (int) $row->postings,
                'unknown' => (int) $row->unknown,
                'amount' => (string) ($row->amount ?? '0'),
                'unknown_amount' => (string) ($row->unknown_amount ?? '0'),
                'first_on' => $row->first_on,
                'last_on' => $row->last_on,
                'source_says' => $row->account_type,
            ])
            ->all();
    }

    /** @param  list<int>  $companyIds */
    private function expenses(array $companyIds, ?Closure $narrow): Builder
    {
        $lines = DB::table('accounting_entry_lines as l')->whereIn('l.company_id', $companyIds)
            ->where('l.internal_group', 'expense')->where('l.move_state', 'posted')->whereNull('l.removed_at');

        if ($narrow !== null) {
            $narrow($lines, 'l');
        }

        return $lines;
    }
}
