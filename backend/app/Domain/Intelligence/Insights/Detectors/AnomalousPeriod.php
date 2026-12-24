<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Insights\Detectors;

use App\Domain\Access\Permissions;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Intelligence\Forecast\Anomaly;
use App\Domain\Intelligence\Forecast\AnomalyDetector;
use App\Domain\Intelligence\Grain;
use App\Domain\Intelligence\Insights\AnswersNobody;
use App\Domain\Intelligence\Insights\Detector;
use App\Domain\Intelligence\Insights\HasLimits;
use App\Domain\Intelligence\Insights\Insight;
use App\Domain\Intelligence\Insights\SeriesScan;
use App\Domain\Intelligence\Insights\Unavailable;
use App\Domain\Support\Figures;
use App\Models\User;
use Brick\Math\RoundingMode;

/**
 * A day whose revenue does not look like the other days'.
 *
 * Statistics rather than a comparison, and it reuses the detector built in the Statistics Centre
 * rather than growing a second one: a modified Z-score on the median absolute deviation, which is
 * what you use when a single enormous day would drag a mean-and-standard-deviation test into saying
 * nothing is unusual. {@see SeriesScan} runs it, and holds the rules about what counts as a
 * measurement, what counts as a baseline and which anomaly is the worst - all of them shared with
 * {@see UnusualExpense}, which asks the same question of a different figure.
 *
 * What is this detector's own is the figure and the sentences: confirmed sales orders, what the
 * comparison cannot tell a reader, and where to look. One decision belongs here rather than in the
 * scan, because it is about sales and not about arithmetic: a day with no orders at all is reported
 * rather than dropped. The mirror cannot tell a closed day from an idle one, and the rest of the
 * cycle is the only thing in the series that can - so the scan decides from the cycle, and a day
 * the tills did not ring is the finding an owner most needs.
 */
final class AnomalousPeriod implements AnswersNobody, Detector
{
    use HasLimits;

    public function __construct(private readonly SeriesScan $scan) {}

    public function key(): string
    {
        return 'anomalous_period';
    }

    public function permission(): ?string
    {
        return Permissions::SALES_VIEW;
    }

