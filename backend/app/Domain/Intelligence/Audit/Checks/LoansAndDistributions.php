<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Audit\Checks;

use App\Domain\Access\Permissions;
use App\Domain\Business\AccountRoles;
use App\Domain\Intelligence\Audit\CheckResult;
use App\Domain\Intelligence\Audit\CompanyBooks;
use App\Domain\Intelligence\Audit\CompanyCheck;
use App\Domain\Intelligence\Audit\DeclaredDividend;
use App\Domain\Intelligence\Audit\DeclaredDividends;
use App\Domain\Intelligence\Audit\FigureTable;
use App\Domain\Intelligence\Audit\NamesSensitiveEntries;
use App\Domain\Intelligence\Audit\Suspects;
use App\Domain\Intelligence\Insights\Insight;
use App\Domain\Quality\Finding;
use Brick\Math\BigDecimal;
use Illuminate\Database\Query\Builder;

/**
 * Loans, their interest, and profit paid out.
 *
 * Listed so that each can be held against its agreement. A distribution is held here against what the
 * owners decided. Whether a limit was passed or a tax was due on any of them is a question for the
 * rules in force and not for the ledger.
 */
final class LoansAndDistributions extends CompanyCheck implements NamesSensitiveEntries
{
    /** role, side (1 debit, -1 credit) → condition, en, ar */
    private const MOVEMENTS = [
        [AccountRoles::LOAN_RECEIVED, -1, 'loan_drawn', 'The company borrowed this amount.', 'اقترضت الشركة هذا المبلغ.'],
        [AccountRoles::LOAN_RECEIVED, 1, 'loan_repaid', 'The company repaid this amount of a loan.', 'سدّدت الشركة هذا المبلغ من قرض عليها.'],
        [AccountRoles::LOAN_GIVEN, 1, 'loan_lent', 'The company lent this amount.', 'أقرضت الشركة هذا المبلغ.'],
        [AccountRoles::LOAN_GIVEN, -1, 'loan_returned', 'This amount of a loan given was returned to the company.', 'أُعيد إلى الشركة هذا المبلغ من قرض منحته.'],
        [AccountRoles::LOAN_INTEREST, 1, 'interest_charged', 'Interest was recorded as a cost.', 'سُجِّلت فوائد على أنها تكلفة.'],
        [AccountRoles::LOAN_INTEREST, -1, 'interest_earned', 'Interest was recorded as earned.', 'سُجِّلت فوائد على أنها مكتسبة.'],
        [AccountRoles::DIVIDENDS, -1, 'distribution_credited', 'A distribution was declared and is owed, or an earlier one was taken back.', 'أُعلن توزيع أصبح مستحقاً، أو أُلغي توزيع سابق.'],
    ];

    /**
     * What a distribution is, by what the decisions on record have to say about it. One that they cover,
     * or that nothing could be held against, is listed as it stands.
     *
     * condition → en, ar
     */
    private const DISTRIBUTIONS = [
        'distribution_undecided' => [
            'A distribution was recorded or paid, and no decision of the owners to pay out profit is on record by its day.',
            'سُجِّل توزيع أو دُفع، ولا قرار مدوَّناً للملّاك بتوزيع أرباح حتى يومه.',
        ],
        'distribution_beyond_decided' => [
            'With this entry, more was distributed in the period than all the decisions of the owners on record by its day declared.',
            'بهذا القيد تجاوز ما وُزِّع في المدة كل ما أعلنته قرارات الملّاك المدوَّنة حتى يومه.',
        ],
        'distribution_debited' => ['A distribution of profit was recorded or paid.', 'سُجِّل توزيع أرباح أو دُفع.'],
    ];

    public function __construct(private readonly DeclaredDividends $decisions) {}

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
            'Postings of the period to the accounts the company has named as loans received, loans given, loan interest and dividends are listed one entry at a time, with the total of each month. Each distribution is held against the owners\' decisions on record by its day: whether there is one, and whether the period has distributed more than all of them declared. An entry that takes a distribution back is taken off again. The terms of a loan are not in the ledger and are not judged.',
            'تُسرَد ترحيلات المدة إلى الحسابات التي سمّتها الشركة قروضاً مستلَمة أو ممنوحة أو فوائد أو توزيعات أرباح، قيداً قيداً، مع إجمالي كل شهر. ويُقارَن كل توزيع بقرارات الملّاك المدوَّنة حتى يومه: هل يوجد قرار، وهل وُزّع في المدة أكثر مما أعلنته كلها. ويُطرح منها القيد الذي يُلغي توزيعاً. أما شروط القرض فليست في دفتر الأستاذ ولا يُحكَم عليها.',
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
            'Keep the signed agreement with each loan and compare the interest recorded with the rate in it. Where a distribution has no decision behind it, put the owners\' decision on record under governance, or correct the entry in Odoo.',
            'احفظ مع كل قرض عقده الموقَّع وقارن الفوائد المسجَّلة بالسعر المتفق عليه فيه. وحيث لا قرار خلف التوزيع، دوّن قرار الملّاك في الحوكمة أو صحّح القيد في أودو.',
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

