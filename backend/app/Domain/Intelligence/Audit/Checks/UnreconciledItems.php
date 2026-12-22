<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Audit\Checks;

use App\Domain\Access\Permissions;
use App\Domain\Intelligence\Audit\CheckResult;
use App\Domain\Intelligence\Audit\CompanyBooks;
use App\Domain\Intelligence\Audit\CompanyCheck;
use App\Domain\Intelligence\Audit\Fact;
use App\Domain\Intelligence\Audit\Suspects;
use App\Domain\Intelligence\Insights\Insight;
use App\Domain\Quality\Finding;
use Illuminate\Database\Query\Builder;

/**
 * Bank and cash items still waiting on a clearing account.
 *
 * Odoo posts a payment to an account that should come to nothing once the bank confirms it. What is
 * still open there long afterwards is either money the bank never moved or a statement nobody
 * matched, and the ledger alone cannot say which. `BankStatementAgreement` asks the bank's side.
 */
final class UnreconciledItems extends CompanyCheck
{
    private const OPEN_AFTER_DAYS = 30;

    public function key(): string
    {
        return 'unreconciled_items';
    }

    public function title(): array
    {
        return self::said('Bank and cash items left open', 'بنود بنكية ونقدية بقيت مفتوحة');
    }

    public function method(): array
    {
        return self::said(
            'Lines posted by bank and cash journals to accounts that Odoo marks for matching are read with what is still open on each. A line that is open more than '.self::OPEN_AFTER_DAYS.' days after its date is reported, whole or in part.',
            'تُقرأ السطور التي رحّلتها دفاتر البنك والنقد إلى حسابات يعدّها أودو للمطابقة مع ما بقي مفتوحاً من كل منها. ويُذكَر كل سطر بقي مفتوحاً كله أو بعضه بعد أكثر من '.self::OPEN_AFTER_DAYS.' يوماً من تاريخه.',
        );
    }

    public function severity(): string
    {
        return Insight::NOTABLE;
    }

    public function confidence(): string
    {
        return Finding::WARNING;
    }

    public function remediation(): array
    {
        return self::said(
            'Open the bank reconciliation in Odoo and match the item with the statement line it belongs to. If the bank never moved the money, cancel the payment there and record why.',
            'افتح التسوية البنكية في أودو وطابق البند مع سطر كشف الحساب الذي يخصه. وإن لم يحرّك البنك المبلغ قط فألغِ الدفعة هناك ودوِّن السبب.',
        );
    }

    public function permission(): ?string
    {
        return Permissions::FINANCE_VIEW_BANK_BALANCES;
    }

    protected function examineBooks(CompanyBooks $books): CheckResult
    {
        if (! $books->hasRead('ledger_lines', 'accounts')) {
            return self::unread(
                'The ledger or its chart of accounts has never been synchronised, so open bank items cannot be read.',
                'لم يُزامَن دفتر الأستاذ أو دليل حساباته قط، فلا يمكن قراءة البنود البنكية المفتوحة.',
            );
        }

        $lines = $books->during($books->table('accounting_entry_lines', 'l'), 'l.date')
            ->join('accounting_accounts as a', 'a.id', '=', 'l.accounting_account_id')
            ->where('a.reconcile', true)
            ->where('l.move_state', 'posted')
            ->whereIn('l.journal_type', ['bank', 'cash'])
            ->whereIn('l.account_type', ['asset_current', 'liability_current']);
        $examined = (clone $lines)->count();

        if ($examined === 0) {
            return self::nothing(
                'No bank or cash entry of this period passed through an account that waits to be matched.',
                'لم يمر أي قيد بنكي أو نقدي في هذه الفترة بحساب ينتظر المطابقة.',
            );
        }

        $open = (clone $lines)->whereRaw('l.amount_residual::numeric <> 0');
        $old = "l.date < '{$books->today()}'::date - ".self::OPEN_AFTER_DAYS;

        return (new Suspects($books))
            ->add('nothing_matched', 'ledger_line', self::said(
                'Nothing has been matched with this item.',
                'لم يُطابَق هذا البند بشيء.',
            ), self::rows((clone $open)->whereRaw($old)->whereRaw('abs(l.amount_residual::numeric) >= abs(l.balance::numeric)')), self::describe())
            ->add('matched_with_a_remainder', 'ledger_line', self::said(
                'This item was matched in part and the rest is still open.',
                'طوبق هذا البند جزئياً وما زال الباقي مفتوحاً.',
            ), self::rows((clone $open)->whereRaw($old)->whereRaw('abs(l.amount_residual::numeric) < abs(l.balance::numeric)')), self::describe())
            ->result($examined, ['items_examined' => $examined], [self::unjudged(
                (clone $open)->whereRaw("not ({$old})")->count(),
                'Items of the last '.self::OPEN_AFTER_DAYS.' days that the bank may simply not have confirmed yet.',
                'بنود من آخر '.self::OPEN_AFTER_DAYS.' يوماً قد لا يكون البنك أكدها بعد فحسب.',
            )]);
    }

    private static function rows(Builder $query): Builder
    {
        return $query->selectRaw('l.id as record_id, l.odoo_id, l.partner_odoo_id as party_odoo_id, l.move_name as reference, l.date as on_date')
            ->selectRaw('l.amount_residual as amount, l.company_currency_code as currency, l.balance, a.code, a.name as account');
    }

    private static function describe(): \Closure
    {
        return static fn (object $row): array => ['values' => [
            Fact::text('Account', 'الحساب', trim($row->code.' '.$row->account)),
            Fact::money('Posted', 'المُرحَّل', ltrim((string) $row->balance, '-'), (string) $row->currency),
        ]];
    }
}
