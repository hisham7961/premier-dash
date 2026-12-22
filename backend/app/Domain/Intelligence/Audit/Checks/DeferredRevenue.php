<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Audit\Checks;

use App\Domain\Access\Permissions;
use App\Domain\Business\AccountRoles;
use App\Domain\Intelligence\Audit\CheckResult;
use App\Domain\Intelligence\Audit\CompanyBooks;
use App\Domain\Intelligence\Audit\CompanyCheck;
use App\Domain\Intelligence\Audit\Fact;
use App\Domain\Intelligence\Audit\FigureTable;
use App\Domain\Intelligence\Audit\Suspects;
use App\Domain\Intelligence\Insights\Insight;
use App\Domain\Quality\Finding;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;

/**
 * Income collected ahead of the work, and whether it is being released as the work is done.
 *
 * The ledger says what was put aside and what was taken out. It does not say what each amount was
 * for, so nothing is claimed about how much should have been released.
 */
final class DeferredRevenue extends CompanyCheck
{
    /** Three months without a release is longer than any billing cycle but the yearly one. */
    private const STILL_MONTHS = 3;

    public function key(): string
    {
        return 'deferred_revenue';
    }

    public function title(): array
    {
        return self::said('Deferred revenue is released', 'تحرير الإيرادات المؤجلة');
    }

    public function method(): array
    {
        return self::said(
            'For the accounts the company has named as deferred revenue, what was put aside, what was released and what was left are read for each month. An account left on the wrong side has released more than was put aside. An account that held a balance and released nothing for '.self::STILL_MONTHS.' months is reported as well.',
            'يُقرأ لكل شهر في الحسابات التي سمّتها الشركة إيراداتٍ مؤجلة ما أُجِّل وما حُرِّر وما بقي. والحساب الذي انقلب رصيده حُرِّر منه أكثر مما أُجِّل. ويُذكَر أيضاً الحساب الذي حمل رصيداً ولم يُحرَّر منه شيء طوال '.self::STILL_MONTHS.' أشهر.',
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
            'Compare the balance with the contracts and subscriptions it was collected for. Post the release that is overdue in Odoo, or correct the entry that released more than was collected.',
            'قارن الرصيد بالعقود والاشتراكات التي حُصِّل عنها. ورحِّل في أودو ما تأخر تحريره، أو صحّح القيد الذي حرّر أكثر مما حُصِّل.',
        );
    }

    public function permission(): ?string
    {
        return Permissions::FINANCE_VIEW_PROFIT;
    }

    protected function examineBooks(CompanyBooks $books): CheckResult
    {
        if (! $books->hasRead('ledger_lines', 'accounts')) {
            return self::unread(
                'The ledger or its chart of accounts has never been synchronised, so deferred revenue cannot be read.',
                'لم يُزامَن دفتر الأستاذ أو دليل حساباته قط، فلا يمكن قراءة الإيرادات المؤجلة.',
            );
        }

        if (! $books->hasAccountsFor(AccountRoles::DEFERRED_REVENUE)) {
            return CheckResult::notChecked(self::said(
                'No account has been named as deferred revenue, so what was put aside for later cannot be told from any other liability.',
                'لم يُسمَّ أي حساب على أنه للإيرادات المؤجلة، فلا يمكن تمييز ما أُجِّل من أي التزام آخر.',
            ), CheckResult::ACCOUNTS_NOT_NAMED);
        }

        $accounts = $this->accounts($books);

        if ($accounts === []) {
            return self::nothing(
                'The deferred revenue accounts held nothing and nothing was posted to them in this period.',
                'لم تحمل حسابات الإيرادات المؤجلة رصيداً ولم يُرحَّل إليها شيء في هذه الفترة.',
            );
        }

        $unit = BigDecimal::of($books->smallestUnit());
        $wrong = $still = $months = [];

        foreach ($accounts as $account) {
            foreach ($account['months'] as $month => $row) {
                $months[$month] = [
                    'month' => $month,
                    'added' => (string) BigDecimal::of($months[$month]['added'] ?? '0')->plus($row['added']),
                    'released' => (string) BigDecimal::of($months[$month]['released'] ?? '0')->plus($row['released']),
                    'closing' => (string) BigDecimal::of($months[$month]['closing'] ?? '0')->plus($row['closing']),
                ];

                if (BigDecimal::of($row['closing'])->isLessThan($unit->negated())) {
                    $wrong[] = self::row($books, $account, $month, $row['closing'], 'released_beyond_what_was_put_aside');
                }
            }

            if ($account['still_since'] !== null && BigDecimal::of($account['closing'])->isGreaterThan($unit)) {
                $still[] = self::row($books, $account, substr($books->to(), 0, 7), $account['closing'], 'nothing_released');
            }
        }

        ksort($months);

        return (new Suspects($books))
            ->addListed('released_beyond_what_was_put_aside', 'account_month', self::said(
                'More has been released from this account than was ever put aside in it.',
                'حُرِّر من هذا الحساب أكثر مما أُجِّل فيه أصلاً.',
            ), $wrong, static fn (object $row): array => $row->described)
            ->addListed('nothing_released', 'account_month', self::said(
                'This account holds a balance and nothing has been released from it for '.self::STILL_MONTHS.' months.',
                'يحمل هذا الحساب رصيداً ولم يُحرَّر منه شيء منذ '.self::STILL_MONTHS.' أشهر.',
            ), $still, static fn (object $row): array => $row->described)
            ->result(count($accounts), [
                'accounts_examined' => count($accounts),
                ...FigureTable::of('Each month', 'كل شهر', $books->currency, [
                    FigureTable::month(),
                    ['added', 'Put aside', 'المؤجَّل'],
                    ['released', 'Released', 'المحرَّر'],
                    ['closing', 'Left at the end', 'الباقي في نهايته'],
                ], array_values($months)),
            ]);
    }

