<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Audit\Checks;

use App\Domain\Access\Permissions;
use App\Domain\Analytics\Support\Freshness;
use App\Domain\Intelligence\Audit\AuditScope;
use App\Domain\Intelligence\Audit\CheckResult;
use App\Domain\Intelligence\Audit\LedgerCheck;
use App\Domain\Intelligence\Insights\Insight;
use Illuminate\Support\Facades\DB;

/**
 * Double entry, tested rather than assumed.
 *
 * Every posted move's debits must equal its credits. In Odoo they always do — the posting
 * routine refuses otherwise — which is exactly why this check is worth running here: a
 * difference in the mirror cannot mean the books are wrong, so it means *this* copy of them
 * is. Half a move's lines arrived and half did not, or a line was removed in Odoo and the
 * removal has not been mirrored. Either way every figure that reads those accounts over that
 * period is wrong by the difference, and nothing else in the application would say so.
 *
 * Grouped by connection as well as company, because two Odoo databases can both number a move
 * 4,318 and summing them together would invent an imbalance that does not exist.
 */
final class EntriesBalance implements LedgerCheck
{
    /** Below the smallest unit of a three-decimal currency, so rounding can never trip it. */
    private const TOLERANCE = '0.0005';

    public function key(): string
    {
        return 'entries_balance';
    }

    public function title(): array
    {
        return ['en' => 'Journal entries balance', 'ar' => 'توازن القيود المحاسبية'];
    }

    public function method(): array
    {
        return [
            'en' => 'Every posted move in the period is grouped by its own Odoo identifier and its '
                .'debits are compared with its credits in company currency. A difference above '
                .'0.0005 is reported with the move reference and the amount.',
            'ar' => 'تُجمَّع سطور كل قيد مُرحَّل في المدة حسب معرّفه في أودو، ثم تُقارَن مدينه بدائنه '
                .'بعملة الشركة. أي فرق يتجاوز 0.0005 يُذكَر مع رقم القيد والمبلغ.',
        ];
    }

    public function severity(): string
    {
        return Insight::URGENT;
    }

    public function permission(): ?string
    {
        return Permissions::FINANCE_VIEW;
    }

    public function examine(AuditScope $scope): CheckResult
    {
        if (! Freshness::hasEverSynced(['ledger_lines'], $scope->companyIds)) {
            return CheckResult::notChecked([
                'en' => 'The ledger has never been synchronised, so the entries cannot be balanced.',
                'ar' => 'لم يُزامَن دفتر الأستاذ قط، فلا يمكن التحقق من توازن القيود.',
            ]);
        }

        $moves = DB::table('accounting_entry_lines')
            ->selectRaw('company_id, odoo_connection_id, move_odoo_id')
            ->selectRaw('min(move_name) as move_name, min(date) as entry_date')
            ->selectRaw('sum(debit::numeric) - sum(credit::numeric) as difference')
            ->selectRaw('min(company_currency_code) as currency')
            ->whereIn('company_id', $scope->companyIds)
            ->where('move_state', 'posted')
            ->whereNull('removed_at')
            ->whereBetween('date', [$scope->range->startDate(), $scope->range->endDate()])
            ->groupBy('company_id', 'odoo_connection_id', 'move_odoo_id')
            ->havingRaw('abs(sum(debit::numeric) - sum(credit::numeric)) > ?', [self::TOLERANCE]);

        $examined = DB::table('accounting_entry_lines')
            ->whereIn('company_id', $scope->companyIds)
            ->where('move_state', 'posted')
            ->whereNull('removed_at')
            ->whereBetween('date', [$scope->range->startDate(), $scope->range->endDate()])
            ->distinct()
            ->count(DB::raw('(company_id, odoo_connection_id, move_odoo_id)'));

        // Cloned before the order and the cap are applied: a query builder mutates, and the
        // count below must be of every unbalanced move, not of the handful shown.
        $rows = (clone $moves)
            ->orderByRaw('abs(sum(debit::numeric) - sum(credit::numeric)) desc')
            ->limit($scope->evidenceLimit + 1)
            ->get();

        if ($rows->isEmpty()) {
            return CheckResult::clean($examined);
        }

        // Counted separately from the capped example list, so the finding states how many
        // there are rather than how many were shown.
        $affected = DB::query()->fromSub(clone $moves, 'unbalanced')->count();
        $total = DB::query()->fromSub(clone $moves, 'unbalanced')
            ->selectRaw('sum(abs(difference)) as total')->value('total');

        $evidence = $rows->take($scope->evidenceLimit)->map(static fn (object $row): array => [
            'kind' => 'journal_entry',
            'reference' => (string) ($row->move_name ?? $row->move_odoo_id),
            'company_id' => (int) $row->company_id,
            'date' => (string) $row->entry_date,
            'difference' => (string) $row->difference,
            'currency' => (string) $row->currency,
        ])->all();

        return CheckResult::found(
            examined: $examined,
            affected: $affected,
            evidence: $evidence,
            evidenceCapped: $rows->count() > $scope->evidenceLimit,
            amount: $total === null ? null : (string) $total,
            currency: (string) ($rows->first()->currency ?? ''),
            figures: ['unbalanced_entries' => $affected, 'posted_entries' => $examined],
        );
    }
}
