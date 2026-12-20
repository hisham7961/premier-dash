<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Audit\Checks;

use App\Domain\Access\Permissions;
use App\Domain\Analytics\Support\Freshness;
use App\Domain\Intelligence\Audit\AuditScope;
use App\Domain\Intelligence\Audit\CheckResult;
use App\Domain\Intelligence\Audit\LedgerCheck;
use App\Domain\Intelligence\Insights\Insight;
use App\Models\AccountingEntryLine;
use Illuminate\Support\Facades\DB;

/**
 * Lines whose settlement flag and whose remaining balance tell different stories.
 *
 * Two contradictions, both of which make a receivables figure wrong without making it look
 * wrong:
 *
 * - **Settled, yet something is left.** A line marked reconciled with a residual still on it
 *   is counted as collected by anything reading the flag and as outstanding by anything
 *   reading the amount. Ageing reads the amount; a payment state reads the flag.
 * - **Matched, yet not marked.** A line carrying a full-reconcile identifier that is not
 *   flagged reconciled is the same disagreement the other way round.
 *
 * Neither can be produced by Odoo's own posting. Both are produced by a mirror that received
 * the payment and not the match, or the match and not the payment — which is to say, by a
 * sync that stopped halfway. The amount at issue is the residual, because that is the figure
 * a receivables total would be wrong by.
 */
final class ReconciliationConsistency implements LedgerCheck
{
    private const TOLERANCE = '0.0005';

    public function key(): string
    {
        return 'reconciliation_consistency';
    }

    public function title(): array
    {
        return ['en' => 'Settlement flags agree with balances', 'ar' => 'اتساق التسوية مع الأرصدة'];
    }

    public function method(): array
    {
        return [
            'en' => 'Posted receivable and payable lines in the period are read for two '
                .'contradictions: marked reconciled while a residual above 0.0005 remains, and '
                .'carrying a full-reconcile reference while not marked reconciled.',
            'ar' => 'تُقرأ سطور الذمم المدينة والدائنة المُرحَّلة في المدة بحثًا عن تناقضين: سطر '
                .'موسوم بالتسوية ولا يزال عليه متبقٍ يتجاوز 0.0005، وسطر يحمل مرجع تسوية كاملة '
                .'وهو غير موسوم بالتسوية.',
        ];
    }

    public function severity(): string
    {
        return Insight::NOTABLE;
    }

    public function permission(): ?string
    {
        return Permissions::FINANCE_VIEW;
    }

    public function examine(AuditScope $scope): CheckResult
    {
        if (! Freshness::hasEverSynced(['reconciliations'], $scope->companyIds)) {
            return CheckResult::notChecked([
                'en' => 'Reconciliations have never been synchronised, so settlement cannot be checked.',
                'ar' => 'لم تُزامَن التسويات قط، فلا يمكن فحص حالة السداد.',
            ]);
        }

        $base = DB::table('accounting_entry_lines')
            ->whereIn('company_id', $scope->companyIds)
            ->where('move_state', 'posted')
            ->whereNull('removed_at')
            ->whereIn('account_type', [
                AccountingEntryLine::RECEIVABLE_TYPE,
                AccountingEntryLine::PAYABLE_TYPE,
            ])
            ->whereBetween('date', [$scope->range->startDate(), $scope->range->endDate()]);

        $examined = (clone $base)->count();

        $suspect = (clone $base)->where(static function ($query): void {
            $query
                ->where(static fn ($settled) => $settled
                    ->where('reconciled', true)
                    ->whereRaw('abs(amount_residual::numeric) > ?', [self::TOLERANCE]))
                ->orWhere(static fn ($matched) => $matched
                    ->whereNotNull('full_reconcile_odoo_id')
                    ->where('reconciled', false));
        });

        $affected = (clone $suspect)->count();

        if ($affected === 0) {
            return CheckResult::clean($examined);
        }

        $rows = (clone $suspect)
            ->orderByRaw('abs(amount_residual::numeric) desc')
            ->limit($scope->evidenceLimit)
            ->get(['move_name', 'company_id', 'date', 'amount_residual', 'company_currency_code', 'reconciled']);

        $total = (clone $suspect)->selectRaw('sum(abs(amount_residual::numeric)) as total')->value('total');

        return CheckResult::found(
            examined: $examined,
            affected: $affected,
            evidence: $rows->map(static fn (object $row): array => [
                'kind' => 'ledger_line',
                'reference' => (string) ($row->move_name ?? ''),
                'company_id' => (int) $row->company_id,
                'date' => (string) $row->date,
                'residual' => (string) $row->amount_residual,
                'currency' => (string) $row->company_currency_code,
                'contradiction' => $row->reconciled
                    ? 'marked settled with a residual'
                    : 'matched but not marked settled',
            ])->all(),
            evidenceCapped: $affected > $scope->evidenceLimit,
            amount: $total === null ? null : (string) $total,
            currency: (string) ($rows->first()->company_currency_code ?? ''),
            figures: ['contradictory_lines' => $affected, 'lines_examined' => $examined],
        );
    }
}
