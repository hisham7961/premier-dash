<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Audit;

use App\Domain\Access\Permissions;
use App\Domain\Business\ExpenseCategory;
use App\Domain\Business\LedgerDisclosure;
use App\Models\AccountingEntryLine;

/**
 * Which permissions open the amount of a journal entry.
 *
 * An entry is found by a check that costs one permission, and its amount may be a salary, a bank
 * balance or a capital injection. The ledger list already decides which permission opens which part
 * of the ledger, so the accounts an entry touches decide here as well.
 */
final class EntryAccounts
{
    /** The part of the ledger a line belongs to, by the same reading as `LedgerDisclosure`. */
    public static function segment(string $line, string $category): string
    {
        $payroll = ExpenseCategory::PAYROLL;
        $receivable = AccountingEntryLine::RECEIVABLE_TYPE;
        $payable = AccountingEntryLine::PAYABLE_TYPE;
        $bank = "'".implode("', '", AccountingEntryLine::LIQUIDITY_TYPES)."'";

        return "case when {$line}.internal_group = 'expense' and {$category}.category = '{$payroll}' then 'payroll' "
            ."when {$line}.internal_group = 'expense' then 'expenses' "
            ."when {$line}.internal_group = 'income' then 'income' "
            ."when {$line}.account_type = '{$receivable}' then 'receivables' "
            ."when {$line}.account_type = '{$payable}' then 'payables' "
            ."when {$line}.account_type in ({$bank}) then 'bank' end";
    }

    /**
     * Every permission the parts an entry touches ask for.
     *
     * Equity, loans and fixed assets are opened by no permission of the ledger list. An entry that
     * touches nothing else is shown to whoever may see the people and the banks behind the company.
     *
     * @param  ?string  $segments  comma-separated, as `string_agg` returns them
     * @return list<string>
     */
    public static function needs(?string $segments): array
    {
        $known = LedgerDisclosure::segments();
        $needs = [];

        foreach (array_filter(explode(',', (string) $segments)) as $segment) {
            $needs[] = $known[$segment]['permission'];
        }

        return $needs === [] ? [Permissions::LEGAL_VIEW_SENSITIVE_PARTIES] : $needs;
    }
}
