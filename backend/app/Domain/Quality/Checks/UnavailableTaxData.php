<?php

declare(strict_types=1);

namespace App\Domain\Quality\Checks;

use App\Domain\Quality\Finding;
use App\Domain\Quality\KeptForItsAccount;
use App\Domain\Quality\MirrorCheck;
use App\Domain\Quality\QualityScope;
use App\Domain\Tax\TaxClassification;
use Illuminate\Support\Facades\DB;

/**
 * What the tax figures cannot answer, and why.
 *
 * Tax in Odoo is three things in three models: the rate itself (`account.tax`), the amount charged
 * on a document (`account.move.line` of the tax kind, mirrored as `invoice_taxes`), and the flag on
 * each tax saying whether the price people see already contains it (`price_include`). This platform
 * never assumes a rate — V3 forbids it — so every tax figure is read from the amounts Odoo recorded,
 * and a missing piece makes a figure unanswerable rather than approximate.
 *
 * Three ways the pieces go missing, each with a different consequence:
 *
 * - **An invoice charged tax and no tax lines were mirrored.** `amount_tax` says tax was charged;
 *   `invoice_taxes` holds nothing. The total tax collected is right and the breakdown by rate is
 *   short by the whole invoice.
 * - **A tax charged on a document is not in the tax table.** The amount is known, what kind of tax
 *   it is is not, so it cannot be placed in rated / zero-rated / exempt and the classification
 *   screens leave it out.
 * - **A tax this platform could not classify.** Odoo's own fields did not say enough — usually a
 *   tax of a kind this version expresses differently — so it stands as `unknown` rather than being
 *   guessed into a bucket.
 *
 * None of this is corrected here. A tax figure that cannot be built is reported as unavailable,
 * which is the whole point of the condition being on this page.
 */
final class UnavailableTaxData extends MirrorCheck implements KeptForItsAccount
{
    private const EXAMPLES = 10;

    public function key(): string
    {
        return 'unavailable_tax_data';
    }

    public function dataset(): string
    {
        return 'tax';
    }

    public function affectedMetrics(): array
    {
        return ['tax_collected', 'invoice_tax', 'tax_net', 'revenue_incl_tax'];
    }

    protected function label(): string
    {
        return 'Unavailable tax data';
    }

    protected function labelAr(): string
    {
        return 'بيانات ضريبية غير متاحة';
    }

    protected function remediation(): array
    {
        return [
            'en' => 'Re-run the invoice taxes and taxes steps. A tax that is still unclassified '
                .'afterwards is one this Odoo version describes in fields the platform does not yet '
                .'read: report it, and until then its amounts are counted in the total tax but left '
                .'out of the breakdown by kind, never guessed into one.',
            'ar' => 'أعد تشغيل خطوتَي ضرائب الفواتير والضرائب. والضريبة التي تبقى غير مصنَّفة بعدها '
                .'هي ضريبة تصفها نسخة أودو هذه بحقول لا تقرأها المنصّة بعد: أبلغ عنها، وإلى ذلك '
                .'الحين تُحسب مبالغها ضمن إجمالي الضريبة وتُستبعَد من التفصيل حسب النوع، ولا '
                .'تُخمَّن إليه أبداً.',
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
            $this->invoicesWithoutTaxLines($scope, $verifiedAt),
            $this->taxesNotMirrored($scope, $verifiedAt),
            $this->taxesNotClassified($scope, $verifiedAt),
        );

        if ($findings === []) {
            $findings[] = $this->clean(
                [
                    'en' => 'Every invoice that charged tax has its tax lines, every tax charged is '
                        .'in the tax table, and every tax is classified.',
                    'ar' => 'كل فاتورة حمَّلت ضريبة لها سطورها الضريبية، وكل ضريبة محمَّلة موجودة في '
                        .'جدول الضرائب، وكل ضريبة مصنَّفة.',
                ],
                [],
                $verifiedAt,
            );
        }

        return $findings;
    }

