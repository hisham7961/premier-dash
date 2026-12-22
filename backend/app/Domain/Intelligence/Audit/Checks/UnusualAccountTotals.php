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
use App\Domain\Intelligence\Forecast\Anomaly;
use App\Domain\Intelligence\Forecast\AnomalyDetector;
use App\Domain\Intelligence\Forecast\Series;
use App\Domain\Intelligence\Grain;
use App\Domain\Intelligence\Insights\Insight;
use App\Domain\Quality\Finding;
use Carbon\CarbonImmutable;

/**
 * Months in which an expense account does not look like itself.
 *
 * The question is put to the detector the rest of the platform already uses for a measured series,
 * so a month that is unusual here is unusual by the same reading everywhere. It says that a total
 * is far from the account's own habit, and nothing about why.
 */
final class UnusualAccountTotals extends CompanyCheck
{
    private const MONTHS = 24;

    public function __construct(private readonly AnomalyDetector $detector) {}

    public function key(): string
    {
        return 'unusual_account_totals';
    }

    public function title(): array
    {
        return self::said('Expense totals out of their usual range', 'إجماليات مصروفات خارج نطاقها المعتاد');
    }

    public function method(): array
    {
        return self::said(
            'The monthly total of each expense account is compared with the typical month of the same account over the '.self::MONTHS.' months that end with the period. A month far outside the usual spread of that account is reported with both figures, and so is a month without any posting where there usually is one. An account needs at least '.AnomalyDetector::FLOOR.' months of postings to have a usual range.',
            'يُقارَن الإجمالي الشهري لكل حساب مصروفات بالشهر المعتاد للحساب نفسه خلال الأشهر الـ'.self::MONTHS.' المنتهية بنهاية المدة. ويُذكَر الشهر البعيد كثيراً عن نطاق الحساب مع الرقمين، وكذلك الشهر الخالي من الترحيل حيث يكون المعتاد وجوده. ولا يكون للحساب نطاق معتاد قبل '.AnomalyDetector::FLOOR.' أشهر من الترحيلات.',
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
            'Read the entries of that account for that month in Odoo. A yearly bill or a one-off purchase explains itself; anything else is worth asking the person who posted it. For a month with nothing in it, look for the bill that never arrived.',
            'اقرأ قيود ذلك الحساب في ذلك الشهر في أودو. فالفاتورة السنوية أو الشراء العارض يفسر نفسه، وما عداه يستحق سؤال من رحّله. وفي الشهر الخالي ابحث عن الفاتورة التي لم تصل.',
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
                'The ledger or its chart of accounts has never been synchronised, so account totals cannot be read.',
                'لم يُزامَن دفتر الأستاذ أو دليل حساباته قط، فلا يمكن قراءة إجماليات الحسابات.',
            );
        }

        $last = CarbonImmutable::parse($books->to())->startOfMonth();
        // The month still running is always short of itself and would be called unusual every time.
        $complete = $last->endOfMonth()->toDateString() < $books->today() ? $last : $last->subMonth();
        $first = $last->subMonths(self::MONTHS - 1);
        $accounts = $this->monthly($books, $first, $complete);

        if ($accounts === []) {
            return self::nothing('No expense was posted in this period.', 'لم يُرحَّل أي مصروف في هذه الفترة.');
        }

        $found = $empty = [];
        $judged = $short = 0;

        foreach ($accounts as $account) {
            $series = Series::of($account['months']);

            if (! $this->detector->hasBaseline($series, Grain::MONTH)) {
                $short++;

                continue;
            }

            $judged++;

            foreach ($this->detector->scan($series, Grain::MONTH) as $anomaly) {
                if ($anomaly->bucket < substr($books->from(), 0, 7) || $anomaly->bucket > $books->to()) {
                    continue;
                }

                if ($anomaly->observed->isZero()) {
                    $empty[] = self::row($books, $account, $anomaly, 'nothing_posted');
                } else {
                    $found[] = self::row($books, $account, $anomaly, 'total_far_from_usual');
                }
            }
        }

        if ($judged === 0) {
            return self::nothing(
                'No expense account has enough months of postings to have a usual range.',
                'لا يوجد حساب مصروفات له ترحيلات في أشهر كافية ليكون له نطاق معتاد.',
            );
        }

