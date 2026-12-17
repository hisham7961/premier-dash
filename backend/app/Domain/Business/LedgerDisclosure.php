<?php

declare(strict_types=1);

namespace App\Domain\Business;

use App\Domain\Access\Permissions;
use App\Models\AccountingEntryLine;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * Which parts of the general ledger a reader may list.
 *
 * V3 §26 wants drilldowns into the source transactions behind an expense figure, which means a
 * journal-line list — and a journal-line list is the widest disclosure in this application. The
 * ledger holds payroll, bank balances, receivables, equity and every supplier's position, and the
 * permission catalogue deliberately separates those: `finance.view_expenses`,
 * `finance.view_receivables`, `finance.view_payables`, `finance.view_bank_balances` and
 * `finance.view_profit` are five grants, not one.
 *
 * So this endpoint is narrowed by permission rather than merely gated by it. §27 is explicit —
 * "Default to deny unless authorized" and "Prevent exposure through ... search; sorting;
 * aggregates" — and a single `finance.view` gate on a list of every journal line would hand a
 * reader entitled to expenses the whole chart of accounts by paging through it.
 *
 * ## What each grant opens
 *
 * | Segment | Account scope | Grant |
 * |---|---|---|
 * | `expenses` | `internal_group = 'expense'`, excluding accounts classified as payroll | `finance.view_expenses` |
 * | `payroll` | accounts classified as payroll | `finance.view_payroll_expenses` |
 * | `receivables` | `account_type = 'asset_receivable'` | `finance.view_receivables` |
 * | `payables` | `account_type = 'liability_payable'` | `finance.view_payables` |
 * | `bank` | `account_type in ('asset_cash')` | `finance.view_bank_balances` |
 * | `income` | `internal_group = 'income'` | `finance.view_profit` |
 *
 * Income sits behind the profit permission and not behind `finance.view`, which is one of the two
 * judgement calls here. A reader holding expenses and income at journal-line level can subtract one
 * from the other, and that difference is what `finance.view_profit` exists to gate; granting it
 * implicitly through a ledger list would make the narrower permission decorative.
 *
 * Payroll is the other. §27 lists "View payroll-related expenses" as an independent permission and
 * §26 qualifies payroll with "where authorized", so the expense segment no longer includes it: a
 * reader holding `finance.view_expenses` alone now sees the rent and not the salaries. What counts
 * as payroll comes from the company's own account classification, because Odoo has no account type
 * for it — which means the protection is worth exactly as much as the mapping behind it. On an
 * unmapped chart nothing is withheld, and that is a data-quality finding rather than a safeguard;
 * it is recorded as a known limitation in `docs/v3/EXPENSE_CENTER.md` rather than implied away
 * here.
 *
 * ## What no grant opens
 *
 * Equity, fixed and other assets, non-payable liabilities and off-balance accounts are not listed
 * by this endpoint under any permission in the catalogue, because no permission names them. That
 * is deliberate — §27's default is deny — but it means a reader is seeing a *part* of the ledger,
 * so the answer says which parts, rather than presenting a bounded list as the whole book. A total
 * from an unbounded-looking list that silently omits segments is worse than no total.
 */
final class LedgerDisclosure
{
    /**
     * Segment id → [permission, the predicate that narrows a query to it].
     *
     * @return array<string, array{permission: string, label: string, label_ar: string}>
     */
    public static function segments(): array
    {
        return [
            'expenses' => [
                'permission' => Permissions::FINANCE_VIEW_EXPENSES,
                'label' => 'Expenses and cost of sales',
                'label_ar' => 'المصروفات وتكلفة المبيعات',
            ],
            'payroll' => [
                'permission' => Permissions::FINANCE_VIEW_PAYROLL_EXPENSES,
                'label' => 'Payroll',
                'label_ar' => 'الرواتب والأجور',
            ],
            'income' => [
                'permission' => Permissions::FINANCE_VIEW_PROFIT,
                'label' => 'Income',
                'label_ar' => 'الإيرادات',
            ],
            'receivables' => [
                'permission' => Permissions::FINANCE_VIEW_RECEIVABLES,
                'label' => 'Customer receivables',
                'label_ar' => 'ذمم العملاء المدينة',
            ],
            'payables' => [
                'permission' => Permissions::FINANCE_VIEW_PAYABLES,
                'label' => 'Supplier payables',
                'label_ar' => 'ذمم الموردين الدائنة',
            ],
            'bank' => [
                'permission' => Permissions::FINANCE_VIEW_BANK_BALANCES,
                'label' => 'Bank and cash',
                'label_ar' => 'البنوك والنقد',
            ],
        ];
    }

    /**
     * The segments this reader may list, in the order above.
     *
     * @return list<string>
     */
    public static function visibleTo(User $user): array
    {
        $open = [];

        foreach (self::segments() as $id => $segment) {
            if ($user->hasPermission($segment['permission'])) {
                $open[] = $id;
            }
        }

        return $open;
    }

    /** Whether this reader may list any part of the ledger at all. */
    public static function allows(User $user): bool
    {
        return self::visibleTo($user) !== [];
    }

    /**
     * Narrow a ledger query to the segments this reader may list.
     *
     * The predicate is an OR of the permitted segments inside one group, so it composes with
     * whatever else the caller has already constrained. A reader with no segment at all is not
     * given `where false` here — the caller refuses the request outright, because an empty list
     * and a refusal are different answers and §26's drilldown is useless if it cannot tell them
     * apart.
     *
     * @param  list<string>  $segments  Segment ids, already checked against the reader.
     */
    public static function narrow(Builder $query, array $segments): Builder
    {
        return $query->where(function (Builder $scoped) use ($segments): void {
            foreach ($segments as $segment) {
                $scoped->orWhere(fn (Builder $arm) => self::arm($arm, $segment));
            }
        });
    }

    /**
     * One segment's account predicate.
     *
     * Written against `internal_group` and `account_type`, Odoo's own portable classification,
     * and never against account codes. §26 says not to hardcode account numbers across companies,
     * and a code means a different thing in every chart; these two columns mean the same thing in
     * every company and every Odoo version this adapter supports.
     */
    private static function arm(Builder $query, string $segment): Builder
    {
        return match ($segment) {
            // Everything in the expense group that the company has not classified as payroll.
            // An unclassified account stays here: `constrain` negates an EXISTS, so a line with no
            // account at all, or an account nobody has mapped, is visible to an expenses reader
            // rather than withheld from one entitled to it.
            'expenses' => ExpenseClassification::constrain(
                $query->where('internal_group', 'expense'),
                'accounting_entry_lines',
                [ExpenseCategory::PAYROLL],
                negate: true,
            ),
            'payroll' => ExpenseClassification::constrain(
                $query->where('internal_group', 'expense'),
                'accounting_entry_lines',
                [ExpenseCategory::PAYROLL],
            ),
            'income' => $query->where('internal_group', 'income'),
            'receivables' => $query->where('account_type', AccountingEntryLine::RECEIVABLE_TYPE),
            'payables' => $query->where('account_type', AccountingEntryLine::PAYABLE_TYPE),
            'bank' => $query->whereIn('account_type', AccountingEntryLine::LIQUIDITY_TYPES),
            // Unreachable from `visibleTo`, which only ever returns keys of `segments()`. Kept as
            // a loud failure rather than a silent `where true`, which would disclose the ledger.
            default => $query->whereRaw('1 = 0'),
        };
    }
}
