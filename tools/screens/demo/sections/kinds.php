<?php

declare(strict_types=1);

/*
 * Expenses of accounts whose kind Odoo does not say, in the first company's books: one nobody has
 * looked at, one that one person has named and another has still to agree to, one that two people have
 * settled and one that was refused.
 *
 * Every account and amount here is made up.
 */

use App\Domain\Access\Permissions;
use App\Jobs\ApplyExpenseKinds;
use App\Models\AccountingAccount;
use App\Models\AccountingEntryLine;
use App\Models\ClosingPeriod;
use App\Models\Company;
use App\Models\User;
use Carbon\CarbonImmutable;
use Laravel\Sanctum\PersonalAccessToken;

return static function (LegalDemoWorld $world): void {
    // What the other sections count in these books is counted before these are in them.
    $world->afterwards[] = static function () use ($world): void {
        $company = Company::query()->orderBy('id')->firstOrFail();
        $account = static fn (int $id, string $code, string $name, ?string $type, string $group): AccountingAccount => AccountingAccount::query()->withoutGlobalScopes()->create([
            'odoo_connection_id' => $company->odoo_connection_id, 'odoo_id' => $id, 'company_id' => $company->id, 'code' => $code, 'name' => $name,
            'account_type' => $type, 'internal_group' => $group, 'reconcile' => false, 'deprecated' => false, 'currency_code' => $company->currency_code, 'synced_at' => now(),
        ]);
        $bank = $account(880_000, '101900', 'Example bank, second account', 'asset_cash', 'asset');
        $entry = 880_000;
        $spent = static function (AccountingAccount $on, int $monthsAgo, string $amount) use ($company, $bank, &$entry): void {
            $day = CarbonImmutable::now('Asia/Kuwait')->startOfMonth()->subMonthsNoOverflow($monthsAgo)->addDays($monthsAgo === 0 ? 2 : 17)->toDateString();
            $move = $entry += 10;

            foreach ([[$on, $amount, '0', $amount], [$bank, '0', $amount, '-'.$amount]] as $side => [$to, $debit, $credit, $balance]) {
                AccountingEntryLine::query()->withoutGlobalScopes()->create([
                    'odoo_connection_id' => $company->odoo_connection_id, 'odoo_id' => $move + $side, 'company_id' => $company->id,
                    'move_odoo_id' => $move, 'move_name' => 'MISC/EX/'.$move, 'move_type' => 'entry', 'move_state' => 'posted',
                    'accounting_account_id' => $to->id, 'account_odoo_id' => $to->odoo_id, 'account_code' => $to->code, 'account_type' => $to->account_type,
                    'internal_group' => $to->internal_group, 'journal_type' => 'general', 'date' => $day, 'name' => $to->name, 'debit' => $debit, 'credit' => $credit,
                    'balance' => $balance, 'currency_code' => $company->currency_code, 'company_currency_code' => $company->currency_code,
                    'amount_residual' => '0', 'reconciled' => false, 'synced_at' => now(),
                ]);
            }
        };

        $stands = $account(880_001, '609100', 'Stands at trade fairs', null, 'expense');
        $courier = $account(880_002, '609200', 'Courier to customers', null, 'expense');
        $packing = $account(880_003, '609300', 'Packing materials', null, 'expense');
        $calibration = $account(880_004, '609400', 'Calibration of the demonstration equipment', null, 'expense');

        foreach (range(0, 5) as $monthsAgo) {
            $spent($courier, $monthsAgo, (string) (640 + 35 * $monthsAgo));
            $spent($packing, $monthsAgo, (string) (410 - 20 * $monthsAgo));
        }
        $spent($stands, 1, '3850');
        $spent($stands, 4, '2900');
        $spent($calibration, 0, '275.5');
        $spent($calibration, 3, '262');

        // The entry of the newest invoice also takes the goods out of stock: two lines that not everybody may read.
        $line = AccountingEntryLine::query()->withoutGlobalScopes()->where('company_id', $company->id)->where('move_type', 'out_invoice')
            ->where('move_state', 'posted')->where('move_odoo_id', '<', 880_000)->orderByDesc('date')->orderByDesc('move_odoo_id')->firstOrFail();
        foreach ([['5000', '320.000', '0', '320.000'], ['1200', '0', '320.000', '-320.000']] as $side => [$code, $debit, $credit, $balance]) {
            $to = AccountingAccount::query()->withoutGlobalScopes()->where('company_id', $company->id)->where('code', $code)->firstOrFail();
            $line->replicate()->fill([
                'odoo_id' => 879_990 + $side, 'accounting_account_id' => $to->id, 'account_odoo_id' => $to->odoo_id, 'account_code' => $to->code, 'account_type' => $to->account_type,
                'internal_group' => $to->internal_group, 'name' => $to->name, 'debit' => $debit, 'credit' => $credit, 'balance' => $balance,
                'amount_currency' => null, 'amount_residual' => '0', 'date_maturity' => null, 'reconciled' => false,
            ])->save();
        }

        $names = $world->person('Example Accountant', 'ledger@example.test', [
            Permissions::FINANCE_VIEW, Permissions::FINANCE_VIEW_EXPENSES, Permissions::FINANCE_VIEW_PROFIT, Permissions::FINANCE_CLASSIFY_ACCOUNTS, Permissions::REPORTS_VIEW_COMBINED,
        ]);
        $as = static function (User $who, string $path, array $body = [], string $method = 'POST') use ($world, $company): array {
            $token = PersonalAccessToken::findToken($who->createToken('demo', ['*'])->plainTextToken);
            $token?->forceFill(['reauth_confirmed_at' => now()])->save();

            return $world->call($who->withAccessToken($token), $method, "/finance/account-kinds/{$company->id}{$path}", $body);
        };
        // The days of an approved close take no other kind, so it is said of the days after the last one.
        $closed = ClosingPeriod::query()->withoutGlobalScopes()->where('company_id', $company->id)->where('status', 'approved')->max('period_end');
        $from = CarbonImmutable::parse($closed ?? now()->subYear())->addDay()->toDateString();
        $said = static fn (AccountingAccount $of, string $kind, string $why, ?string $evidence = null): array => $as($names, '', [
            'account_id' => $of->id, 'kind' => $kind, 'valid_from' => $from, 'reason' => $why, 'evidence' => $evidence,
        ])['data'];

        $settled = $said($packing, 'expense_direct_cost', 'The boxes go out with the goods, one for each order.', 'Three invoices of the supplier, July to September');
        $as($world->second(), "/{$settled['id']}/approval", ['seen_digest' => $settled['waiting']['payload_digest']]);
        // No worker runs here, and what one does after the approval is part of what is shown.
        ApplyExpenseKinds::dispatchSync((int) $company->id, (int) $packing->id);
        $refused = $said($calibration, 'expense_depreciation', 'It is about equipment.');
        $as($world->second(), "/{$refused['id']}/refusal", ['seen_digest' => $refused['waiting']['payload_digest'], 'note' => 'The equipment is written off elsewhere. This is a service we buy every quarter.']);
        $said($courier, 'expense', 'Paid each month to the carrier, whatever was sold.', 'The contract with the carrier');

        $world->tokens['accountant'] = $world->token($names);
    };
};