    public function detect(MetricContext $context, ?User $user): array|Unavailable
    {
        $grain = $context->range->granularity();

        $scanned = $this->scan->worst('revenue', $grain, $context, $user, 'sales', 'مبيعات');

        if ($scanned instanceof Unavailable) {
            return $scanned;
        }

        if ($scanned === null) {
            return [];
        }

        $worst = $scanned['worst'];
        $found = $scanned['found'];
        $seasonRemoved = $scanned['season_removed'];
        // Why it was not removed, when it was not: a short count and a disagreement
        // between the positions are different reasons and the card states whichever applies.
        $seasonObservations = $scanned['season_observations'] ?? null;

        $high = $worst->direction === Anomaly::HIGH;
        $currency = $context->reportingCurrency;
        $observed = Figures::money($worst->observed, $currency);
        $expected = Figures::money($worst->expected, $currency);
        $observedInline = Figures::inline($observed);
        $expectedInline = Figures::inline($expected);

        $when = $this->scan->label($worst->bucket, $grain, false);
        $whenAr = $this->scan->label($worst->bucket, $grain, true);

        return [new Insight(
            kind: $this->key(),
            severity: $high ? Insight::NOTABLE : Insight::URGENT,
            title: [
                'en' => $high
                    ? 'Unusually high revenue on '.$when
                    : 'Unusually low revenue on '.$when,
                'ar' => $high
                    ? 'إيراد مرتفع بشكل غير معتاد في '.$whenAr
                    : 'إيراد منخفض بشكل غير معتاد في '.$whenAr,
            ],
            body: [
                'en' => $observedInline.' against a typical '.$expectedInline.' for this period. '
                    .$found.' such '.$this->scan->noun($grain, $found).' '
                    .($found === 1 ? 'was' : 'were').' found.',
                'ar' => $observedInline.' مقابل المعتاد '.$expectedInline.' لهذه الفترة. عُثر على '
                    .$found.' حالة.',
            ],
            figures: [
                // The reader's label, not the storage key: a daily bucket is a date, and
                // "2026-12-11 00:00:00" on a card is a timestamp nobody asked for. The exact
                // key travels in the drilldown below, where it is what the query needs.
                'bucket' => $when,
                // Which way. Only one card is shown and the score carries the sign, but a
                // reader comparing findings, or an export reading them, should not have to
                // parse an English sentence to learn whether this was a rise or a fall.
                'direction' => $worst->direction,
                'observed' => $observed,
                'expected' => $expected,
                // Published only where it is a comparable statistic. In the mean-deviation
                // branch the score depends on the number of buckets and not on the gap, so the
                // share of the typical figure goes in its place; `shown()` on both clients drops
                // a null figure, so each card carries exactly the one that means something.
                'score' => $worst->scoreDiscriminates()
                    ? (string) $worst->score->toScale(2, RoundingMode::HalfUp)
                    : null,
                'gap_share_percent' => $worst->shareOfBaseline === null
                    ? null
                    : (string) $worst->shareOfBaseline->toScale(2, RoundingMode::HalfUp),
                'spread_basis' => $worst->spreadName(false),
                'found' => $found,
            ],
            where: [
                'route' => '/statistics',
                'query' => ['metric' => 'revenue', 'grain' => $grain, 'bucket' => $worst->bucket],
            ],
            method: [
                'en' => 'A modified Z-score on '.$worst->spreadName(false).' of revenue per '.$grain
                    .', flagged above '.AnomalyDetector::THRESHOLD.'. Needs at least '
                    .AnomalyDetector::FLOOR.' buckets with sales. A '.$grain.' with none is scanned '
                    .'too, and reported unless nothing is what that position in the cycle usually '
                    .'records — the median of the figures at that position, which cannot be read '
                    .'until the period holds more than one cycle. The mirror cannot tell a closed '
                    .$grain.' from one with no trade, and the rest of the cycle is the only thing '
                    .'in the series that can. No finding is reported against a typical figure of '
                    .'nothing: a period in which most '.Grain::noun($grain).'s record no trade has '
                    .'no typical one to compare an unusual one with. A '.$grain.' the range '
                    .'covers only in part is left out rather than read as a quiet one. '
                    .$this->scan->seasonSentence($seasonRemoved, $grain, false, $seasonObservations)
                    .($worst->spreadCaveat(false) === '' ? '' : ' '.$worst->spreadCaveat(false)),
                // The Arabic takes the grain from the dictionary, not the key: the English
                // sentence reads "per day" and this one would otherwise read "per day" too,
                // in the middle of an Arabic clause, on the screen whose default is Arabic.
                'ar' => 'درجة Z معدَّلة على '.$worst->spreadName(true).' للإيراد لكل '.Grain::noun($grain, 'ar')
                    .'، تُعلَّم فوق '.AnomalyDetector::THRESHOLD.'. تحتاج '.AnomalyDetector::FLOOR
                    .' '.Grain::noun($grain, 'ar').' فيه مبيعات على الأقل. وتُفحص الفترة بلا مبيعات '
                    .'أيضاً، وتُعلَّم ما لم يكن اللاشيء هو ما يسجّله هذا الموضع من الدورة عادةً — '
                    .'أي وسيط أرقام الموضع نفسه، وهو لا يُقرأ قبل أن تضمّ المدة أكثر من دورة واحدة. '
                    .'والمرآة لا تميّز الفترة المغلقة من الفترة بلا تجارة، وبقية الدورة وحدها ما '
                    .'يميّزها في السلسلة. ولا يُعلَّم شيء مقابل معتادٍ قدرُه لا شيء: المدة التي '
                    .'لا تجارة في أغلب '.Grain::noun($grain, 'ar').'ها لا معتاد فيها يُقاس عليه. '
                    .'والـ'.Grain::noun($grain, 'ar').' الذي تغطّيه المدة جزئياً يُستبعد بدل أن '
                    .'يُقرأ فترةً هادئة. '
                    .$this->scan->seasonSentence($seasonRemoved, $grain, true, $seasonObservations)
                    .($worst->spreadCaveat(true) === '' ? '' : ' '.$worst->spreadCaveat(true)),
            ],
            direction: $high ? Insight::UP : Insight::DOWN,
            companyIds: $context->companyIds,
            // `InsightEngine` orders the cards by `-$a->weight` within a severity, so a weight is the
            // size of an effect and never its sign: every other detector passes an absolute figure
            // for the same reason. A collapse carrying a negative score would mark itself urgent and
            // then sort behind every other urgent finding on the page, undoing the ranking above.
            weight: (float) $worst->score->abs()->__toString(),
            // The bucket, so each unusual period is its own finding: an owner who has looked at
            // one odd day and filed it has said nothing about the next odd day.
            subject: $worst->bucket,
            action: [
                'en' => 'Open that '.$grain.' on the statistics screen and read the orders it '
                    .'holds before treating the figure as an error: unusual is not wrong.',
                'ar' => 'افتح ذلك الـ'.Grain::noun($grain, 'ar').' في شاشة الإحصاءات واقرأ الأوامر '
                    .'التي يضمّها قبل أن تعدّ الرقم خطأً: فغير المعتاد ليس خطأً.',
            ],
            report: ['id' => 'sales_over_time', 'query' => ['grain' => $grain]],
            limitations: [
                [
                    'en' => 'Flagged against the median of this series, so a short or irregular '
                        .'series makes a weaker claim than a long steady one.',
                    'ar' => 'تُعلَّم مقابل وسيط هذه السلسلة، فالسلسلة القصيرة أو غير المنتظمة تجعل '
                        .'الادعاء أضعف من سلسلة طويلة مستقرة.',
                ],
                [
                    'en' => 'The mirror cannot tell a closed '.$grain.' from one with no trade, so '
                        .'a holiday can read as an unusually low period.',
                    'ar' => 'المرآة لا تميّز الـ'.Grain::noun($grain, 'ar').' المغلق من الذي لا '
                        .'تجارة فيه، فالعطلة قد تُقرأ فترة منخفضة بشكل غير معتاد.',
                ],
                [
                    'en' => 'Measured on confirmed sales orders rather than invoices.',
                    'ar' => 'مقيس على أوامر البيع المؤكّدة لا على الفواتير.',
                ],
            ],
        )];
    }
}
