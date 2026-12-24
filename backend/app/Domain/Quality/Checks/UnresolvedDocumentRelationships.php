<?php

declare(strict_types=1);

namespace App\Domain\Quality\Checks;

use App\Domain\Quality\Finding;
use App\Domain\Quality\KeptForItsAccount;
use App\Domain\Quality\MirrorCheck;
use App\Domain\Quality\QualityScope;
use App\Models\Invoice;
use Illuminate\Support\Collection;

/**
 * Links between documents that cannot be followed.
 *
 * Not orphan lines: the mirror's four line tables all require their parent key, so a line whose
 * document is missing is never stored — it is simply absent, and
 * {@see IncompleteInvoiceLines}/{@see IncompleteOrderLines} are what notice that. What *can* be
 * stored, and what this check is about, is a document that names another document the mirror does
 * not hold. Every one of those is a drilldown that stops, and each costs something different:
 *
 * - **A ledger line belonging to neither an entry nor an invoice.** The only line table whose parent
 *   keys are both nullable. The amount is in the trial balance and cannot be traced to a document.
 * - **A ledger line of an invoice whose invoice was never mirrored.** Its `move_type` says it came
 *   from an invoice and its `invoice_id` is empty, so a reader of the ledger cannot open the
 *   invoice behind the figure.
 * - **A payment whose journal entry is missing.** The payment is counted in collections and cannot
 *   be tied to the ledger, which is the step an accountant takes first.
 * - **An invoice naming a sales order the mirror does not hold.** Order-to-invoice traceability —
 *   "what did we actually bill for this order?" — has no answer for it.
 *
 * None of these makes a total wrong. All of them make a question unanswerable, which is why they are
 * reported as confirmed and not as warnings: the link is demonstrably absent, not merely suspicious.
 */
final class UnresolvedDocumentRelationships extends MirrorCheck implements KeptForItsAccount
{
    public function key(): string
    {
        return 'unresolved_document_relationships';
    }

    public function dataset(): string
    {
        return 'document links';
    }

    public function affectedMetrics(): array
    {
        return ['invoiced_revenue', 'collections', 'ledger_revenue', 'qty_invoiced'];
    }

    protected function label(): string
    {
        return 'Unresolved document relationships';
    }

    protected function labelAr(): string
    {
        return 'علاقات مستندات غير محلولة';
    }

    protected function remediation(): array
    {
        return [
            'en' => 'Re-run the step that owns the document the link points at — the ledger, '
                .'invoices or orders. A link that still does not resolve names a document outside '
                .'the imported history rather than merely late, and extending the backfill to its '
                .'date is what closes it. No figure is wrong meanwhile; a drilldown simply stops.',
            'ar' => 'أعد تشغيل الخطوة المالكة للمستند الذي تشير إليه الصلة — الدفتر أو الفواتير أو '
                .'الطلبات. والصلة التي تبقى بلا حلّ تسمّي مستنداً خارج التاريخ المستورد لا متأخراً '
                .'فحسب، وتمديد الاستيراد الرجعي إلى تاريخه هو ما يغلقها. ولا رقم خاطئ في الأثناء؛ '
                .'إنما يتوقّف تنقّل.',
        ];
    }

    protected function retryAction(): ?string
    {
        return 'api.v1.admin.sync.run';
    }

    public function run(QualityScope $scope): array
    {
        if ($scope->isEmpty()) {
            return [];
        }

        $verifiedAt = $this->mirrorWrittenAt($scope->connectionIds());

        $findings = array_merge(
            $this->ledgerLinesWithNoDocument($scope, $verifiedAt),
            $this->invoiceLinesWithNoInvoice($scope, $verifiedAt),
            $this->paymentsWithNoEntry($scope, $verifiedAt),
            $this->invoicesWithNoOrigin($scope, $verifiedAt),
        );

        if ($findings === []) {
            $findings[] = $this->clean(
                [
                    'en' => 'Every ledger line reaches a document, every payment reaches its journal '
                        .'entry, and every invoice that names a source order can reach it.',
                    'ar' => 'كل سطر دفتري يبلغ مستنداً، وكل دفعة تبلغ قيدها، وكل فاتورة تسمّي طلباً '
                        .'مصدراً تستطيع بلوغه.',
                ],
                ['links_checked' => 4],
                $verifiedAt,
            );
        }

        return $findings;
    }

