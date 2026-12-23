<?php

declare(strict_types=1);

namespace App\Domain\Quality\Checks;

use App\Domain\Access\Permissions;
use App\Domain\Quality\Finding;
use App\Domain\Quality\MirrorCheck;
use App\Domain\Quality\QualityScope;
use App\Domain\Reconciliation\FinancialMeasure;
use App\Domain\Reconciliation\FinancialReconciler;
use Illuminate\Support\Facades\DB;

/**
 * What the last financial reconciliation found, read rather than re-run.
 *
 * V3 §31's comparison is eight aggregate reads per period against Odoo, so it runs as a job and
 * writes its answers down. This check reads those answers. It does not call Odoo — opening the Data
 * Quality Center must cost the owner's server nothing, and a page that silently fires seventy
 * aggregate queries at a production ERP every time somebody looks at it would be its own incident.
 *
 * What it reports, in the order an owner would want it:
 *
 * - **Measures that disagree**, one finding per measure, with the largest gap named and the periods
 *   counted. The severity follows the money: a measure out by more than a tenth of what Odoo
 *   reported is high, anything else medium.
 * - **Measures Odoo would not answer** — the model is not installed, or the integration user was
 *   refused. Unknown, never healthy.
 * - **A reconciliation that never ran, or never finished.** Unknown as well, and the commonest
 *   answer on a new connection: nothing has been compared yet, which is not the same as agreement.
 *
 * Every number here is the reconciliation's own. Nothing is recomputed, because a figure computed
 * twice by two different pieces of code is two figures.
 */
final class OdooReconciliationDiscrepancies extends MirrorCheck
{
    /** A gap larger than this share of Odoo's own figure is reported as high. */
    private const MATERIAL_PERCENT = '10';

    public function key(): string
    {
        return 'odoo_reconciliation_discrepancies';
    }

    public function dataset(): string
    {
        return 'source reconciliation';
    }

    public function affectedMetrics(): array
    {
        return ['revenue', 'invoiced_revenue', 'collections', 'outstanding_balance', 'inventory_value'];
    }

    protected function label(): string
    {
        return 'Odoo reconciliation discrepancies';
    }

    protected function labelAr(): string
    {
        return 'فروق المطابقة مع أودو';
    }

    protected function remediation(): array
    {
        return [
            'en' => 'Export the discrepancy report and read it by period: a gap confined to the '
                .'oldest months is import history that does not reach that far, and extending the '
                .'backfill closes it. A gap in the current month is usually a lane behind on its '
                .'schedule, and re-running the step closes it. Nothing is ever changed in Odoo to '
                .'make the comparison pass.',
            'ar' => 'صدِّر تقرير الفروق واقرأه حسب الفترة: فالفرق المحصور في أقدم الأشهر هو تاريخ '
                .'استيراد لا يمتد إلى هناك، ويغلقه تمديد الاستيراد الرجعي. والفرق في الشهر الحالي '
                .'عادةً مسارٌ متأخر عن جدولته، وتغلقه إعادة تشغيل الخطوة. ولا يُغيَّر شيء في أودو '
                .'أبداً لتنجح المطابقة.',
        ];
    }

    protected function retryAction(): ?string
    {
        return 'api.v1.admin.reconciliation.run';
    }

    public function run(QualityScope $scope): array
    {
        $connections = $scope->connectionIds();

        if ($connections === []) {
            return [];
        }

        $findings = [];

        foreach ($connections as $connectionId) {
            $findings = array_merge($findings, $this->forConnection($scope, $connectionId));
        }

        return $findings;
    }

