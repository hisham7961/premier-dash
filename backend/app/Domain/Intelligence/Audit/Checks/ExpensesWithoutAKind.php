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

/**
 * Expense accounts whose kind neither Odoo nor anybody here has said, with what was posted on each.
 *
 * What every expense of the period comes to is split into the kinds that are known and the rest, and the
 * rest is what the accounts found here come to.
 */
final class ExpensesWithoutAKind extends CompanyCheck
{
    public function key(): string
    {
        return 'expenses_without_a_kind';
    }

    public function title(): array
    {
        return self::said('Expenses of a kind not known', 'مصروفات غير معروفة الصنف');
    }

    public function method(): array
    {
        return self::said(
            'Posted lines on expense accounts in the period are added up for each account whose kind Odoo does not give and nobody here has had approved for those days. One account is one finding, whatever the number of its lines. What these accounts come to and what is posted under known kinds are together every expense of the period.',
            'تُجمَع سطور حسابات المصروفات المُرحَّلة في المدة لكل حساب لا يذكر أودو صنفه ولم يُعتمد له هنا صنف لتلك الأيام. والحساب الواحد نتيجة واحدة مهما كثرت سطوره. ومجموع هذه الحسابات مع ما رُحِّل تحت أصناف معروفة هو كل مصروفات المدة.',
        );
    }

    public function severity(): string
    {
        return Insight::NOTABLE;
    }

    public function confidence(): string
    {
        return Finding::CONFIRMED;
    }

    public function remediation(): array
    {
        return self::said(
            'Give the account a type in Odoo, or propose a kind for it on the page of expense accounts without a kind. Until then its amount is in the net profit and stands beside the operating expenses.',
            'حدِّد نوع الحساب في أودو، أو اقترح له صنفاً في صفحة حسابات المصروفات التي لا صنف لها. وإلى ذلك الحين يبقى مبلغه في صافي الربح ويُذكر إلى جانب المصروفات التشغيلية.',
        );
    }

    public function permission(): ?string
    {
        return Permissions::FINANCE_VIEW_EXPENSES;
    }

    protected function examineBooks(CompanyBooks $books): CheckResult
    {
        if (! $books->hasRead('ledger_lines', 'accounts')) {
            return self::unread(
                'The ledger or its chart of accounts has never been synchronised, so expenses cannot be read by account.',
                'لم يُزامَن دفتر الأستاذ أو دليل حساباته قط، فلا يمكن قراءة المصروفات حسب الحساب.',
            );
        }

        $lines = $books->during($books->table('accounting_entry_lines', 'l'), 'l.date')
            ->where('l.move_state', 'posted')
            ->where('l.internal_group', 'expense');
        $examined = (clone $lines)->distinct()->count('l.account_odoo_id');

        if ($examined === 0) {
            return self::nothing('No expense was posted in this period.', 'لم يُرحَّل في هذه الفترة أي مصروف.');
        }

        $unknown = (clone $lines)->whereNull('l.account_type')->whereNull('l.classified_kind');

        return (new Suspects($books))
            ->add('no_kind', 'account', self::said(
                'Expenses were posted to this account, and what kind of expense it is for is not known.',
                'رُحِّلت مصروفات على هذا الحساب، ولا يُعرف لأي نوع من المصروفات هو.',
            ), (clone $unknown)
                ->join('accounting_accounts as a', 'a.id', '=', 'l.accounting_account_id')
                ->groupBy('a.id', 'a.odoo_id', 'a.code', 'a.name', 'l.company_currency_code')
                ->selectRaw("a.id as record_id, a.odoo_id, concat_ws(' ', a.code, a.name) as reference, max(l.date) as on_date")
                ->selectRaw('sum(l.balance::numeric) as amount, l.company_currency_code as currency')
                ->selectRaw("count(*) as lines, string_agg(distinct to_char(l.date, 'YYYY-MM'), ',') as months"),
                static fn (object $row): array => [
                    'values' => [
                        Fact::money('Posted', 'المُرحَّل', $row->amount, (string) $row->currency),
                        Fact::count('Lines', 'السطور', $row->lines),
                        Fact::date('From', 'من', $books->from()),
                        Fact::date('To', 'إلى', $books->to()),
                    ],
                ], monthsAreListed: true)
            ->result($examined, ['expense_accounts_examined' => $examined], [self::unjudged(
                (clone $unknown)->whereNull('l.accounting_account_id')->count(),
                'Lines whose account is not in the copied chart of accounts, so its kind could not be looked up.',
                'سطور حسابها غير موجود في دليل الحسابات المنسوخ، فتعذّر معرفة صنفه.',
            )]);
    }
}
