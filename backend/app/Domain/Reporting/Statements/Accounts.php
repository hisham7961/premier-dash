<?php

declare(strict_types=1);

namespace App\Domain\Reporting\Statements;

use Brick\Math\BigDecimal;

/**
 * Where each of Odoo's account types stands in a statement, in one place.
 *
 * Read strictly from Odoo's own classification and never from an account's code or name, which mean
 * something different in every chart. A type that is not here is not guessed at: the account is
 * shown in a section of its own with the reason.
 */
final class Accounts
{
    public const ASSETS = 'assets';

    public const LIABILITIES = 'liabilities';

    public const EQUITY = 'equity';

    /** @var array<string, array{0: string, 1: string, 2: string}> type => [side, label, label in Arabic] */
    private const BALANCE = [
        'asset_cash' => [self::ASSETS, 'Bank and cash', 'النقد لدى البنوك وفي الصندوق'],
        'asset_receivable' => [self::ASSETS, 'Customer receivables', 'ذمم العملاء المدينة'],
        'asset_prepayments' => [self::ASSETS, 'Prepayments', 'مصروفات مدفوعة مقدماً'],
        'asset_current' => [self::ASSETS, 'Other current assets', 'أصول متداولة أخرى'],
        'asset_fixed' => [self::ASSETS, 'Fixed assets', 'أصول ثابتة'],
        'asset_non_current' => [self::ASSETS, 'Other non-current assets', 'أصول غير متداولة أخرى'],
        'liability_payable' => [self::LIABILITIES, 'Supplier payables', 'ذمم الموردين الدائنة'],
        'liability_credit_card' => [self::LIABILITIES, 'Credit cards', 'بطاقات الائتمان'],
        'liability_current' => [self::LIABILITIES, 'Other current liabilities', 'التزامات متداولة أخرى'],
        'liability_non_current' => [self::LIABILITIES, 'Non-current liabilities', 'التزامات غير متداولة'],
        'equity' => [self::EQUITY, 'Capital and reserves', 'رأس المال والاحتياطيات'],
        'equity_retained' => [self::EQUITY, 'Retained earnings', 'أرباح محتجزة'],
        'equity_unaffected' => [self::EQUITY, 'Undistributed profit account', 'حساب الأرباح غير الموزعة'],
    ];

    /** Accounts Odoo keeps beside the balance sheet and not in it. */
    public const OFF_BALANCE = 'off_balance';

    /** Income and expense: what they come to is a result, not a balance. */
    private const RESULT_GROUPS = ['income', 'expense'];

    /** @return array<string, array{0: string, 1: string, 2: string}> */
    public static function balanceTypes(): array
    {
        return self::BALANCE;
    }

    public static function isResult(AccountBalance $account): bool
    {
        return in_array($account->group, self::RESULT_GROUPS, true);
    }

    /** @return array{en: string, ar: string} */
    public static function whyUnclassified(AccountBalance $account): array
    {
        return $account->type === null || $account->type === '' ? [
            'en' => 'Odoo gives this account no type, so it cannot be placed.',
            'ar' => 'لا يعطي أودو هذا الحساب نوعاً، فلا يمكن تحديد موضعه.',
        ] : [
            'en' => 'This statement has no place for the account type "'.$account->type.'".',
            'ar' => 'لا موضع في هذه القائمة لنوع الحساب «'.$account->type.'».',
        ];
    }

    /** @param  array<string, BigDecimal|null>  $amounts */
    public static function line(AccountBalance $account, array $amounts, ?string $note = null, ?string $noteAr = null): StatementLine
    {
        $name = $account->name !== '' ? $account->name : 'Account '.$account->accountOdooId;
        $nameAr = $account->name !== '' ? $account->name : 'الحساب '.$account->accountOdooId;

        return new StatementLine(
            'account:'.($account->accountOdooId ?? $account->code.':'.$account->type).':'.$account->type,
            StatementLine::ACCOUNT,
            $name,
            $nameAr,
            $amounts,
            account: $account->code === '' ? null : $account->code,
            accountOdooId: $account->accountOdooId,
            note: $note,
            noteAr: $noteAr,
        );
    }
}