    /** @return list<Finding> */
    private function forConnection(QualityScope $scope, int $connectionId): array
    {
        $name = $scope->connectionName($connectionId);

        $run = DB::table('reconciliation_runs')
            ->where('odoo_connection_id', $connectionId)
            ->orderByDesc('id')
            ->first();

        if ($run === null) {
            return [$this->unknown(
                [
                    'en' => 'No financial reconciliation has been run against this connection yet, '
                        .'so whether Odoo and the mirror agree on the money is unknown. It is a '
                        .'read-only comparison: Odoo is aggregated, never written.',
                    'ar' => 'لم تُشغَّل أي مطابقة مالية على هذا الاتصال بعد، فاتفاق أودو والمرآة على '
                        .'الأرقام مجهول. وهي مقارنة للقراءة فقط: يُجمَّع أودو ولا يُكتَب فيه أبداً.',
                ],
                ['state' => 'never_run'],
                $connectionId, $name,
            )];
        }

        $rows = DB::table('reconciliation_checks')
            ->where('batch_id', $run->batch_id)
            ->whereIn('company_id', $scope->companyIds)
            ->get();

        if ($rows->isEmpty()) {
            return [$this->unknown(
                [
                    'en' => 'The last reconciliation of this connection covered no company you are '
                        .'entitled to read, so it says nothing about the figures on your screens.',
                    'ar' => 'لم تشمل آخر مطابقة لهذا الاتصال أي شركة يحقّ لك قراءتها، فهي لا تقول '
                        .'شيئاً عن الأرقام التي على شاشاتك.',
                ],
                ['state' => (string) $run->state, 'batch' => (string) $run->batch_id],
                $connectionId, $name,
            )];
        }

        $findings = [];
        $byMeasure = [];

        foreach ($rows as $row) {
            $byMeasure[(string) $row->measure][] = $row;
        }

        foreach ($byMeasure as $measure => $measureRows) {
            $finding = $this->forMeasure($scope, $connectionId, $name, $measure, $measureRows,
                $run->finished_at === null ? null : (string) $run->finished_at);

            if ($finding !== null) {
                $findings[] = $finding;
            }
        }

        if ((string) $run->state === 'running' || (string) $run->state === 'stopped') {
            $findings[] = $this->unknown(
                [
                    'en' => 'The last reconciliation of this connection '
                        .((string) $run->state === 'running' ? 'has not finished' : 'was stopped')
                        .': '.$run->units_done.' of '.$run->units_total.' comparisons were made. '
                        .'The measures it did not reach are recorded as not attempted, not as '
                        .'agreement.',
                    'ar' => 'آخر مطابقة لهذا الاتصال '
                        .((string) $run->state === 'running' ? 'لم تنتهِ' : 'أُوقفت')
                        .': أُجريت '.$run->units_done.' من '.$run->units_total.' مقارنة. '
                        .'والمقاييس التي لم تبلغها مسجَّلة بوصفها لم تُحاوَل، لا بوصفها متفقة.',
                ],
                [
                    'state' => (string) $run->state,
                    'units_done' => (int) $run->units_done,
                    'units_total' => (int) $run->units_total,
                ],
                $connectionId, $name,
            );
        }

        if ($findings === []) {
            $findings[] = $this->clean(
                [
                    'en' => 'Every measure the last reconciliation compared agreed with Odoo to '
                        .'within the currency\'s smallest unit, across '.count($rows).' company, '
                        .'currency and period combinations.',
                    'ar' => 'اتفق كل مقياس قارنته آخر مطابقة مع أودو ضمن أصغر وحدة من العملة، عبر '
                        .count($rows).' تركيبة من الشركة والعملة والفترة.',
                ],
                ['comparisons' => count($rows), 'batch' => (string) $run->batch_id],
                $run->finished_at === null ? null : (string) $run->finished_at,
            );
        }

        return $findings;
    }

    /** @param  list<object>  $rows */
    private function forMeasure(
        QualityScope $scope,
        int $connectionId,
        ?string $connectionName,
        string $measure,
        array $rows,
        ?string $checkedAt,
    ): ?Finding {
        $declared = FinancialMeasure::get($measure);
        $label = $declared['label'] ?? $measure;
        $labelAr = $declared['label_ar'] ?? $measure;

        $differs = array_values(array_filter($rows,
            fn ($row) => (string) $row->status === FinancialReconciler::DIFFERS));
        $unanswered = array_values(array_filter($rows, fn ($row) => in_array((string) $row->status, [
            FinancialReconciler::SOURCE_UNAVAILABLE,
            FinancialReconciler::ACCESS_RESTRICTED,
            FinancialReconciler::UNVERIFIABLE,
        ], true)));

        if ($differs !== []) {
            return $this->discrepancy($scope, $connectionId, $connectionName, $label, $labelAr,
                $measure, $differs, $declared, $checkedAt);
        }

        if ($unanswered !== []) {
            $statuses = array_values(array_unique(array_map(
                fn ($row) => (string) $row->status, $unanswered)));

            return $this->unknown(
                [
                    'en' => $label.' could not be compared with Odoo: '
                        .$this->say($statuses[0]).'. The mirror\'s own figure is unchanged and '
                        .'unverified — it is not reported as agreeing.',
                    'ar' => 'تعذّرت مقارنة '.$labelAr.' مع أودو: '.$this->sayAr($statuses[0])
                        .'. ورقم المرآة نفسه دون تغيير ودون تحقّق — ولا يُعرض بوصفه متفقاً.',
                ],
                [
                    'measure' => $measure,
                    'statuses' => $statuses,
                    'periods' => count($unanswered),
                    'note' => $unanswered[0]->note === null ? null : (string) $unanswered[0]->note,
                ],
                $connectionId, $connectionName,
            );
        }

        return null;
    }

