<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Audit\Checks;

use App\Domain\Access\Permissions;
use App\Domain\Business\ExpenseCategory;
use App\Domain\Intelligence\Audit\CheckResult;
use App\Domain\Intelligence\Audit\CompanyBooks;
use App\Domain\Intelligence\Audit\CompanyCheck;
use App\Domain\Intelligence\Audit\DeductionLaw;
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
            'Where an approved rule names a kind of cost that a tax on profit may be reduced by, the accounts classified as that kind are listed with what was posted to them on the days the rule covered this company, separating what a supplier\'s bill stands behind from what was typed by hand. A rule with a condition is judged month by month, by what was on record at the end of each. Every cost listed is a candidate for review with its missing evidence named. None is settled here, and without an approved rule nothing is listed.',
            'حيث تسمّي قاعدة معتمدة نوعاً من التكاليف يجوز أن تُخفَّض به ضريبة على الربح، تُسرَد الحسابات المصنَّفة ضمن ذلك النوع مع ما رُحِّل إليها في الأيام التي شملت فيها القاعدة هذه الشركة، مفصولاً ما تسنده فاتورة مورّد عمّا أُدخل يدوياً. وتُقيَّم القاعدة المشروطة شهراً بشهر بحسب ما كان مسجَّلاً في نهاية كل شهر. وكل تكلفة مسرودة مرشحة للمراجعة مع بيان الدليل الناقص. ولا يُحسَم شيء هنا، وبغير قاعدة معتمدة لا يُسرَد شيء.',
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
        $law = $this->rules->during($books->companyId, $books->from(), $books->to());

        if ($law->rules === []) {
            return self::noRuleFor($law);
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

        // One row for an account, whatever number of rules speak about it: a rule and the one that
        // replaced it, or the country's and the emirate's, make it one candidate and not two.
        $candidates = (clone $costs)->where(static function (Builder $any) use ($law): void {
            foreach ($law->rules as $rule) {
                $any->orWhere(static fn (Builder $one): Builder => $one
                    ->where('c.category', $rule->category)
                    ->where(static fn (Builder $days) => self::onItsDays($days, $rule)));
            }
        });

        $suspects = (new Suspects($books))
            ->add('candidate_with_a_bill', 'account', self::said(
                'A cost of a kind that may be deductible, on suppliers\' bills. It needs review.',
                'تكلفة من نوع قد يكون قابلاً للخصم، على فواتير مورّدين. تحتاج إلى مراجعة.',
            ), self::byAccount((clone $candidates)->whereIn('l.move_type', Invoice::SUPPLIER_TYPES), $law), self::describe($books, $law, self::said(
                'The bills themselves are not held here, so what was bought and for whom has not been seen.',
                'الفواتير نفسها غير محفوظة هنا، فلم يُطَّلع على ما اشتُري ولمن.',
            )), monthsAreListed: true)
            ->add('candidate_without_a_bill', 'account', self::said(
                'A cost of a kind that may be deductible, with no supplier\'s bill behind it. It needs review.',
                'تكلفة من نوع قد يكون قابلاً للخصم ولا تسندها فاتورة مورّد. تحتاج إلى مراجعة.',
            ), self::byAccount((clone $candidates)->where(static fn (Builder $query): Builder => $query
                ->whereNull('l.move_type')->orWhereNotIn('l.move_type', Invoice::SUPPLIER_TYPES)), $law), self::describe($books, $law, self::said(
                    'No supplier\'s bill stands behind these postings.',
                    'لا تسند هذه الترحيلات فاتورة مورّد.',
                )), monthsAreListed: true);

        $named = array_column($law->rules, 'category');
        $accounts = static fn (Builder $some): int => $some->distinct()->count('l.accounting_account_id');

        return $suspects->result($examined, ['accounts_examined' => $examined], [
            self::unjudged(
                $accounts((clone $costs)->whereNull('c.id')),
                'Accounts nobody has classified, so the kind of cost on them is not known.',
                'حسابات لم يصنّفها أحد، فلا يُعرَف نوع التكلفة فيها.',
            ),
            self::unjudged(
                $accounts((clone $costs)->whereNotNull('c.id')->whereNotIn('c.category', $named)),
                'Accounts of a kind of cost that no approved rule speaks about, so nothing is said of them.',
                'حسابات من نوع تكاليف لا تتناوله أي قاعدة معتمدة، فلا يُقال عنها شيء.',
            ),
            self::unjudged(
                $law->daysWithoutARule($books->from(), $books->to()),
                'Days of this period on which no approved rule covered this company. Costs posted on them were left out.',
                'أيام من هذه الفترة لم تشمل فيها هذه الشركةَ أي قاعدة معتمدة. وقد استُبعدت التكاليف المُرحَّلة فيها.',
            ),
            self::rulesNotSettled($law),
        ]);
    }

    private static function noRuleFor(DeductionLaw $law): CheckResult
    {
        if ($law->unknown !== null) {
            return CheckResult::notChecked($law->unknown, CheckResult::NOT_CLASSIFIED);
        }

        if ($law->notSettled !== []) {
            return CheckResult::notChecked(self::said(
                'Whether the approved rules on deductible costs cover this company is not settled, because nobody has recorded what decides it, or two versions of a rule claim the same days: '.self::titles($law, 'en', ', ').'.',
                'لم يُحسَم هل تشمل القواعد المعتمدة بشأن التكاليف القابلة للخصم هذه الشركة، لأن أحداً لم يسجّل ما يحدِّد ذلك، أو لأن نسختين من قاعدة واحدة تتنازعان الأيام نفسها: '.self::titles($law, 'ar', '، ').'.',
            ), CheckResult::NOT_CLASSIFIED);
        }

        return CheckResult::notChecked(self::said(
            'No approved rule on deductible costs covered this company in this period, so no cost can be put forward as a candidate.',
            'لم تشمل هذه الشركةَ في هذه الفترة أي قاعدة معتمدة بشأن التكاليف القابلة للخصم، فلا يمكن ترشيح أي تكلفة.',
        ), CheckResult::NO_RULE_IN_FORCE);
    }

    /** @return array{count: ?int, en: string, ar: string} */
    private static function rulesNotSettled(DeductionLaw $law): array
    {
        return self::unjudged(
            count($law->notSettled),
            'Approved rules that were not applied on some days or on any, because nobody has recorded what decides whether they cover this company, or two versions of a rule claim the same days: '.self::titles($law, 'en', ', ').'.',
            'قواعد معتمدة لم تُطبَّق في بعض الأيام أو فيها كلها، لأن أحداً لم يسجّل ما يحدِّد انطباقها على هذه الشركة، أو لأن نسختين من قاعدة واحدة تتنازعان الأيام نفسها: '.self::titles($law, 'ar', '، ').'.',
        );
    }

    /** The rules nobody can settle, by name, so that whoever keeps the facts knows what to look for. */
    private static function titles(DeductionLaw $law, string $language, string $between): string
    {
        return implode($between, array_column($law->notSettled, $language));
    }

    /** The postings dated while a rule covered the company. */
    private static function onItsDays(Builder $postings, DeductionRule $rule): Builder
    {
        foreach ($rule->days as $days) {
            $postings->orWhereBetween('l.date', $days);
        }

        return $postings;
    }

    private static function byAccount(Builder $costs, DeductionLaw $law): Builder
    {
        // Which rules an account's postings fell under. The days decide it here, and the kind of
        // cost when the row is described.
        foreach ($law->rules as $place => $rule) {
            $costs->selectRaw(
                'bool_or('.implode(' or ', array_fill(0, count($rule->days), 'l.date between ? and ?')).') as under_'.$place,
                array_merge(...$rule->days),
            );
        }

        return $costs->leftJoin('accounting_accounts as a', 'a.id', '=', 'l.accounting_account_id')
            ->groupBy('l.accounting_account_id', 'l.account_odoo_id', 'l.account_code', 'a.name', 'l.company_currency_code', 'c.category')
            ->havingRaw('sum(l.balance::numeric) > 0')
            ->selectRaw("l.accounting_account_id as record_id, l.account_odoo_id as odoo_id, concat_ws(' ', l.account_code, a.name) as reference, max(l.date) as on_date")
            // Payroll is read under a permission of its own, so its amount travels as a value that
            // asks for it and never as the figure on the row.
            ->selectRaw("case when c.category = '".ExpenseCategory::PAYROLL."' then null else sum(l.balance::numeric) end as amount")
            ->selectRaw('sum(l.balance::numeric) as posted, c.category, l.company_currency_code as currency')
            ->selectRaw("string_agg(distinct to_char(l.date, 'YYYY-MM'), ',') as months");
    }

    /** @param  array{en: string, ar: string}  $gap */
    private static function describe(CompanyBooks $books, DeductionLaw $law, array $gap): \Closure
    {
        return static function (object $row) use ($books, $law, $gap): array {
            $posted = Fact::money('Posted', 'المُرحَّل', $row->posted, $books->currency);
            $under = array_values(array_filter(
                $law->rules,
                static fn (DeductionRule $rule, int $place): bool => $rule->category === $row->category && $row->{'under_'.$place},
                ARRAY_FILTER_USE_BOTH,
            ));

            return [
                'review' => self::REVIEW_REQUIRED,
                'rule_version_ids' => array_column($under, 'versionId'),
                'values' => [
                    Fact::words('Status', 'الحالة', 'Needs review', 'يحتاج إلى مراجعة'),
                    $row->category === ExpenseCategory::PAYROLL
                        ? Fact::behind($posted, Permissions::FINANCE_VIEW_PAYROLL_EXPENSES)
                        : $posted,
                    Fact::date('From', 'من', $books->from()),
                    Fact::date('To', 'إلى', $books->to()),
                    Fact::words('Missing evidence', 'الدليل الناقص', $gap['en'], $gap['ar']),
                    ...array_merge(...array_map(static fn (DeductionRule $rule): array => self::theRule($books, $rule), $under)),
                ],
            ];
        };
    }

    /**
     * What a rule says of a cost, and the days it counted for where they are not the whole period.
     *
     * @return list<array<string, mixed>>
     */
    private static function theRule(CompanyBooks $books, DeductionRule $rule): array
    {
        $said = [
            Fact::words('The rule', 'القاعدة', $rule->title['en'], $rule->title['ar']),
            Fact::words('What the rule asks for', 'ما تطلبه القاعدة', $rule->evidence['en'], $rule->evidence['ar']),
        ];

        if ($rule->restriction !== null) {
            $said[] = Fact::words('What the rule limits it to', 'ما تقصره القاعدة عليه', $rule->restriction['en'], $rule->restriction['ar']);
        }

        foreach ($rule->days as [$first, $last]) {
            if ($first > $books->from()) {
                $said[] = Fact::date('Counted from', 'تُحتسب من', $first);
            }

            if ($last < $books->to()) {
                $said[] = Fact::date('Counted to', 'تُحتسب حتى', $last);
            }
        }

        return $said;
    }
}