    /**
     * Each account with its balance carried from the beginning, month by month through the period.
     *
     * @return list<array{odoo_id: int, code: string, name: string, months: array<string, array{added: string, released: string, closing: string}>, closing: string, still_since: ?string, last_release: ?string}>
     */
    private function accounts(CompanyBooks $books): array
    {
        $rows = $books->linesOn(AccountRoles::DEFERRED_REVENUE)
            ->join('accounting_accounts as a', 'a.id', '=', 'l.accounting_account_id')
            ->where('l.date', '<=', $books->to())
            ->groupBy('a.id', 'a.odoo_id', 'a.code', 'a.name')
            ->groupByRaw("to_char(l.date, 'YYYY-MM')")
            ->orderBy('a.code')->orderBy('a.id')->orderByRaw('5')
            ->selectRaw("a.id, a.odoo_id, a.code, a.name, to_char(l.date, 'YYYY-MM') as month")
            ->selectRaw('sum(l.credit::numeric) as added, sum(l.debit::numeric) as released')
            ->selectRaw('max(l.date) filter (where l.debit::numeric > 0) as last_release')
            ->get();

        $stillFrom = CarbonImmutable::parse($books->to())->subMonthsNoOverflow(self::STILL_MONTHS)->format('Y-m');
        $accounts = [];

        foreach ($rows->groupBy('id') as $postings) {
            $byMonth = $postings->keyBy('month');
            $running = BigDecimal::zero();
            $months = [];
            $heldBefore = BigDecimal::zero();

            foreach ($postings as $row) {
                if ($row->month < substr($books->from(), 0, 7)) {
                    $running = $running->plus($row->added)->minus($row->released);
                }

                if ($row->month <= $stillFrom) {
                    $heldBefore = $heldBefore->plus($row->added)->minus($row->released);
                }
            }

            foreach ($books->months() as $month) {
                $row = $byMonth->get($month);
                // A month without a posting had none put aside and none released: the account was
                // read, so nought is what the books say.
                $added = BigDecimal::of($row->added ?? '0');
                $released = BigDecimal::of($row->released ?? '0');
                $running = $running->plus($added)->minus($released);
                $months[$month] = ['added' => (string) $added, 'released' => (string) $released, 'closing' => (string) $running];
            }

            $touched = $postings->contains(static fn (object $row): bool => $row->month >= substr($books->from(), 0, 7));

            if (! $touched && $running->isZero()) {
                continue;
            }

            $last = $postings->max('last_release');
            $recently = $last !== null && substr((string) $last, 0, 7) > $stillFrom;

            $accounts[] = [
                'odoo_id' => (int) $postings->first()->odoo_id,
                'code' => (string) $postings->first()->code,
                'name' => (string) $postings->first()->name,
                'months' => $months,
                'closing' => (string) $running,
                'still_since' => ! $recently && $heldBefore->isPositive() ? $stillFrom : null,
                'last_release' => $last === null ? null : (string) $last,
            ];
        }

        return $accounts;
    }

    /** @param  array<string, mixed>  $account */
    private static function row(CompanyBooks $books, array $account, string $month, string $balance, string $condition): object
    {
        return (object) [
            'odoo_id' => $account['odoo_id'],
            'reference' => $account['code'],
            'on_date' => CarbonImmutable::parse($month.'-01')->endOfMonth()->toDateString(),
            'amount' => $balance,
            'currency' => $books->currency,
            'described' => [
                'values' => Fact::held([
                    Fact::text('Account', 'الحساب', $account['name']),
                    Fact::money('Balance', 'الرصيد', $balance, $books->currency),
                    Fact::date('Last released on', 'آخر تحرير في', $account['last_release']),
                ]),
                // An account that sits still is one finding for as long as it does.
                'identity' => implode('|', [$condition, $account['odoo_id'], $condition === 'nothing_released' ? '' : $month]),
            ],
        ];
    }
}
