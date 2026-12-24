<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Insights\Detectors;

use App\Domain\Access\Permissions;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Intelligence\Insights\AnswersNobody;
use App\Domain\Intelligence\Insights\Detector;
use App\Domain\Intelligence\Insights\HasLimits;
use App\Domain\Intelligence\Insights\Insight;
use App\Domain\Intelligence\Insights\Unavailable;
use App\Domain\Quality\Finding;
use App\Domain\Quality\QualityCenter;
use App\Domain\Quality\QualityRegistry;
use App\Domain\Quality\QualityScope;
use App\Models\User;

/**
 * §30's confirmed findings, brought to the screen where the figures they spoil are read.
 *
 * Two requirements meet here. §39 lists *"data quality issues"* among the observations the Insights
 * Center must make, and §30 ends with *"The AI must consume relevant data quality warnings."* Both
 * describe the same failure mode: a finding that exists, is correct, and is on a page nobody opens
 * until after they have acted on a figure it explains.
 *
 * {@see StaleData} already answers the first question — how old are these numbers — for every reader
 * and before everything else. This answers the second: of the measured conditions, which ones are
 * *confirmed* for the companies in scope, and what do they make wrong. Only confirmed findings are
 * carried. Warnings are correct behaviour reported honestly (an optional field Odoo does not expose,
 * a shared customer name) and putting them in front of an owner reading a revenue card would teach
 * them to dismiss the whole list.
 *
 * ## Severity follows the worst finding, not the count
 *
 * A single critical finding outranks twenty low ones, because one figure that is wrong matters more
 * than twenty that are slightly incomplete. The weight is the severity rank, so the ordering inside
 * the Insights Center matches the ordering inside the Data Quality Center and a reader moving
 * between them sees the same thing in the same order.
 *
 * ## Why it reads rather than re-runs
 *
 * The checks read the mirror and the records the synchronisation and the reconciliation wrote down.
 * Nothing here contacts Odoo, so an insight list — which is generated on a schedule as well as on
 * demand — costs the owner's server nothing.
 *
 * ## Why it is gated, when `stale_data` is not
 *
 * Every sentence this card can produce ends at the same place: open the Data Quality Center, read
 * the evidence, run the step again. That page is `admin.view_sync_health`, so a reader without the
 * permission would be handed a card whose only action is a door they cannot open — and §27's rule
 * is to deny by default, not to show the menu and refuse at the handle. Two further things follow
 * from the gate, and both are why it is the right one rather than a convenient one:
 *
 * - The card names the figures a finding spoils, and those names are the vocabulary of the figures
 *   themselves — `gross_margin` among them. A reader barred from the margin is not told that the
 *   margin exists by a card about data quality, which is the same rule `margin_compression` follows.
 * - Nobody loses the warning that matters most to a reader of figures. {@see StaleData} answers *how
 *   old are these numbers* for every reader and no permission closes it, because age is a property
 *   of the figure in front of them rather than of the machinery behind it.
 */
final class DataQualityIssues implements AnswersNobody, Detector
{
    use HasLimits;

    /** Name at most this many conditions in the body; the rest are counted. */
    private const NAMED = 4;

    public function key(): string
    {
        return 'data_quality_issues';
    }

    public function permission(): ?string
    {
        return Permissions::ADMIN_VIEW_SYNC_HEALTH;
    }

