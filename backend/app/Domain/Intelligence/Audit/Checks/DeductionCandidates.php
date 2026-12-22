<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Audit\Checks;

use App\Domain\Access\Permissions;
use App\Domain\Business\ExpenseCategory;
use App\Domain\Intelligence\Audit\CheckResult;
use App\Domain\Intelligence\Audit\CompanyBooks;
use App\Domain\Intelligence\Audit\CompanyCheck;
use App\Domain\Intelligence\Audit\DeductionRule;
use App\Domain\Intelligence\Audit\DeductionRules;
use App\Domain\Intelligence\Audit\Fact;
use App\Domain\Intelligence\Audit\Suspects;
use App\Domain\Intelligence\Insights\Insight;
use App\Domain\Quality\Finding;
use App\Models\Invoice;
use Illuminate\Database\Query\Builder;

/**
 * Costs of a kind an approved rule lets a tax be reduced by, waiting for somebody to review them.
 *
 * The only thing established here is the kind of cost. Whether it was for the business, whether the
 * paper is good and whether a limit applies are decided by a person, so a row always says that it
 * needs review and what is still missing. There is no other state it can be in.
 */
final class DeductionCandidates extends CompanyCheck
{
    public const REVIEW_REQUIRED = 'review_required';

    public function __construct(private readonly DeductionRules $rules) {}

    public function key(): string
    {
        return 'deduction_candidates';
    }

    public function title(): array
    {
        return self::said('Costs that may be deductible', 'تكاليف قد تكون قابلة للخصم');
    }

    public function method(): array
    {
        return self::said(
            'Where an approved rule names kinds of cost that a tax may be reduced by, the accounts classified as those kinds are listed with what was posted to them, separating what a supplier\'s bill stands behind from what was typed by hand. Each is a candidate for review with its missing evidence named. None is settled here, and without an approved rule nothing is listed.',
            'حيث تسمّي قاعدة معتمدة أنواعاً من التكاليف يجوز أن تُخفَّض بها ضريبة، تُسرَد الحسابات المصنَّفة ضمن تلك الأنواع مع ما رُحِّل إليها، مفصولاً ما تسنده فاتورة مورّد عمّا أُدخل يدوياً. وكلٌّ منها مرشح للمراجعة مع بيان الدليل الناقص. ولا يُحسَم شيء هنا، وبغير قاعدة معتمدة لا يُسرَد شيء.',
        );
    }

    public function severity(): string
    {
        return Insight::INFORMATIONAL;
    }

    public function confidence(): string
    {
        return Finding::WARNING;
    }

    public function remediation(): array
    {
        return self::said(
            'Give each candidate to your tax adviser with the supplier\'s document and what the cost was for. Nothing is deducted because it appears here.',
            'قدِّم كل مرشح إلى مستشارك الضريبي مع مستند المورّد وبيان الغرض من التكلفة. ولا يُخصَم شيء لمجرد ظهوره هنا.',
        );
    }

    public function permission(): ?string
    {
        return Permissions::FINANCE_VIEW_EXPENSES;
    }

