<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Audit\Checks;

use App\Domain\Access\Permissions;
use App\Domain\Intelligence\Audit\AuditScope;
use App\Domain\Intelligence\Audit\CheckResult;
use App\Domain\Intelligence\Audit\LedgerCheck;
use App\Domain\Intelligence\Insights\Insight;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Documents posted into a day that has not happened.
 *
 * A future accounting date is not an error in Odoo — a recurring entry or a deliberate
 * cut-off posts one on purpose — but it is a reason a figure moves without a sale. "This
 * month" includes it; "to date" does not; a forecast built from the series treats it as
 * history. Whichever of those the reader is looking at, knowing that a handful of documents
 * sit ahead of today is the difference between a figure they can explain and one they cannot.
 *
 * Reported, never corrected. Nothing here changes what the reports show.
 */
final class PostingDates implements LedgerCheck
{
    public function key(): string
    {
        return 'posting_dates';
    }

    public function title(): array
    {
        return ['en' => 'Documents posted ahead of today', 'ar' => 'مستندات مُرحَّلة بتاريخ لاحق'];
    }

    public function method(): array
    {
        return [
            'en' => 'Posted invoices in the period whose accounting date falls after today are '
                .'counted, with their totals in document currency.',
            'ar' => 'تُحصى الفواتير المُرحَّلة في المدة التي يقع تاريخها المحاسبي بعد اليوم، مع '
                .'إجماليها بعملة المستند.',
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
        $today = CarbonImmutable::now()->toDateString();

        $base = DB::table('invoices')
            ->whereIn('company_id', $scope->companyIds)
            ->where('state', 'posted')
            ->whereNull('removed_at')
            ->whereBetween('invoice_date', [$scope->range->startDate(), $scope->range->endDate()]);

        $examined = (clone $base)->count();
        $ahead = (clone $base)->where('date', '>', $today);
        $affected = (clone $ahead)->count();

        if ($affected === 0) {
            return CheckResult::clean($examined);
        }

        $rows = (clone $ahead)
            ->orderBy('date')
            ->limit($scope->evidenceLimit)
            ->get(['name', 'company_id', 'date', 'amount_total', 'currency_code']);

        $total = (clone $ahead)->selectRaw('sum(abs(amount_total::numeric)) as total')->value('total');

        return CheckResult::found(
            examined: $examined,
            affected: $affected,
            evidence: $rows->map(static fn (object $row): array => [
                'kind' => 'invoice',
                'reference' => (string) ($row->name ?? ''),
                'company_id' => (int) $row->company_id,
                'date' => (string) $row->date,
                'total' => (string) $row->amount_total,
                'currency' => (string) $row->currency_code,
            ])->all(),
            evidenceCapped: $affected > $scope->evidenceLimit,
            amount: $total === null ? null : (string) $total,
            currency: (string) ($rows->first()->currency_code ?? ''),
            figures: ['documents_after_today' => $affected, 'documents_examined' => $examined],
        );
    }
}
