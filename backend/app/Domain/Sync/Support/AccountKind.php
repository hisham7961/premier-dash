<?php

declare(strict_types=1);

namespace App\Domain\Sync\Support;

use App\Domain\Odoo\ReleaseNames;

/**
 * What kind of account this is, in the words Odoo has used since 16.0.
 *
 * Up to 15.0 the kind is a record of its own, with a name. The kinds of 16.0 carry those very names as
 * their labels, which is what the list below is taken from. A business could rename such a record, or
 * make one of its own, so a name counts only where the group Odoo gives the account agrees with it. What
 * is left has a group and no kind, and no kind is guessed: an account called a current asset because
 * nobody knew better would stand in the balance sheet.
 *
 * {@see ReleaseNames} says which release has which.
 */
final class AccountKind
{
    /** Odoo's kinds, and the group each of them belongs to. `expense_other` came with 19.0, `equity_retained` with 20.0. */
    public const GROUPS = [
        'asset_receivable' => 'asset',
        'asset_cash' => 'asset',
        'asset_current' => 'asset',
        'asset_non_current' => 'asset',
        'asset_prepayments' => 'asset',
        'asset_fixed' => 'asset',
        'liability_payable' => 'liability',
        'liability_credit_card' => 'liability',
        'liability_current' => 'liability',
        'liability_non_current' => 'liability',
        'equity' => 'equity',
        'equity_retained' => 'equity',
        'equity_unaffected' => 'equity',
        'income' => 'income',
        'income_other' => 'income',
        'expense' => 'expense',
        'expense_other' => 'expense',
        'expense_depreciation' => 'expense',
        'expense_direct_cost' => 'expense',
        'off_balance' => 'off_balance',
    ];

    /** The account types Odoo 14 and 15 are delivered with, by name. */
    private const NAMED = [
        'Receivable' => 'asset_receivable',
        'Payable' => 'liability_payable',
        'Bank and Cash' => 'asset_cash',
        'Credit Card' => 'liability_credit_card',
        'Current Assets' => 'asset_current',
        'Non-current Assets' => 'asset_non_current',
        'Prepayments' => 'asset_prepayments',
        'Fixed Assets' => 'asset_fixed',
        'Current Liabilities' => 'liability_current',
        'Non-current Liabilities' => 'liability_non_current',
        'Equity' => 'equity',
        'Current Year Earnings' => 'equity_unaffected',
        'Income' => 'income',
        'Other Income' => 'income_other',
        'Expenses' => 'expense',
        'Depreciation' => 'expense_depreciation',
        'Cost of Revenue' => 'expense_direct_cost',
        'Off-Balance Sheet' => 'off_balance',
    ];

    /** What an account is for in the software of 14.0 and 15.0, where that alone settles its kind. */
    private const BY_PURPOSE = [
        'receivable' => ['asset' => 'asset_receivable'],
        'payable' => ['liability' => 'liability_payable'],
        'liquidity' => ['asset' => 'asset_cash', 'liability' => 'liability_credit_card'],
    ];

    /**
     * @param  array<string, mixed>  $record  an account as Odoo gave it
     */
    public static function of(array $record): ?string
    {
        $kind = OdooValue::string($record['account_type'] ?? null);

        if ($kind !== null) {
            return $kind;
        }

        $group = self::group(OdooValue::string($record['internal_group'] ?? null));
        $purpose = OdooValue::string($record['internal_type'] ?? null);

        if (isset(self::BY_PURPOSE[$purpose ?? ''])) {
            return self::BY_PURPOSE[$purpose][$group ?? ''] ?? null;
        }

        $named = self::NAMED[OdooValue::label($record['user_type_id'] ?? null) ?? ''] ?? null;

        return $named !== null && self::GROUPS[$named] === $group ? $named : null;
    }

    /**
     * Odoo's own word for the group, or the one its kind belongs to.
     *
     * @param  array<string, mixed>  $record
     */
    public static function groupOf(array $record, ?string $kind): ?string
    {
        return self::group(OdooValue::string($record['internal_group'] ?? null)) ?? self::GROUPS[$kind ?? ''] ?? null;
    }

    /** From 18.0 on Odoo writes `off` for what it called `off_balance`. */
    private static function group(?string $group): ?string
    {
        return $group === 'off' ? 'off_balance' : $group;
    }
}