    /** @return list<Finding> */
    private function invoicesWithoutTaxLines(QualityScope $scope, ?string $verifiedAt): array
    {
        $rows = $scope->table('invoices')
            ->leftJoin('invoice_taxes as x', function ($join): void {
                $join->on('x.invoice_id', '=', 't.id')->whereNull('x.removed_at');
            })
            ->whereNull('t.removed_at')
            ->where('t.state', 'posted')
            ->where('t.amount_tax', '!=', 0)
            ->whereNull('x.id')
            ->selectRaw('t.company_id, count(*) as invoices, sum(abs(t.amount_tax)) as tax,
                min(t.invoice_date) as earliest, max(t.invoice_date) as latest')
            ->groupBy('t.company_id')
            ->get();

        $findings = [];

        foreach ($rows as $row) {
            $companyId = (int) $row->company_id;
            $connectionId = $scope->connectionOf($companyId);

            $findings[] = $this->confirmed(
                Finding::MEDIUM,
                [
                    'en' => $row->invoices.' posted invoice'.((int) $row->invoices === 1 ? '' : 's')
                        .' charged tax with no tax lines mirrored',
                    'ar' => $row->invoices.' فاتورة مرحَّلة حمَّلت ضريبة بلا سطور ضريبية منسوخة',
                ],
                [
                    'en' => 'The total tax collected is still right — it is read from the invoices '
                        .'themselves — but the breakdown by rate is short by these invoices, and a '
                        .'drilldown from a tax figure will not reach them.',
                    'ar' => 'ما زال إجمالي الضريبة المحصَّلة صحيحاً — فهو يُقرأ من الفواتير نفسها — '
                        .'لكن التفصيل حسب النسبة ناقص بهذه الفواتير، ولن يصل إليها التنقّل من رقم '
                        .'ضريبي.',
                ],
                [
                    'invoices' => (int) $row->invoices,
                    'tax_charged' => (string) $row->tax,
                    'from' => $row->earliest === null ? null : (string) $row->earliest,
                    'to' => $row->latest === null ? null : (string) $row->latest,
                ],
                $connectionId, $connectionId === null ? null : $scope->connectionName($connectionId),
                $companyId, $scope->companyName($companyId), $verifiedAt,
            );
        }

        return $findings;
    }

    /** @return list<Finding> */
    private function taxesNotMirrored(QualityScope $scope, ?string $verifiedAt): array
    {
        $rows = $scope->table('invoice_taxes')
            ->leftJoin('taxes as x', function ($join): void {
                $join->on('x.odoo_id', '=', 't.tax_odoo_id')
                    ->on('x.odoo_connection_id', '=', 't.odoo_connection_id');
            })
            ->whereNull('t.removed_at')
            ->whereNotNull('t.tax_odoo_id')
            ->whereNull('x.id')
            ->selectRaw('t.company_id, count(distinct t.tax_odoo_id) as taxes, count(*) as lines,
                min(t.name) as example_name')
            ->groupBy('t.company_id')
            ->get();

        $findings = [];

        foreach ($rows as $row) {
            $companyId = (int) $row->company_id;
            $connectionId = $scope->connectionOf($companyId);

            $findings[] = $this->confirmed(
                Finding::MEDIUM,
                [
                    'en' => $row->taxes.' tax'.((int) $row->taxes === 1 ? '' : 'es')
                        .' charged on documents are not in the tax table',
                    'ar' => $row->taxes.' ضريبة محمَّلة على مستندات ليست في جدول الضرائب',
                ],
                [
                    'en' => 'The amounts are known; what kind of tax they are is not. They cannot '
                        .'be placed in rated, zero-rated or exempt, so the tax classification '
                        .'screens leave them out rather than assign them a kind nobody recorded.',
                    'ar' => 'المبالغ معروفة؛ أما نوع الضريبة فلا. ولا يمكن وضعها في المعدَّلة أو '
                        .'صفرية النسبة أو المعفاة، فتستبعدها شاشات التصنيف الضريبي بدل أن تُسنِد '
                        .'إليها نوعاً لم يسجّله أحد.',
                ],
                [
                    'taxes' => (int) $row->taxes,
                    'tax_lines' => (int) $row->lines,
                    'example' => $row->example_name === null ? null : (string) $row->example_name,
                ],
                $connectionId, $connectionId === null ? null : $scope->connectionName($connectionId),
                $companyId, $scope->companyName($companyId), $verifiedAt,
            );
        }

        return $findings;
    }

    /** @return list<Finding> */
    private function taxesNotClassified(QualityScope $scope, ?string $verifiedAt): array
    {
        $rows = DB::table('taxes as t')
            ->whereIn('t.company_id', $scope->companyIds)
            ->whereNull('t.removed_at')
            ->where('t.active', true)
            ->where('t.classification', TaxClassification::UNKNOWN)
            ->selectRaw('t.company_id, count(*) as taxes')
            ->groupBy('t.company_id')
            ->get();

        $findings = [];

        foreach ($rows as $row) {
            $companyId = (int) $row->company_id;
            $connectionId = $scope->connectionOf($companyId);

            $names = DB::table('taxes')
                ->where('company_id', $companyId)
                ->whereNull('removed_at')
                ->where('active', true)
                ->where('classification', TaxClassification::UNKNOWN)
                ->orderBy('odoo_id')
                ->limit(self::EXAMPLES)
                ->pluck('name')
                ->all();

            $findings[] = $this->warning(
                Finding::LOW,
                [
                    'en' => $row->taxes.' active tax'.((int) $row->taxes === 1 ? '' : 'es')
                        .' could not be classified',
                    'ar' => $row->taxes.' ضريبة نشطة تعذّر تصنيفها',
                ],
                [
                    'en' => 'Odoo\'s own fields did not say enough to place them, so they stand as '
                        .'unknown rather than being guessed into rated, zero-rated or exempt. Their '
                        .'amounts are still counted in the total tax; they are left out of the '
                        .'breakdown by kind.',
                    'ar' => 'لم تقل حقول أودو نفسها ما يكفي لوضعها، فتبقى مجهولة بدل أن تُخمَّن إلى '
                        .'معدَّلة أو صفرية أو معفاة. وما زالت مبالغها محسوبة في إجمالي الضريبة؛ '
                        .'وتُستبعَد من التفصيل حسب النوع.',
                ],
                ['taxes' => (int) $row->taxes, 'examples' => array_map(strval(...), $names)],
                $connectionId, $connectionId === null ? null : $scope->connectionName($connectionId),
                $companyId, $scope->companyName($companyId), $verifiedAt,
            );
        }

        return $findings;
    }
}