        return (new Suspects($books))
            ->addListed('total_far_from_usual', 'account_month', self::said(
                'The total of this account for the month is far from what it usually is.',
                'إجمالي هذا الحساب في الشهر بعيد عمّا يكون عليه عادةً.',
            ), $found, static fn (object $row): array => $row->described)
            ->addListed('nothing_posted', 'account_month', self::said(
                'Nothing was posted to this account in the month, and there usually is something.',
                'لم يُرحَّل شيء إلى هذا الحساب في الشهر، والمعتاد أن يكون فيه ترحيل.',
            ), $empty, static fn (object $row): array => $row->described)
            ->result($judged, ['accounts_examined' => $judged], [self::unjudged(
                $short,
                'Expense accounts with too few months of postings to have a usual range.',
                'حسابات مصروفات أشهر ترحيلاتها أقل من أن يكون لها نطاق معتاد.',
            )]);
    }

    /**
     * Each account's total for every month from its first posting on. A month without one is a real
     * nought for an account already in use, and no figure at all before that.
     *
     * @return list<array{id: int, odoo_id: int, code: string, name: string, payroll: bool, months: array<string, string>}>
     */
    private function monthly(CompanyBooks $books, CarbonImmutable $first, CarbonImmutable $last): array
    {
        $rows = $books->table('accounting_entry_lines', 'l')
            ->join('accounting_accounts as a', 'a.id', '=', 'l.accounting_account_id')
            ->leftJoin('expense_account_categories as c', static fn ($join) => $join
                ->on('c.company_id', '=', 'l.company_id')
                ->on('c.accounting_account_id', '=', 'l.accounting_account_id'))
            ->where('l.move_state', 'posted')
            ->where('l.internal_group', 'expense')
            ->whereBetween('l.date', [$first->toDateString(), $last->endOfMonth()->toDateString()])
            ->groupBy('a.id', 'a.odoo_id', 'a.code', 'a.name', 'c.category')
            ->groupByRaw("to_char(l.date, 'YYYY-MM')")
            ->orderBy('a.code')->orderBy('a.id')
            ->selectRaw("a.id, a.odoo_id, a.code, a.name, c.category, to_char(l.date, 'YYYY-MM') as month, sum(l.balance::numeric) as total")
            ->get();

        $accounts = [];

        foreach ($rows->groupBy('id') as $months) {
            $head = $months->first();
            $totals = $months->pluck('total', 'month')->all();
            $filled = [];

            for ($month = CarbonImmutable::parse(min(array_keys($totals)).'-01'); $month <= $last; $month = $month->addMonth()) {
                $filled[$month->toDateString()] = (string) ($totals[$month->format('Y-m')] ?? '0');
            }

            $accounts[] = [
                'id' => (int) $head->id, 'odoo_id' => (int) $head->odoo_id, 'code' => (string) $head->code,
                'name' => (string) $head->name, 'payroll' => $head->category === ExpenseCategory::PAYROLL, 'months' => $filled,
            ];
        }

        return $accounts;
    }

    /** @param  array{id: int, odoo_id: int, code: string, name: string, payroll: bool, months: array<string, string>}  $account */
    private static function row(CompanyBooks $books, array $account, Anomaly $anomaly, string $condition): object
    {
        $month = substr($anomaly->bucket, 0, 7);
        $values = [
            Fact::money('Total of the month', 'إجمالي الشهر', (string) $anomaly->observed, $books->currency),
            Fact::money('Typical month', 'الشهر المعتاد', (string) $anomaly->expected, $books->currency),
        ];

        if ($account['payroll']) {
            $values = array_map(static fn (array $fact): array => Fact::behind($fact, Permissions::FINANCE_VIEW_PAYROLL_EXPENSES), $values);
        }

        return (object) [
            'record_id' => $account['id'],
            'odoo_id' => $account['odoo_id'],
            'reference' => $account['code'],
            'on_date' => CarbonImmutable::parse($anomaly->bucket)->endOfMonth()->toDateString(),
            // Salaries are read under a permission of their own, and so is how far they moved.
            'amount' => $account['payroll'] ? null : (string) $anomaly->deviation,
            'currency' => $account['payroll'] ? null : $books->currency,
            'described' => [
                'values' => [Fact::text('Account', 'الحساب', $account['name']), ...$values],
                'identity' => implode('|', [$condition, $account['odoo_id'], $month]),
            ],
        ];
    }
}
