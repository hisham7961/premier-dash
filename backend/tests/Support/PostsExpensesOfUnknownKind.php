<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Models\AccountingAccount;
use App\Models\AccountingEntryLine;
use App\Models\Company;

/** Expense accounts and postings as an older release of Odoo gives them, some with a kind and some without. */
trait PostsExpensesOfUnknownKind
{
    private int $posted = 9000;

    private function account(Company $company, int $odooId, string $name, ?string $type, string $group = 'expense'): AccountingAccount
    {
        return AccountingAccount::query()->withoutGlobalScopes()->create([
            'odoo_connection_id' => $company->odoo_connection_id, 'odoo_id' => $odooId, 'company_id' => $company->id,
            'code' => (string) (600000 + $odooId), 'name' => $name, 'account_type' => $type, 'internal_group' => $group,
            'reconcile' => false, 'deprecated' => false, 'currency_code' => $company->currency_code, 'synced_at' => now(),
        ]);
    }

    /** @param  string  $amount  debit less credit */
    private function posting(Company $company, AccountingAccount $account, string $on, string $amount): AccountingEntryLine
    {
        $id = ++$this->posted;
        $isCredit = str_starts_with($amount, '-');

        return AccountingEntryLine::query()->withoutGlobalScopes()->create([
            'odoo_connection_id' => $company->odoo_connection_id, 'odoo_id' => $id, 'company_id' => $company->id,
            'move_odoo_id' => $id, 'move_name' => 'JE/'.$id, 'move_type' => 'entry', 'move_state' => 'posted',
            'accounting_account_id' => $account->id, 'account_odoo_id' => $account->odoo_id, 'account_code' => $account->code,
            'account_type' => $account->account_type, 'internal_group' => $account->internal_group, 'journal_type' => 'general',
            'date' => $on, 'name' => $account->name, 'debit' => $isCredit ? '0' : $amount, 'credit' => $isCredit ? substr($amount, 1) : '0',
            'balance' => $amount, 'currency_code' => $company->currency_code, 'company_currency_code' => $company->currency_code,
            'amount_residual' => '0', 'reconciled' => false, 'synced_at' => now(),
        ]);
    }
}
