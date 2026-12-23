<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Audit\Checks;

use App\Domain\Access\Permissions;
use App\Domain\Business\ExpenseCategory;
use App\Domain\Intelligence\Audit\CheckResult;
use App\Domain\Intelligence\Audit\CompanyBooks;
use App\Domain\Intelligence\Audit\CompanyCheck;
use App\Domain\Intelligence\Audit\Fact;
use App\Domain\Intelligence\Audit\Suspects;
use App\Domain\Intelligence\Insights\Insight;
use App\Domain\Quality\Finding;
use App\Models\AccountingEntryLine;

/**
 * Money spent on accounts nobody has said the kind of.
 *
 * The company's own classification is what is read. An account's name is never used to guess one:
 * "Rent" is a kind of expense in one chart and a recharge to a tenant in the next. Accounts that
 * Odoo itself types as cost of sales or depreciation are classified without anybody's help and are
 * never reported.
 */
final class UnclassifiedExpenses extends CompanyCheck
{
    public function key(): string
    {
        return 'unclassified_expenses';
    }

    public function title(): array
    {
        return self::said('Expenses on unclassified accounts', 'مصروفات على حسابات غير مصنَّفة');
    }

    public function method(): array
    {
        return self::said(
            'Posted lines on expense accounts in the period are added up for each account the company has given no expense category. One account is one finding, whatever the number of its lines. Cost of sales and depreciation are recognised by the kind of the account, and need no category.',
            'تُجمَع سطور حسابات المصروفات المُرحَّلة في المدة لكل حساب لم تعطه الشركة تصنيفاً للمصروف. والحساب الواحد نتيجة واحدة مهما كثرت سطوره. وتُعرَف تكلفة المبيعات والإهلاك من صنف الحساب ولا تحتاجان تصنيفاً.',
        );
    }

    public function severity(): string
    {
        return Insight::INFORMATIONAL;
    }

    public function confidence(): string
    {
        return Finding::CONFIRMED;
    }

    public function remediation(): array
    {
        return self::said(
            'Give the account a category on the account categories page of the settings. Until then its amounts are in every expense total and in no expense category.',
            'أعطِ الحساب تصنيفاً في صفحة تصنيفات الحسابات ضمن الإعدادات. وإلى ذلك الحين تدخل مبالغه في كل إجمالي للمصروفات ولا تدخل في أي تصنيف.',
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

        // What the money went on is asked of an account of no known kind as well. Its kind is another
        // question, and `ExpensesWithoutAKind` asks it.
        $lines = AccountingEntryLine::whereKindIsNot(
            $books->during($books->table('accounting_entry_lines', 'l'), 'l.date')
                ->where('l.move_state', 'posted')
                ->where('l.internal_group', 'expense'),
            array_merge(...array_values(ExpenseCategory::discoverable())),
            'l',
        );

        $examined = (clone $lines)->distinct()->count('l.account_odoo_id');

        if ($examined === 0) {
            return self::nothing(
                'No expense other than cost of sales and depreciation was posted in this period.',
                'لم يُرحَّل في هذه الفترة أي مصروف غير تكلفة المبيعات والإهلاك.',
            );
        }

        return (new Suspects($books))
            ->add('no_expense_category', 'account', self::said(
                'Expenses were posted to this account and nobody has given it a category.',
                'رُحِّلت مصروفات على هذا الحساب ولم يعطه أحد تصنيفاً.',
            ), (clone $lines)
                ->join('accounting_accounts as a', 'a.id', '=', 'l.accounting_account_id')
                ->whereNotExists(static fn ($query) => $query
                    ->selectRaw('1')
                    ->from('expense_account_categories as c')
                    // Matched on the account alone: a chart two companies share is copied as one
                    // set of accounts, and belongs to whichever of them was read first.
                    ->whereColumn('c.accounting_account_id', 'l.accounting_account_id'))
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
                (clone $lines)->whereNull('l.accounting_account_id')->count(),
                'Lines whose account is not in the copied chart of accounts, so no category could be looked up for them.',
                'سطور حسابها غير موجود في دليل الحسابات المنسوخ، فتعذّر البحث عن تصنيف لها.',
            )]);
    }
}
