<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Audit\Checks;

use App\Domain\Access\Permissions;
use App\Domain\Business\AccountRoles;
use App\Domain\Intelligence\Audit\CheckResult;
use App\Domain\Intelligence\Audit\CompanyBooks;
use App\Domain\Intelligence\Audit\CompanyCheck;
use App\Domain\Intelligence\Audit\FigureTable;
use App\Domain\Intelligence\Audit\Suspects;
use App\Domain\Intelligence\Insights\Insight;
use App\Domain\Quality\Finding;
use Illuminate\Database\Query\Builder;

/**
 * Loans, their interest, and profit paid out.
 *
 * Listed so that each can be held against its agreement or the resolution that declared it. Whether
 * a limit was passed or a tax was due on any of them is a question for the rules in force and not
 * for the ledger.
 */
final class LoansAndDistributions extends CompanyCheck
{
    /** role, side (1 debit, -1 credit) → condition, en, ar */
    private const MOVEMENTS = [
        [AccountRoles::LOAN_RECEIVED, -1, 'loan_drawn', 'The company borrowed this amount.', 'اقترضت الشركة هذا المبلغ.'],
        [AccountRoles::LOAN_RECEIVED, 1, 'loan_repaid', 'The company repaid this amount of a loan.', 'سدّدت الشركة هذا المبلغ من قرض عليها.'],
        [AccountRoles::LOAN_GIVEN, 1, 'loan_lent', 'The company lent this amount.', 'أقرضت الشركة هذا المبلغ.'],
        [AccountRoles::LOAN_GIVEN, -1, 'loan_returned', 'This amount of a loan given was returned to the company.', 'أُعيد إلى الشركة هذا المبلغ من قرض منحته.'],
        [AccountRoles::LOAN_INTEREST, 1, 'interest_charged', 'Interest was recorded as a cost.', 'سُجِّلت فوائد على أنها تكلفة.'],
        [AccountRoles::LOAN_INTEREST, -1, 'interest_earned', 'Interest was recorded as earned.', 'سُجِّلت فوائد على أنها مكتسبة.'],
        [AccountRoles::DIVIDENDS, 1, 'distribution_debited', 'A distribution of profit was recorded or paid.', 'سُجِّل توزيع أرباح أو دُفع.'],
        [AccountRoles::DIVIDENDS, -1, 'distribution_credited', 'A distribution was declared and is owed, or an earlier one was taken back.', 'أُعلن توزيع أصبح مستحقاً، أو أُلغي توزيع سابق.'],
    ];

    public function key(): string
    {
        return 'loans_and_distributions';
    }

    public function title(): array
    {
        return self::said('Loans and dividends', 'القروض وتوزيعات الأرباح');
    }

    public function method(): array
    {
        return self::said(
            'Postings of the period to the accounts the company has named as loans received, loans given, loan interest and dividends are listed one entry at a time, with the total of each month. The terms of a loan and the resolution behind a dividend are not in the ledger and are not judged.',
            'تُسرَد ترحيلات المدة إلى الحسابات التي سمّتها الشركة قروضاً مستلَمة أو ممنوحة أو فوائد أو توزيعات أرباح، قيداً قيداً، مع إجمالي كل شهر. أما شروط القرض وقرار توزيع الأرباح فليست في دفتر الأستاذ ولا يُحكَم عليها.',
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
            'Keep the signed agreement with each loan and the owners\' resolution with each distribution. Compare the interest recorded with the rate in the agreement.',
            'احفظ مع كل قرض عقده الموقَّع ومع كل توزيع قرار الملّاك. وقارن الفوائد المسجَّلة بالسعر المتفق عليه في العقد.',
        );
    }

    public function permission(): ?string
    {
        return Permissions::LEGAL_VIEW_SENSITIVE_PARTIES;
    }

    protected function examineBooks(CompanyBooks $books): CheckResult
    {
        if (! $books->hasRead('ledger_lines', 'accounts')) {
            return self::unread(
                'The ledger or its chart of accounts has never been synchronised, so loans and dividends cannot be read.',
                'لم يُزامَن دفتر الأستاذ أو دليل حساباته قط، فلا يمكن قراءة القروض وتوزيعات الأرباح.',
            );
        }

        if (! $books->hasAccountsFor(...AccountRoles::OF_LOANS_AND_DISTRIBUTIONS)) {
            return CheckResult::notChecked(self::said(
                'No account has been named as a loan or a dividend account, so there is nothing to tell their postings from the rest by.',
                'لم يُسمَّ أي حساب على أنه لقرض أو لتوزيع أرباح، فلا يوجد ما يميّز ترحيلاتهما من غيرها.',
            ), CheckResult::ACCOUNTS_NOT_NAMED);
        }

        $lines = $books->during($books->linesOn(...AccountRoles::OF_LOANS_AND_DISTRIBUTIONS), 'l.date');
        $examined = (clone $lines)->distinct()->count('l.move_odoo_id');

        if ($examined === 0) {
            return self::nothing(
                'Nothing was posted to the loan and dividend accounts in this period.',
                'لم يُرحَّل شيء إلى حسابات القروض وتوزيعات الأرباح في هذه الفترة.',
            );
        }

        $suspects = new Suspects($books);

        foreach (self::MOVEMENTS as [$role, $side, $condition, $en, $ar]) {
            $suspects->add($condition, 'entry', self::said($en, $ar), OwnerMovements::rows(
                OwnerMovements::byEntry((clone $lines)->where('r.role', $role))->havingRaw('sum(l.balance::numeric) * ? > 0', [$side]),
                $books,
            ), OwnerMovements::describe());
        }

        return $suspects->result($examined, [
            'entries_examined' => $examined,
            ...$this->byMonth($books, $lines),
        ]);
    }

    /** @return array<string, mixed> */
    private function byMonth(CompanyBooks $books, Builder $lines): array
    {
        $net = static fn (string $role, int $side): string => "sum(l.balance::numeric * {$side}) filter (where r.role = '{$role}') as {$role}";

        return FigureTable::of('Each month', 'كل شهر', $books->currency, [
            FigureTable::month(),
            [AccountRoles::LOAN_RECEIVED, 'Borrowed less repaid', 'المقترَض مطروحاً منه المسدَّد'],
            [AccountRoles::LOAN_GIVEN, 'Lent less returned', 'المُقرَض مطروحاً منه المُعاد'],
            [AccountRoles::LOAN_INTEREST, 'Interest cost less interest earned', 'تكلفة الفوائد مطروحاً منها المكتسب'],
            [AccountRoles::DIVIDENDS, 'Distributions', 'التوزيعات'],
        ], (clone $lines)->groupByRaw('1')->orderByRaw('1')
            ->selectRaw("to_char(l.date, 'YYYY-MM') as month")
            ->selectRaw($net(AccountRoles::LOAN_RECEIVED, -1))
            ->selectRaw($net(AccountRoles::LOAN_GIVEN, 1))
            ->selectRaw($net(AccountRoles::LOAN_INTEREST, 1))
            ->selectRaw($net(AccountRoles::DIVIDENDS, 1))
            ->get()->map(static fn (object $row): array => (array) $row)->all());
    }
}