    /**
     * @param  list<object>  $differs
     * @param  array<string, mixed>|null  $declared
     */
    private function discrepancy(
        QualityScope $scope,
        int $connectionId,
        ?string $connectionName,
        string $label,
        string $labelAr,
        string $measure,
        array $differs,
        ?array $declared,
        ?string $checkedAt,
    ): Finding {
        usort($differs, fn ($a, $b) => bccomp(
            $this->magnitude($b), $this->magnitude($a), 6,
        ));

        $worst = $differs[0];
        $share = $this->share($worst);
        $material = $share !== null && bccomp($share, self::MATERIAL_PERCENT, 6) >= 0;

        $periods = [];
        // That the tax differs is for whoever keeps the mirror. How much it is takes the permissions on
        // amounts of tax.
        $lacks = $measure === FinancialMeasure::TAXES ? $scope->user->missingForFiguresOf(Permissions::FINANCE_VIEW_TAX) : null;
        $amount = static fn (mixed $value): ?string => $lacks === null ? (string) $value : null;

        foreach (array_slice($differs, 0, 10) as $row) {
            $periods[] = [
                'company' => $scope->companyName((int) $row->company_id),
                'currency' => $row->currency_code === null ? null : (string) $row->currency_code,
                'from' => (string) $row->period_start,
                'to' => (string) $row->period_end,
                'odoo' => $amount($row->source_value),
                'mirror' => $amount($row->local_value),
                'difference' => $amount($row->difference),
            ];
        }

        $finding = $material
            ? $this->confirmed(
                Finding::HIGH,
                [
                    'en' => $label.' differs from Odoo by more than a tenth in at least one period',
                    'ar' => 'تختلف '.$labelAr.' عن أودو بأكثر من العُشر في فترة واحدة على الأقل',
                ],
                [
                    'en' => 'Across '.count($differs).' company, currency and period combination'
                        .(count($differs) === 1 ? '' : 's').'. Both figures are recorded as each '
                        .'side reported them; neither has been adjusted to meet the other, and '
                        .'nothing was changed in Odoo.',
                    'ar' => 'عبر '.count($differs).' تركيبة من الشركة والعملة والفترة. والرقمان '
                        .'مسجَّلان كما أبلغ كل طرف؛ ولم يُعدَّل أحدهما ليلاقي الآخر، ولم يُغيَّر شيء '
                        .'في أودو.',
                ],
                [
                    'measure' => $measure,
                    'combinations' => count($differs),
                    'largest_gap_percent' => $share,
                    'periods' => $periods,
                ],
                $connectionId, $connectionName, null, null, $checkedAt,
            )
            : $this->confirmed(
                Finding::MEDIUM,
                [
                    'en' => $label.' differs from Odoo in '.count($differs).' period'
                        .(count($differs) === 1 ? '' : 's'),
                    'ar' => 'تختلف '.$labelAr.' عن أودو في '.count($differs).' فترة',
                ],
                [
                    'en' => 'The gap is under a tenth of what Odoo reported, which usually means a '
                        .'small number of records rather than a missing period. Both figures are '
                        .'recorded as each side reported them.',
                    'ar' => 'الفرق دون عُشر ما أبلغه أودو، وهو ما يعني عادةً عدداً صغيراً من السجلات '
                        .'لا فترةً مفقودة. والرقمان مسجَّلان كما أبلغ كل طرف.',
                ],
                [
                    'measure' => $measure,
                    'combinations' => count($differs),
                    'largest_gap_percent' => $share,
                    'periods' => $periods,
                ],
                $connectionId, $connectionName, null, null, $checkedAt,
            );

        return $finding->withMetrics($declared['metrics'] ?? $this->affectedMetrics());
    }

    /** The size of the gap, sign discarded, in exact decimals — never through a float. */
    private function magnitude(object $row): string
    {
        return $row->difference === null ? '0' : $this->positive((string) $row->difference);
    }

    /** The gap as a percentage of Odoo's own figure, or null where Odoo reported nothing. */
    private function share(object $row): ?string
    {
        $source = $row->source_value === null ? '0' : (string) $row->source_value;

        if (bccomp($source === '' ? '0' : $source, '0', 6) === 0) {
            return null;
        }

        $difference = $row->difference === null ? '0' : (string) $row->difference;

        return bcmul(bcdiv($this->positive($difference), $this->positive($source), 8), '100', 2);
    }

    private function positive(string $value): string
    {
        return bccomp($value, '0', 8) < 0 ? bcmul($value, '-1', 8) : $value;
    }

    private function say(string $status): string
    {
        return match ($status) {
            FinancialReconciler::SOURCE_UNAVAILABLE => 'the model it reads is not installed on this database',
            FinancialReconciler::ACCESS_RESTRICTED => 'Odoo refused the integration user the aggregate',
            default => 'the aggregate could not be read',
        };
    }

    private function sayAr(string $status): string
    {
        return match ($status) {
            FinancialReconciler::SOURCE_UNAVAILABLE => 'النموذج الذي تقرأه غير مثبَّت على قاعدة البيانات هذه',
            FinancialReconciler::ACCESS_RESTRICTED => 'رفض أودو إعطاء مستخدم التكامل التجميع',
            default => 'تعذّرت قراءة التجميع',
        };
    }
}