    /** @return list<Finding> */
    private function ledgerLinesWithNoDocument(QualityScope $scope, ?string $verifiedAt): array
    {
        $rows = $scope->table('accounting_entry_lines')
            ->whereNull('t.removed_at')
            ->whereNull('t.accounting_entry_id')
            ->whereNull('t.invoice_id')
            ->selectRaw('t.company_id, count(*) as lines, sum(abs(t.balance)) as amount,
                min(t.date) as earliest')
            ->groupBy('t.company_id')
            ->get();

        return $this->report($scope, $rows, $verifiedAt, Finding::MEDIUM, 'ledger_line_without_document',
            fn ($row): array => [
                'en' => $row->lines.' ledger line'.((int) $row->lines === 1 ? '' : 's')
                    .' belong to no entry and no invoice',
                'ar' => $row->lines.' سطراً دفترياً لا ينتمي إلى قيد ولا فاتورة',
            ],
            [
                'en' => 'The amounts are in the trial balance and cannot be traced to a document, '
                    .'so a reader who wants to know what one of them was for has nowhere to go. '
                    .'The balance itself is unaffected.',
                'ar' => 'المبالغ في ميزان المراجعة ولا يمكن تتبّعها إلى مستند، فالقارئ الذي يريد '
                    .'معرفة سببها لا موضع يقصده. أما الميزان نفسه فغير متأثر.',
            ],
            fn ($row): array => [
                'lines' => (int) $row->lines,
                'amount' => (string) $row->amount,
                'earliest' => $row->earliest === null ? null : (string) $row->earliest,
            ],
        );
    }

    /** @return list<Finding> */
    private function invoiceLinesWithNoInvoice(QualityScope $scope, ?string $verifiedAt): array
    {
        $rows = $scope->table('accounting_entry_lines')
            ->whereNull('t.removed_at')
            ->whereNull('t.invoice_id')
            ->whereIn('t.move_type', [...Invoice::CUSTOMER_TYPES, ...Invoice::SUPPLIER_TYPES])
            ->selectRaw('t.company_id, count(*) as lines, count(distinct t.move_odoo_id) as documents')
            ->groupBy('t.company_id')
            ->get();

        return $this->report($scope, $rows, $verifiedAt, Finding::MEDIUM, 'ledger_line_without_invoice',
            fn ($row): array => [
                'en' => $row->lines.' ledger line'.((int) $row->lines === 1 ? '' : 's')
                    .' come from '.$row->documents.' invoice'.((int) $row->documents === 1 ? '' : 's')
                    .' the mirror does not hold',
                'ar' => $row->lines.' سطراً دفترياً يأتي من '.$row->documents
                    .' فاتورة لا تحويها المرآة',
            ],
            [
                'en' => 'The line says it came from an invoice and the invoice is not mirrored, so '
                    .'a reader of the ledger cannot open the document behind the figure. This is '
                    .'normally an invoice older than the imported history.',
                'ar' => 'يقول السطر إنه جاء من فاتورة والفاتورة غير منسوخة، فلا يستطيع قارئ الدفتر '
                    .'فتح المستند وراء الرقم. وهذه عادةً فاتورة أقدم من التاريخ المستورد.',
            ],
            fn ($row): array => [
                'lines' => (int) $row->lines,
                'documents' => (int) $row->documents,
            ],
        );
    }

    /** @return list<Finding> */
    private function paymentsWithNoEntry(QualityScope $scope, ?string $verifiedAt): array
    {
        $rows = $scope->table('payments')
            ->leftJoin('accounting_entries as e', function ($join): void {
                $join->on('e.odoo_id', '=', 't.move_odoo_id')
                    ->on('e.odoo_connection_id', '=', 't.odoo_connection_id');
            })
            ->leftJoin('invoices as i', function ($join): void {
                $join->on('i.odoo_id', '=', 't.move_odoo_id')
                    ->on('i.odoo_connection_id', '=', 't.odoo_connection_id');
            })
            ->whereNull('t.removed_at')
            ->whereNotNull('t.move_odoo_id')
            ->whereNull('e.id')
            ->whereNull('i.id')
            ->selectRaw('t.company_id, count(*) as payments, sum(abs(t.amount)) as amount')
            ->groupBy('t.company_id')
            ->get();

        return $this->report($scope, $rows, $verifiedAt, Finding::MEDIUM, 'payment_without_entry',
            fn ($row): array => [
                'en' => $row->payments.' payment'.((int) $row->payments === 1 ? '' : 's')
                    .' cannot be traced to a journal entry',
                'ar' => $row->payments.' دفعة لا يمكن تتبّعها إلى قيد',
            ],
            [
                'en' => 'They are counted in collections and cannot be tied to the ledger, which is '
                    .'the first step anybody reconciling cash takes. The amounts themselves are '
                    .'right.',
                'ar' => 'تُحسب في التحصيلات ولا يمكن ربطها بالدفتر، وهي الخطوة الأولى لكل من يطابق '
                    .'النقد. أما المبالغ نفسها فصحيحة.',
            ],
            fn ($row): array => [
                'payments' => (int) $row->payments,
                'amount' => (string) $row->amount,
            ],
        );
    }

    /** @return list<Finding> */
    private function invoicesWithNoOrigin(QualityScope $scope, ?string $verifiedAt): array
    {
        $rows = $scope->table('invoices')
            ->leftJoin('sales_orders as o', function ($join): void {
                $join->on('o.name', '=', 't.invoice_origin')
                    ->on('o.odoo_connection_id', '=', 't.odoo_connection_id')
                    ->whereNull('o.removed_at');
            })
            ->whereNull('t.removed_at')
            ->whereNotNull('t.invoice_origin')
            ->where('t.invoice_origin', '!=', '')
            ->whereIn('t.move_type', Invoice::CUSTOMER_TYPES)
            ->whereNull('o.id')
            ->selectRaw('t.company_id, count(*) as invoices, min(t.invoice_date) as earliest,
                max(t.invoice_date) as latest')
            ->groupBy('t.company_id')
            ->get();

        return $this->report($scope, $rows, $verifiedAt, Finding::LOW, 'invoice_without_source_order',
            fn ($row): array => [
                'en' => $row->invoices.' invoice'.((int) $row->invoices === 1 ? '' : 's')
                    .' name a source order the mirror does not hold',
                'ar' => $row->invoices.' فاتورة تسمّي طلباً مصدراً لا تحويه المرآة',
            ],
            [
                'en' => '"What did we actually bill for this order?" has no answer for them. An '
                    .'invoice raised from something other than a sales order — a subscription run, '
                    .'a manual bill — also looks like this, which is why it is reported as low '
                    .'rather than as a defect.',
                'ar' => 'لا جواب لها عن سؤال «بكم فوترنا هذا الطلب فعلاً؟». والفاتورة الصادرة عن غير '
                    .'طلب بيع — دورة اشتراك أو فاتورة يدوية — تبدو هكذا أيضاً، ولهذا تُعرض منخفضة '
                    .'لا بوصفها خللاً.',
            ],
            fn ($row): array => [
                'invoices' => (int) $row->invoices,
                'from' => $row->earliest === null ? null : (string) $row->earliest,
                'to' => $row->latest === null ? null : (string) $row->latest,
            ],
        );
    }

    /**
     * @param  Collection<int, object>  $rows
     * @param  callable(object): array{en: string, ar: string}  $title
     * @param  array{en: string, ar: string}  $detail
     * @param  callable(object): array<string, mixed>  $evidence
     * @return list<Finding>
     */
    private function report(
        QualityScope $scope,
        $rows,
        ?string $verifiedAt,
        string $severity,
        string $shape,
        callable $title,
        array $detail,
        callable $evidence,
    ): array {
        $findings = [];

        foreach ($rows as $row) {
            $companyId = (int) $row->company_id;
            $connectionId = $scope->connectionOf($companyId);

            $findings[] = $this->confirmed(
                $severity,
                $title($row),
                $detail,
                ['shape' => $shape] + $evidence($row),
                $connectionId, $connectionId === null ? null : $scope->connectionName($connectionId),
                $companyId, $scope->companyName($companyId), $verifiedAt,
            );
        }

        return $findings;
    }
}
