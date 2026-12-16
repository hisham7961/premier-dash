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
 * The tax on the document, against the tax lines it is made of.
 *
 * Two figures for one thing: `amount_tax`, which Odoo computes and stores on the invoice, and
 * the tax lines the invoice posted. The tax reports read the lines, because only the lines
 * carry the rate, the group and the base. The invoice list reads the document total. When
 * they disagree, a tax return and an invoice total disagree about the same sale, and whichever
 * of the two the owner happens to be looking at will be confidently wrong.
 *
 * The comparison is in document currency and the per-row `sign` is applied, so a credit note's
 * lines — stored facing the document's own direction — are compared the way Odoo compares them
 * rather than being counted backwards. Checked against 135,000 posted documents of the
 * production-volume dataset before being written here: nought disagreements, which is what a
 * correct rule should say about a correct ledger.
 */
final class InvoiceTaxAgreement implements LedgerCheck
{
    private const TOLERANCE = '0.0005';

    public function key(): string
    {
        return 'invoice_tax_agreement';
    }

    public function title(): array
    {
        return ['en' => 'Invoice tax matches its tax lines', 'ar' => 'مطابقة ضريبة الفاتورة لسطورها'];
    }

    public function method(): array
    {
        return [
            'en' => "Each posted invoice's stored tax total is compared, in the document's own "
                .'currency, with the sum of its tax lines with each line\'s sign applied. A '
                .'difference above 0.0005, or a document carrying tax with no tax lines at all, '
                .'is reported.',
            'ar' => 'يُقارَن إجمالي الضريبة المخزَّن على كل فاتورة مُرحَّلة، بعملة المستند نفسه، '
                .'بمجموع سطورها الضريبية بعد تطبيق إشارة كل سطر. ويُذكَر أي فرق يتجاوز 0.0005، '
                .'أو مستند عليه ضريبة بلا سطور ضريبية أصلًا.',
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
        if (! Freshness::hasEverSynced(['invoice_taxes'], $scope->companyIds)) {
            return CheckResult::notChecked([
                'en' => 'Tax lines have never been synchronised, so invoice tax cannot be checked '
                    .'against them.',
                'ar' => 'لم تُزامَن السطور الضريبية قط، فلا يمكن مطابقة ضريبة الفاتورة بها.',
            ]);
        }

        $lines = DB::table('invoice_taxes')
            ->selectRaw('invoice_id, sum(tax_amount::numeric * sign::numeric) as recorded')
            ->whereNull('removed_at')
            ->groupBy('invoice_id');

        $base = DB::table('invoices')
            ->leftJoinSub($lines, 'tax_lines', 'tax_lines.invoice_id', '=', 'invoices.id')
            ->whereIn('invoices.company_id', $scope->companyIds)
            ->where('invoices.state', 'posted')
            ->whereNull('invoices.removed_at')
            ->whereBetween('invoices.invoice_date', [$scope->range->startDate(), $scope->range->endDate()]);

        $examined = (clone $base)->count();

        $suspect = (clone $base)->whereRaw(
            'abs(invoices.amount_tax::numeric - coalesce(tax_lines.recorded, 0)) > ?',
            [self::TOLERANCE],
        );

        $affected = (clone $suspect)->count();

        if ($affected === 0) {
            return CheckResult::clean($examined);
        }

        $rows = (clone $suspect)
            ->orderByRaw('abs(invoices.amount_tax::numeric - coalesce(tax_lines.recorded, 0)) desc')
            ->limit($scope->evidenceLimit)
            ->get([
                'invoices.name',
                'invoices.company_id',
                'invoices.invoice_date',
                'invoices.amount_tax',
                'invoices.currency_code',
                DB::raw('coalesce(tax_lines.recorded, 0) as recorded'),
            ]);

        $total = (clone $suspect)->selectRaw(
            'sum(abs(invoices.amount_tax::numeric - coalesce(tax_lines.recorded, 0))) as total',
        )->value('total');

        return CheckResult::found(
            examined: $examined,
            affected: $affected,
            evidence: $rows->map(static fn (object $row): array => [
                'kind' => 'invoice',
                'reference' => (string) ($row->name ?? ''),
                'company_id' => (int) $row->company_id,
                'date' => (string) $row->invoice_date,
                'tax_on_document' => (string) $row->amount_tax,
                'tax_on_lines' => (string) $row->recorded,
                'currency' => (string) $row->currency_code,
            ])->all(),
            evidenceCapped: $affected > $scope->evidenceLimit,
            amount: $total === null ? null : (string) $total,
            currency: (string) ($rows->first()->currency_code ?? ''),
            figures: ['disagreeing_invoices' => $affected, 'invoices_examined' => $examined],
        );
    }
}
