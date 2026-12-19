<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Audit\Checks;

use App\Domain\Access\Permissions;
use App\Domain\Intelligence\Audit\AuditScope;
use App\Domain\Intelligence\Audit\CheckResult;
use App\Domain\Intelligence\Audit\LedgerCheck;
use App\Domain\Intelligence\Insights\Insight;
use Illuminate\Support\Facades\DB;

/**
 * What the period's figures leave out, named rather than implied.
 *
 * Every figure in this application reads posted documents only, which is correct: a draft
 * invoice is not revenue. But a reader comparing a month against the same month last year
 * has no way to tell a genuinely quiet month from one whose invoices are sitting in draft,
 * and the two call for opposite responses.
 *
 * So this is not a defect report. It is the size of what was excluded, stated in the same
 * breath as the verdict, so that "the books are clean" cannot be read as "and this is all of
 * them". It is informational for exactly that reason, and it reports nothing when there is
 * nothing in draft.
 */
final class UnpostedDocuments implements LedgerCheck
{
    public function key(): string
    {
        return 'unposted_documents';
    }

    public function title(): array
    {
        return ['en' => 'Documents left in draft', 'ar' => 'مستندات ما زالت مسوّدة'];
    }

    public function method(): array
    {
        return [
            'en' => 'Invoices dated in the period whose state is draft are counted with their '
                .'totals. They are excluded from every figure the application reports, which is '
                .'what this count is for.',
            'ar' => 'تُحصى الفواتير المؤرَّخة في المدة وحالتها مسوّدة مع إجماليها. وهي مستثناة من '
                .'كل رقم يعرضه التطبيق، وهذا هو سبب إحصائها.',
        ];
    }

    public function severity(): string
    {
        return Insight::INFORMATIONAL;
    }

    public function permission(): ?string
    {
        return Permissions::FINANCE_VIEW;
    }

    public function examine(AuditScope $scope): CheckResult
    {
        $base = DB::table('invoices')
            ->whereIn('company_id', $scope->companyIds)
            ->whereNull('removed_at')
            ->whereBetween('invoice_date', [$scope->range->startDate(), $scope->range->endDate()]);

        $examined = (clone $base)->count();
        $drafts = (clone $base)->where('state', 'draft');
        $affected = (clone $drafts)->count();

        if ($affected === 0) {
            return CheckResult::clean($examined);
        }

        $rows = (clone $drafts)
            ->orderByRaw('abs(amount_total::numeric) desc')
            ->limit($scope->evidenceLimit)
            ->get(['name', 'company_id', 'invoice_date', 'amount_total', 'currency_code']);

        $total = (clone $drafts)->selectRaw('sum(abs(amount_total::numeric)) as total')->value('total');

        return CheckResult::found(
            examined: $examined,
            affected: $affected,
            evidence: $rows->map(static fn (object $row): array => [
                'kind' => 'invoice',
                'reference' => (string) ($row->name ?? ''),
                'company_id' => (int) $row->company_id,
                'date' => (string) $row->invoice_date,
                'total' => (string) $row->amount_total,
                'currency' => (string) $row->currency_code,
            ])->all(),
            evidenceCapped: $affected > $scope->evidenceLimit,
            amount: $total === null ? null : (string) $total,
            currency: (string) ($rows->first()->currency_code ?? ''),
            figures: ['draft_documents' => $affected, 'documents_in_period' => $examined],
        );
    }
}