    public function detect(MetricContext $context, ?User $user): array|Unavailable
    {
        if ($context->companyIds === []) {
            return [];
        }

        $scope = QualityScope::of($user ?? new User, $context->companyIds);

        if ($scope->isEmpty()) {
            return [];
        }

        // What was read from the accounting system is what these figures rest on. The other conditions are
        // never confirmed, and working a tax out would keep everybody's front page waiting.
        $asked = QualityRegistry::keysOfTheImport();
        $report = QualityCenter::make()->report($scope, $asked);
        $confirmed = $report['confirmed'];

        if ($confirmed === []) {
            return [];
        }

        $worst = $confirmed[0];
        $metrics = [];

        foreach ($confirmed as $finding) {
            foreach ($finding->affectedMetrics as $metric) {
                $metrics[$metric] = true;
            }
        }

        $named = array_slice(array_map(
            static fn (Finding $finding): string => $finding->title['en'],
            $confirmed,
        ), 0, self::NAMED);

        $namedAr = array_slice(array_map(
            static fn (Finding $finding): string => $finding->title['ar'],
            $confirmed,
        ), 0, self::NAMED);

        return [new Insight(
            kind: $this->key(),
            severity: in_array($worst->severity, [Finding::CRITICAL, Finding::HIGH], true)
                ? Insight::URGENT
                : Insight::NOTABLE,
            title: [
                'en' => count($confirmed).' confirmed data quality '
                    .(count($confirmed) === 1 ? 'issue affects' : 'issues affect').' these figures',
                'ar' => count($confirmed).' مشكلة جودة بيانات مؤكَّدة تؤثر في هذه الأرقام',
            ],
            body: [
                'en' => implode('. ', $named).(count($confirmed) > self::NAMED
                    ? '. And '.(count($confirmed) - self::NAMED).' more.'
                    : '.').' Each is measured, not suspected: the Data Quality Center shows the '
                    .'evidence, which figures it affects and whether a retry would close it.',
                'ar' => implode('. ', $namedAr).(count($confirmed) > self::NAMED
                    ? '. و'.(count($confirmed) - self::NAMED).' أخرى.'
                    : '.').' وكلٌّ منها مقيس لا مشكوك فيه: ويعرض مركز جودة البيانات الدليل، وأي '
                    .'الأرقام يتأثر، وما إذا كانت إعادة المحاولة تغلقه.',
            ],
            figures: [
                'confirmed_findings' => count($confirmed),
                'worst_severity' => $worst->severity,
                // Conditions, not rows: `counts.unknowns` counts findings, and one condition can
                // report several, so a figure named for conditions must come from the methodology.
                'unknown_conditions' => $report['methodology']['conditions_unknown'],
                'affected_figures' => array_keys($metrics),
            ],
            where: ['route' => '/admin/data-quality'],
            method: [
                'en' => 'The confirmed findings of all '
                    .count($asked).' data quality conditions of what was read from Odoo, for the '
                    .'companies in scope. Warnings and unknowns are deliberately left out of this '
                    .'card and shown on the Data Quality Center itself.',
                'ar' => 'النتائج المؤكَّدة لكل حالات جودة البيانات المقروءة من أودو وعددها '
                    .count($asked).' للشركات ضمن النطاق. أما التحذيرات '
                    .'والمجهولات فتُستبعَد عمداً من هذه البطاقة وتُعرض في مركز جودة البيانات نفسه.',
            ],
            direction: Insight::FLAT,
            companyIds: $context->companyIds,
            weight: 10 - $worst->rank(),
            action: [
                'en' => 'Open the Data Quality Center and work down the confirmed list: each finding '
                    .'names what to do and whether re-running a step would close it.',
                'ar' => 'افتح مركز جودة البيانات واعمل من أعلى القائمة المؤكَّدة: كل نتيجة تسمّي ما '
                    .'ينبغي فعله وما إذا كانت إعادة تشغيل خطوة تغلقه.',
            ],
            limitations: [
                [
                    'en' => 'Only confirmed findings are counted here. Warnings — a field Odoo does '
                        .'not expose, two customers sharing a name — are correct behaviour reported '
                        .'honestly and are on the Data Quality Center instead.',
                    'ar' => 'تُحسب هنا النتائج المؤكَّدة وحدها. أما التحذيرات — حقلٌ لا يعرضه أودو، '
                        .'عميلان يتشاركان الاسم — فسلوك صحيح يُعرض بأمانة، ومكانه مركز جودة البيانات.',
                ],
                [
                    'en' => $report['counts']['unknowns'] === 0
                        ? 'Every condition could be evaluated for this scope.'
                        : 'Conditions that could not be evaluated at all: '.$report['counts']['unknowns']
                            .'. They are reported as unknown rather than clean, so this card is not a '
                            .'statement that nothing else is wrong.',
                    'ar' => $report['counts']['unknowns'] === 0
                        ? 'أمكن تقييم كل حالة ضمن هذا النطاق.'
                        : 'حالات تعذّر تقييمها إطلاقاً: '.$report['counts']['unknowns'].'. وتُعرض مجهولةً '
                            .'لا سليمة، فليست هذه البطاقة تصريحاً بأن لا خطأ سواها.',
                ],
            ],
        )];
    }
}
