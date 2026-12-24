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
 * Revenue this period against the one before it.
 *
 * The simplest insight there is, and the one most easily got wrong. Three decisions:
 *
 * **A threshold, not every change.** Revenue is never exactly flat, so an engine that reports
 * every movement reports noise and is ignored within a week. Ten per cent is the line, and it
 * is stated in the method so a reader knows what was not reported.
 *
 * **Comparable periods.** `DateRange::previous()` returns a period of the same length ending
 * where this one begins. The brief's warning — *"Clearly distinguish full-month comparisons
 * from month-to-date comparisons"* — is handled upstream by the preset, and the method sentence
 * names both periods so there is nothing to guess.
 *
 * **No percentage without a denominator.** A period after a period with no revenue has no
 * growth rate; it has a first sale. The insight says the figure and not a multiple.
 */
final class RevenueShift implements AnswersNobody, Detector
{
    use HasLimits;

    private const USUAL = [
        // Below this, it is noise.
        'percent' => '10',
    ];

    private const SCALES = ['percent'];

    public function __construct(private readonly Reading $reading) {}

    public function key(): string
    {
        return 'revenue_shift';
    }

    public function permission(): ?string
    {
        return Permissions::SALES_VIEW;
    }

    public function detect(MetricContext $context, ?User $user): array|Unavailable
    {
        $now = $this->reading->total('revenue', $context, $user);
        $before = $this->reading->previous('revenue', $context, $user);

        if (! $now->isAvailable()) {
            return Unavailable::metricUnavailable('revenue');
        }

        if (! $before->isAvailable()) {
            return Unavailable::tooLittleHistory(2, 1, 'comparable periods', 'فترة قابلة للمقارنة');
        }

        $current = $this->reading->amount($now);
        $earlier = $this->reading->amount($before);
        $change = $this->reading->change($current, $earlier);

        if ($current === null || $earlier === null || $change === null) {
            return [];
        }

        if ($change->abs()->isLessThan(BigDecimal::of($this->at('percent')))) {
            return [];
        }

        $rose = $change->isPositive();
        $percent = $change->abs()->toScale(1, RoundingMode::HalfUp);
        $currency = $context->reportingCurrency;
        $now = Figures::inline(Figures::money($current, $currency));
        $before = Figures::inline(Figures::money($earlier, $currency));

        return [new Insight(
            kind: $this->key(),
            // A fall is urgent; a rise is worth knowing. Both are reported, because an engine
            // that only reports bad news is one the owner learns to dread opening.
            severity: $rose ? Insight::NOTABLE : Insight::URGENT,
            title: [
                'en' => $rose ? 'Revenue is up '.$percent.'%' : 'Revenue is down '.$percent.'%',
                'ar' => $rose
                    ? 'الإيراد مرتفع '.Figures::inline(Figures::percent($percent))
                    : 'الإيراد منخفض '.Figures::inline(Figures::percent($percent)),
            ],
            body: [
                'en' => 'This period: '.$now.'. The period before: '.$before.'.',
                'ar' => 'هذه الفترة: '.$now.'. الفترة السابقة: '.$before.'.',
            ],
            figures: [
                'current' => Figures::money($current, $currency),
                'previous' => Figures::money($earlier, $currency),
                'change_percent' => Figures::percent($percent),
            ],
            where: ['route' => '/statistics', 'query' => ['metric' => 'revenue', 'compare' => 'previous_period']],
            method: [
                'en' => 'Revenue for '.$context->range->start->toDateString().' to '
                    .$context->range->end->toDateString().', against the preceding period of the same '
                    .'length. Reported when the change is at least '.$this->at('percent').'%.',
                'ar' => 'الإيراد من '.Figures::inline($context->range->start->toDateString()).' إلى '
                    .Figures::inline($context->range->end->toDateString())
                    .' مقابل الفترة السابقة بالطول نفسه. '
                    .'يُعرض عندما يبلغ التغيّر '.Figures::inline($this->at('percent').'%').' فأكثر.',
            ],
            direction: $rose ? Insight::UP : Insight::DOWN,
            companyIds: $context->companyIds,
            weight: (float) $percent->__toString(),
            action: [
                'en' => 'Open sales over time for both periods and look at which customers and '
                    .'products moved, before reading a cause into the change.',
                'ar' => 'افتح المبيعات عبر الزمن للفترتين وانظر أي العملاء والمنتجات تحرّك، قبل أن '
                    .'تنسب سبباً لهذا التغيّر.',
            ],
            report: ['id' => 'sales_over_time'],
            limitations: [
                [
                    'en' => 'Measured on confirmed sales orders rather than invoices, so a change '
                        .'here need not have reached the ledger yet.',
                    'ar' => 'مقيس على أوامر البيع المؤكّدة لا على الفواتير، فالتغيّر هنا قد لا يكون '
                        .'قد بلغ دفتر الأستاذ بعد.',
                ],
                [
                    'en' => 'Compared against the preceding period of the same length, which is not '
                        .'a seasonal comparison: a period that is always quieter reads as a fall.',
                    'ar' => 'المقارنة مع الفترة السابقة بالطول نفسه، وهي ليست مقارنة موسمية: '
                        .'فالفترة الأهدأ دائماً تُقرأ انخفاضاً.',
                ],
            ],
        )];
    }
}