        $declared = $this->decisions->of($books->companyId);
        [$held, $uncompared] = self::againstDecisions(
            OwnerMovements::rows(OwnerMovements::byEntry((clone $lines)->where('r.role', AccountRoles::DIVIDENDS)), $books)
                ->orderBy('on_date')->orderBy('odoo_id')->get()->all(),
            $declared,
        );

        foreach (self::DISTRIBUTIONS as $condition => [$en, $ar]) {
            $suspects->addListed($condition, 'entry', self::said($en, $ar), self::largestFirst($held[$condition] ?? []), OwnerMovements::describe());
        }

        return $suspects->result($examined, [
            'entries_examined' => $examined,
            ...$this->byMonth($books, $lines),
        ], [
            self::unjudged(
                $uncompared,
                'Distributions whose amount was not compared, because the owners decided on a dividend in another currency.',
                'توزيعات لم يُقارَن مبلغها لأن الملّاك قرروا توزيعاً بعملة أخرى.',
            ),
            self::leftOut(
                $declared === null && $held !== [],
                'No company on record is confirmed to be this one in Odoo, so no distribution was held against a decision of its owners.',
                'لا شركة مدوَّنة تأكّد أنها هذه الشركة في أودو، فلم يُقارَن أي توزيع بقرار لملّاكها.',
            ),
        ]);
    }

    /**
     * Each distribution of the period under what the decisions on record say about it, and how many could
     * not be compared by amount.
     *
     * What was distributed is added up as the days go by, and what was taken back comes off it again. It
     * never falls below nothing: a dividend that is declared before it is paid is owed first, and what is
     * owed was not paid out. Every decision ever put on record by the day counts as allowing it, so an
     * entry is only said to go beyond them where that holds whichever of them it was meant for.
     *
     * @param  list<object>  $entries  the earliest first
     * @param  ?list<DeclaredDividend>  $declared
     * @return array{0: array<string, list<object>>, 1: int}
     */
    private static function againstDecisions(array $entries, ?array $declared): array
    {
        $held = [];
        $uncompared = 0;
        $distributed = BigDecimal::zero();

        foreach ($entries as $entry) {
            $amount = BigDecimal::of((string) $entry->amount);
            $distributed = ($distributed->isNegative() ? BigDecimal::zero() : $distributed)->plus($amount);

            if (! $amount->isPositive()) {
                continue;
            }

            $by = array_filter($declared ?? [], static fn (DeclaredDividend $one): bool => $one->hadBeenDecidedBy(substr((string) $entry->on_date, 0, 10)));
            $alike = array_filter($by, static fn (DeclaredDividend $one): bool => $one->currency === (string) $entry->currency);
            $allowed = array_reduce($alike, static fn (BigDecimal $sum, DeclaredDividend $one): BigDecimal => $sum->plus($one->amount), BigDecimal::zero());
            $isBeyond = $declared !== null && $distributed->isGreaterThan($allowed);
            // A decision in another currency may be what allowed it, and no rate says how much of it.
            $isOpen = $isBeyond && count($by) !== count($alike);
            $uncompared += $isOpen ? 1 : 0;

            $held[match (true) {
                $declared !== null && $by === [] => 'distribution_undecided',
                $isBeyond && ! $isOpen => 'distribution_beyond_decided',
                default => 'distribution_debited',
            }][] = $entry;
        }

        return [$held, $uncompared];
    }

    /**
     * @param  list<object>  $entries
     * @return list<object>
     */
    private static function largestFirst(array $entries): array
    {
        usort($entries, static fn (object $one, object $other): int => BigDecimal::of((string) $other->amount)->compareTo((string) $one->amount));

        return $entries;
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
