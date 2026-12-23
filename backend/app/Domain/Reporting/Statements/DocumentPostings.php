<?php

declare(strict_types=1);

namespace App\Domain\Reporting\Statements;

use App\Models\AccountingEntryLine;
use Brick\Math\BigDecimal;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * What named documents of one company left in its ledger, account by account.
 *
 * The balances behind a statement say what an account holds. This says how much of that one document
 * put there, which is what has to be known to take a dealing out of it. Posted lines only, one company
 * at a time, in the currency its books are kept in.
 */
final class DocumentPostings
{
    /** More documents than this in one question are asked in several. */
    private const AT_ONCE = 500;

    /**
     * @param  list<int>  $moves  the documents, by the numbers Odoo gives their entries
     * @return list<DocumentPosting>
     */
    public function of(int $companyId, array $moves): array
    {
        $found = [];

        foreach (array_chunk($moves, self::AT_ONCE) as $some) {
            $rows = self::posted($companyId, $some)
                ->leftJoin('accounting_accounts as a', 'a.id', '=', 'accounting_entry_lines.accounting_account_id')
                ->select([
                    'accounting_entry_lines.move_odoo_id', 'accounting_entry_lines.account_odoo_id', 'accounting_entry_lines.account_code',
                    DB::raw(AccountingEntryLine::kindSql('accounting_entry_lines').' as account_type'), 'accounting_entry_lines.internal_group', 'accounting_entry_lines.company_currency_code',
                ])
                ->selectRaw('accounting_entry_lines.date::text as posted_on')
                ->selectRaw('(accounting_entry_lines.product_odoo_id is not null) as is_goods')
                ->selectRaw('min(a.name) as account_name')
                ->selectRaw('sum(accounting_entry_lines.debit - accounting_entry_lines.credit) as net')
                ->groupByRaw('1, 2, 3, 4, 5, 6, 7, 8')
                ->orderByRaw('1, 7, 3 nulls last, 2')
                ->get();

            foreach ($rows as $row) {
                $found[] = new DocumentPosting((int) $row->move_odoo_id, self::account($row), (string) $row->posted_on, (bool) $row->is_goods, BigDecimal::of((string) $row->net));
            }
        }

        return $found;
    }

    /**
     * What was still open on each document at the end of a day, on the accounts of customers and
     * suppliers, debit less credit. One that was settled by then is not among the answers.
     *
     * @param  list<int>  $moves
     * @return list<DocumentPosting>
     */
    public function openAt(int $companyId, array $moves, string $on): array
    {
        $day = DB::connection()->getPdo()->quote($on).'::date';
        $residual = AccountingEntryLine::residualAsOfSql($day, AccountingEntryLine::RECONCILED_ALIAS);
        $found = [];

        foreach (array_chunk($moves, self::AT_ONCE) as $some) {
            $rows = AccountingEntryLine::joinReconciledUpTo(self::posted($companyId, $some), $day, companyIds: [$companyId])
                ->leftJoin('accounting_accounts as a', 'a.id', '=', 'accounting_entry_lines.accounting_account_id')
                ->whereDate('accounting_entry_lines.date', '<=', $on)
                ->whereIn('accounting_entry_lines.account_type', [AccountingEntryLine::RECEIVABLE_TYPE, AccountingEntryLine::PAYABLE_TYPE])
                ->select([
                    'accounting_entry_lines.move_odoo_id', 'accounting_entry_lines.account_odoo_id', 'accounting_entry_lines.account_code',
                    'accounting_entry_lines.account_type', 'accounting_entry_lines.internal_group', 'accounting_entry_lines.company_currency_code',
                ])
                ->selectRaw('min(a.name) as account_name')
                ->selectRaw('sum('.$residual.') as net')
                ->groupByRaw('1, 2, 3, 4, 5, 6')
                ->orderByRaw('1, 3 nulls last, 2')
                ->get();

            foreach ($rows as $row) {
                $net = BigDecimal::of((string) $row->net);

                if (! $net->isZero()) {
                    $found[] = new DocumentPosting((int) $row->move_odoo_id, self::account($row), $on, false, $net);
                }
            }
        }

        return $found;
    }

    /**
     * The documents of named contacts from before a day on which something is still open at the end of another.
     *
     * @param  list<int>  $contacts  the numbers Odoo gives them
     * @return list<int> by the numbers Odoo gives their entries
     */
    public function stillOpen(int $companyId, array $contacts, string $before, string $on): array
    {
        if ($contacts === []) {
            return [];
        }

        $day = DB::connection()->getPdo()->quote($on).'::date';
        $owed = DB::table('accounting_entry_lines')
            ->where('accounting_entry_lines.company_id', $companyId)
            ->where('accounting_entry_lines.move_state', 'posted')
            ->whereNull('accounting_entry_lines.removed_at')
            ->whereIn('accounting_entry_lines.account_type', [AccountingEntryLine::RECEIVABLE_TYPE, AccountingEntryLine::PAYABLE_TYPE])
            ->whereRaw('accounting_entry_lines.partner_odoo_id = any (?::bigint[])', ['{'.implode(',', $contacts).'}'])
            ->where('accounting_entry_lines.date', '<', $before)
            ->where('accounting_entry_lines.date', '<=', $on);

        return AccountingEntryLine::joinReconciledUpTo($owed, $day, companyIds: [$companyId])
            ->groupBy('accounting_entry_lines.move_odoo_id')
            ->havingRaw('sum('.AccountingEntryLine::residualAsOfSql($day, AccountingEntryLine::RECONCILED_ALIAS).') <> 0')
            ->orderBy('accounting_entry_lines.move_odoo_id')
            ->pluck('accounting_entry_lines.move_odoo_id')
            ->map(intval(...))
            ->all();
    }

    /** @param  list<int>  $moves */
    private static function posted(int $companyId, array $moves): Builder
    {
        return DB::table('accounting_entry_lines')
            ->where('accounting_entry_lines.company_id', $companyId)
            ->whereIn('accounting_entry_lines.move_odoo_id', $moves)
            ->where('accounting_entry_lines.move_state', 'posted')
            ->whereNull('accounting_entry_lines.removed_at');
    }

    /** The account alone, with nothing standing in it. */
    private static function account(object $row): AccountBalance
    {
        $nought = BigDecimal::zero();

        return new AccountBalance(
            accountOdooId: $row->account_odoo_id === null ? null : (int) $row->account_odoo_id,
            code: (string) ($row->account_code ?? ''),
            name: (string) ($row->account_name ?? ''),
            type: $row->account_type === null ? null : (string) $row->account_type,
            group: $row->internal_group === null ? null : (string) $row->internal_group,
            currency: strtoupper((string) $row->company_currency_code),
            opening: $nought, debit: $nought, credit: $nought, closing: $nought, lines: 0,
        );
    }
}
