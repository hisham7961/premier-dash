<?php

declare(strict_types=1);

namespace App\Domain\Business;

use App\Models\ExpenseAccountCategory;
use App\Models\RevenueAccountCategory;
use Illuminate\Database\Query\Builder as QueryBuilder;

/** Whether any account of a company's books was given a kind, of expense or of revenue. */
final class AccountsGiven
{
    /**
     * An account the companies of one Odoo account share is kept once, under one of them, so an
     * account a line of this company was booked on counts as well.
     *
     * @param  class-string<ExpenseAccountCategory|RevenueAccountCategory>  $mapping
     * @param  string  $group  what Odoo calls the accounts such a kind is given to: `expense` or `income`
     */
    public static function to(string $category, int $companyId, string $mapping, string $group): bool
    {
        $given = $mapping::query()->withoutGlobalScopes()->where('category', $category);
        $account = $given->qualifyColumn('accounting_account_id');

        return (clone $given)->where('company_id', $companyId)->exists()
            || (clone $given)->whereExists(static fn (QueryBuilder $line) => $line
                ->selectRaw('1')
                ->from('accounting_entry_lines as line')
                ->where('line.company_id', $companyId)
                ->where('line.internal_group', $group)
                ->whereNull('line.removed_at')
                ->whereColumn('line.accounting_account_id', $account))->exists();
    }
}
