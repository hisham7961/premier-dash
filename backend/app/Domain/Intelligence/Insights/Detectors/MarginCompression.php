<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Insights\Detectors;

use App\Domain\Access\Permissions;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Intelligence\Insights\AnswersNobody;
use App\Domain\Intelligence\Insights\Detector;
use App\Domain\Intelligence\Insights\HasLimits;
use App\Domain\Intelligence\Insights\Insight;
use App\Domain\Intelligence\Insights\Reading;
use App\Domain\Intelligence\Insights\Unavailable;
use App\Domain\Support\Figures;
use App\Models\User;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * Margin falling while revenue holds — the thing a revenue figure hides.
 *
 * `margin_percent` is a **ratio** metric, which is why this detector reads it from the registry
 * rather than computing it: the registry recalculates a ratio from the underlying totals
 * instead of averaging row margins, and *"never sum percentages or averages incorrectly"* is
 * exactly the mistake a per-screen calculation makes here.
 *
 * The comparison is in **percentage points**, not as a percentage change of a percentage. A
 * margin going from 20% to 18% is a two-point fall, not a ten per cent one, and reporting it
 * the second way makes it sound either trivial or catastrophic depending on the base.
 */
final class MarginCompression implements AnswersNobody, Detector
{
    use HasLimits;

    private const USUAL = [
        // Two percentage points. Below that, pricing noise.
        'points' => '2',
    ];

    private const SCALES = ['points'];

    public function __construct(private readonly Reading $reading) {}

    public function key(): string
    {
        return 'margin_compression';
    }

    public function permission(): ?string
    {
        return Permissions::FINANCE_VIEW_PROFIT;
    }

    public function detect(MetricContext $context, ?User $user): array|Unavailable
    {
        $now = $this->reading->total('margin_percent', $context, $user);
        $before = $this->reading->previous('margin_percent', $context, $user);

        if (! $now->isAvailable()) {
            // Usually a cost that was never imported. That is not a margin of zero.
            return Unavailable::metricUnavailable('margin_percent');
        }

        if (! $before->isAvailable()) {
            return Unavailable::tooLittleHistory(2, 1, 'comparable periods', 'فترة قابلة للمقارنة');
        }

        $current = $this->reading->amount($now);
        $earlier = $this->reading->amount($before);

        if ($current === null || $earlier === null) {
            return [];
        }

        $points = $current->minus($earlier);

        if ($points->abs()->isLessThan(BigDecimal::of($this->at('points')))) {
            return [];
        }

        $fell = $points->isNegative();
        $moved = $points->abs()->toScale(1, RoundingMode::HalfUp);
        $from = $earlier->toScale(1, RoundingMode::HalfUp);
        $to = $current->toScale(1, RoundingMode::HalfUp);

        return [new Insight(
            kind: $this->key(),
            severity: $fell ? Insight::URGENT : Insight::NOTABLE,
            title: [
                // The basis is in the title because the title is what travels into a push
                // notification, where there is no category chip and no method block to carry
                // it. A reader who sees a margin move on their phone and then finds the
                // dashboard's own margin unchanged has been told two things under one name.
                'en' => $fell
                    ? 'Gross margin (orders) fell '.$moved.' points'
                    : 'Gross margin (orders) rose '.$moved.' points',
                'ar' => $fell
                    ? 'هامش الربح (حسب أوامر البيع) انخفض '.Figures::inline((string) $moved).' نقطة'
                    : 'هامش الربح (حسب أوامر البيع) ارتفع '.Figures::inline((string) $moved).' نقطة',
            ],
            body: [
                'en' => 'From '.$from.'% in the previous period to '.$to.'% in this one.',
                'ar' => 'من '.Figures::inline(Figures::percent($from)).' في الفترة السابقة إلى '
                    .Figures::inline(Figures::percent($to)).' في هذه الفترة.',
            ],
            figures: [
                'current_percent' => Figures::percent($to),
                'previous_percent' => Figures::percent($from),
                // Points, not a percentage: a fall from 40.8% to 37.2% is 3.6 points and is
                // not a 3.6% fall. The label says which, and no sign is appended here.
                'points' => (string) $points->toScale(1, RoundingMode::HalfUp),
            ],
            where: ['route' => '/statistics', 'query' => ['metric' => 'margin_percent', 'compare' => 'previous_period']],
            method: [
                'en' => 'Gross margin on confirmed sales lines, at ordered quantities — not the '
                    .'ledger\'s — recalculated '
                    .'from revenue and cost totals for each period, not averaged from line margins, '
                    .'and compared in percentage points. Reported at a movement of '.$this->at('points')
                    .' points or more. The dashboard\'s margin is another figure, read from the '
                    .'posted entries.',
                'ar' => 'هامش الربح على سطور المبيعات المؤكّدة لا على دفتر الأستاذ؛ يُعاد حسابه من '
                    .'إجمالي الإيراد والتكلفة لكل فترة، لا من متوسط هوامش السطور، ويُقارَن بالنقاط '
                    .'المئوية. يُعرض عند حركة '.Figures::inline($this->at('points')).' نقطة فأكثر. '
                    .'وهامش لوحة المعلومات رقم آخر، يُقرأ من القيود المرحّلة.',
            ],
            direction: $fell ? Insight::DOWN : Insight::UP,
            companyIds: $context->companyIds,
            weight: (float) $moved->__toString(),
            action: [
                'en' => 'Open margin by product for both periods and compare the products that '
                    .'moved: a change of mix and a change of price read alike in one figure.',
                'ar' => 'افتح الهامش حسب المنتج للفترتين وقارن المنتجات التي تحرّكت: فتغيّر المزيج '
                    .'وتغيّر السعر يُقرآن سواءً في رقم واحد.',
            ],
            report: ['id' => 'sales_by_product'],
            limitations: [
                [
                    'en' => 'Measured on confirmed sales lines at ordered quantities, not on the '
                        .'ledger. The dashboard\'s own margin is read from the posted entries and can differ.',
                    'ar' => 'مقيس على سطور المبيعات المؤكّدة بالكميات المطلوبة لا على دفتر الأستاذ. '
                        .'وهامش لوحة المعلومات نفسها يُقرأ من القيود المرحّلة وقد يختلف.',
                ],
                [
                    'en' => 'Lines with no recorded cost sit outside both halves of the ratio, so a '
                        .'change in how many lines carry a cost moves this figure too.',
                    'ar' => 'السطور بلا تكلفة مسجّلة خارج طرفَي النسبة، فتغيّر عدد السطور التي تحمل '
                        .'تكلفة يحرّك هذا الرقم أيضاً.',
                ],
            ],
        )];
    }
}
