<?php

declare(strict_types=1);

namespace App\Domain\Business;

use Illuminate\Support\Facades\DB;

/**
 * Which accounts of the chart carry a tax, kept on the account so that nobody has to ask all taxes for it.
 *
 * An account carries a tax where a tax of a document stands on it as a line of the ledger. A tax Odoo took
 * away counts as long as the mirror keeps it, because the entries that settled it are still about a tax.
 *
 * `accounting_accounts.carries_tax` has three answers. Yes and no are what the passes after a reading found.
 * Nothing means that nobody has looked yet, and {@see LedgerDisclosure} then opens the account to nobody
 * who does not hold the permission of every kind. A page of taxes or of lines that puts a tax on an account
 * says so in the same moment ({@see self::arrived()}), so a kept "no" is never older than the tax.
 */
final class AccountsThatCarryTax
{
    /** The tables of the mirror a tax can come to an account by. */
    public const WRITTEN_BY = ['accounting_entry_lines', 'invoice_taxes'];

    /**
     * Look at every account of one Odoo account, give the mark and take it back.
     *
     * @return int how many accounts got another answer
     */
    public static function mark(int $connectionId): int
    {
        return DB::transaction(static function () use ($connectionId): int {
            // A page that arrives meanwhile waits with its mark until this one is written.
            DB::table('accounting_accounts')->where('odoo_connection_id', $connectionId)->orderBy('id')->lockForUpdate()->select('id')->get();

            return DB::update(<<<'SQL'
                update accounting_accounts as account
                   set carries_tax = looked.carries_tax
                  from (
                        select one.id, one.id in (
                                   select carrier.accounting_account_id
                                     from invoice_taxes as tax
                                     join accounting_entry_lines as carrier
                                       on carrier.odoo_connection_id = tax.odoo_connection_id
                                      and carrier.odoo_id = tax.odoo_id
                                    where tax.odoo_connection_id = ?
                                      and carrier.accounting_account_id is not null
                               ) as carries_tax
                          from accounting_accounts as one
                         where one.odoo_connection_id = ?
                       ) as looked
                 where looked.id = account.id
                   and account.carries_tax is distinct from looked.carries_tax
                SQL, [$connectionId, $connectionId]);
        });
    }

    /**
     * Mark the accounts the taxes among these records stand on. It only ever gives the mark.
     *
     * A tax and its line in the ledger are one record of Odoo with one number, read in two steps, so it is
     * asked after either.
     *
     * @param  list<int>  $odooIds  records of `account.move.line` that were just written
     */
    public static function arrived(int $connectionId, array $odooIds): int
    {
        return $odooIds === [] ? 0 : DB::table('accounting_accounts')
            ->where('odoo_connection_id', $connectionId)
            ->whereRaw('carries_tax is distinct from true')
            ->whereIn('id', static fn ($carriers) => $carriers->select('carrier.accounting_account_id')
                ->from('accounting_entry_lines as carrier')
                ->join('invoice_taxes as tax', static fn ($join) => $join
                    ->on('tax.odoo_connection_id', '=', 'carrier.odoo_connection_id')
                    ->on('tax.odoo_id', '=', 'carrier.odoo_id'))
                ->where('carrier.odoo_connection_id', $connectionId)
                ->whereIntegerInRaw('carrier.odoo_id', $odooIds)
                ->whereNotNull('carrier.accounting_account_id'))
            ->update(['carries_tax' => true]);
    }
}