    protected function examineBooks(CompanyBooks $books): CheckResult
    {
        $rules = $this->rules->inForce($books->companyId, $books->to());

        if ($rules === []) {
            return CheckResult::notChecked(self::said(
                'No approved rule says which costs may be deducted, so no cost can be put forward as a candidate.',
                'لا توجد قاعدة معتمدة تبيّن التكاليف القابلة للخصم، فلا يمكن ترشيح أي تكلفة.',
            ), CheckResult::NO_RULE_IN_FORCE);
        }

        if (! $books->hasRead('ledger_lines', 'accounts')) {
            return self::unread(
                'The ledger or its chart of accounts has never been synchronised, so costs cannot be read.',
                'لم يُزامَن دفتر الأستاذ أو دليل حساباته قط، فلا يمكن قراءة التكاليف.',
            );
        }

        $costs = $books->during($books->table('accounting_entry_lines', 'l'), 'l.date')
            ->leftJoin('expense_account_categories as c', 'c.accounting_account_id', '=', 'l.accounting_account_id')
            ->where('l.move_state', 'posted')
            ->where('l.internal_group', 'expense');
        $examined = (clone $costs)->distinct()->count('l.accounting_account_id');

        if ($examined === 0) {
            return self::nothing('No cost was posted in this period.', 'لم تُرحَّل أي تكلفة في هذه الفترة.');
        }

        $suspects = new Suspects($books);

        foreach ($rules as $rule) {
            $ofItsKind = (clone $costs)->whereIn('c.category', $rule->categories);

            $suspects
                ->add('candidate_with_a_bill', 'account', self::said(
                    'A cost of a kind that may be deductible, on suppliers\' bills. It needs review.',
                    'تكلفة من نوع قد يكون قابلاً للخصم، على فواتير مورّدين. تحتاج إلى مراجعة.',
                ), self::byAccount((clone $ofItsKind)->whereIn('l.move_type', Invoice::SUPPLIER_TYPES)), self::describe($books, $rule, self::said(
                    'The bills themselves are not held here, so what was bought and for whom has not been seen.',
                    'الفواتير نفسها غير محفوظة هنا، فلم يُطَّلع على ما اشتُري ولمن.',
                )), monthsAreListed: true)
                ->add('candidate_without_a_bill', 'account', self::said(
                    'A cost of a kind that may be deductible, with no supplier\'s bill behind it. It needs review.',
                    'تكلفة من نوع قد يكون قابلاً للخصم ولا تسندها فاتورة مورّد. تحتاج إلى مراجعة.',
                ), self::byAccount((clone $ofItsKind)->where(static fn (Builder $query): Builder => $query
                    ->whereNull('l.move_type')->orWhereNotIn('l.move_type', Invoice::SUPPLIER_TYPES))), self::describe($books, $rule, self::said(
                        'No supplier\'s bill stands behind these postings.',
                        'لا تسند هذه الترحيلات فاتورة مورّد.',
                    )), monthsAreListed: true);
        }

        return $suspects->result($examined, ['accounts_examined' => $examined], [self::unjudged(
            (clone $costs)->whereNull('c.id')->distinct()->count('l.accounting_account_id'),
            'Accounts nobody has classified, so the kind of cost on them is not known.',
            'حسابات لم يصنّفها أحد، فلا يُعرَف نوع التكلفة فيها.',
        )]);
    }

    private static function byAccount(Builder $costs): Builder
    {
        return $costs->groupBy('l.accounting_account_id', 'l.account_odoo_id', 'l.account_code', 'l.company_currency_code', 'c.category')
            ->havingRaw('sum(l.balance::numeric) > 0')
            ->selectRaw('l.accounting_account_id as record_id, l.account_odoo_id as odoo_id, l.account_code as reference, max(l.date) as on_date')
            // Payroll is read under a permission of its own, so its amount travels as a value that
            // asks for it and never as the figure on the row.
            ->selectRaw("case when c.category = '".ExpenseCategory::PAYROLL."' then null else sum(l.balance::numeric) end as amount")
            ->selectRaw('sum(l.balance::numeric) as posted, c.category, l.company_currency_code as currency')
            ->selectRaw("string_agg(distinct to_char(l.date, 'YYYY-MM'), ',') as months");
    }

    /** @param  array{en: string, ar: string}  $gap */
    private static function describe(CompanyBooks $books, DeductionRule $rule, array $gap): \Closure
    {
        return static function (object $row) use ($books, $rule, $gap): array {
            $posted = Fact::money('Posted', 'المُرحَّل', $row->posted, $books->currency);

            return [
                'review' => self::REVIEW_REQUIRED,
                'rule_version_id' => $rule->versionId,
                'values' => [
                    Fact::words('Status', 'الحالة', 'Needs review', 'يحتاج إلى مراجعة'),
                    $row->category === ExpenseCategory::PAYROLL
                        ? Fact::behind($posted, Permissions::FINANCE_VIEW_PAYROLL_EXPENSES)
                        : $posted,
                    Fact::words('Missing evidence', 'الدليل الناقص', $gap['en'], $gap['ar']),
                    Fact::words('What the rule asks for', 'ما تطلبه القاعدة', $rule->evidence['en'], $rule->evidence['ar']),
                ],
            ];
        };
    }
}
