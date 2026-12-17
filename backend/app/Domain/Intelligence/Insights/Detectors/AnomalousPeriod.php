<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Insights\Detectors;

use App\Domain\Access\Permissions;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Intelligence\AnalyticsQuery;
use App\Domain\Intelligence\Forecast\Anomaly;
use App\Domain\Intelligence\Forecast\AnomalyDetector;
use App\Domain\Intelligence\Forecast\Series;
use App\Domain\Intelligence\Grain;
use App\Domain\Intelligence\Insights\Detector;
use App\Domain\Intelligence\Insights\Insight;
use App\Domain\Intelligence\Insights\Reading;
use App\Domain\Intelligence\Insights\Unavailable;
use App\Domain\Intelligence\QueryEngine;
use App\Domain\Intelligence\ResultRow;
use App\Domain\Support\Figures;
use App\Models\User;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * A day that does not look like the other days.
 *
 * This is the one detector that is statistics rather than a comparison, and it reuses the
 * detector built in the Statistics Centre rather than growing a second one: a modified Z-score
 * on the median absolute deviation, which is what you use when a single enormous day would
 * drag a mean-and-standard-deviation test into saying nothing is unusual.
 *
 * It needs eight buckets *with sales in them* before it will say anything —
 * `AnomalyDetector::FLOOR` — and when it has fewer it returns an `Unavailable` naming how many
 * it has. An anomaly scan that quietly returns nothing on a week of data is worse than no scan,
 * because the screen then reads as "nothing unusual happened".
 *
 * Buckets with no sales are left out of that count, because ten empty days and one with an
 * order are eleven measurements and one piece of information. They are not left out of the
 * scan. A zero arrives from the query engine as a measurement — the time axis is filled so a
 * chart has no holes in it — and the mirror cannot tell a day the business was closed from a
 * day it opened and sold nothing, but dropping both is the more expensive of the two mistakes:
 * a day the tills did not ring at all is the finding the owner most needs, on a period this
 * detector still reports on, so dropping it leaves the screen reading "nothing unusual
 * happened". Which of the two a zero is gets decided in `AnomalyDetector` and gets decided by
 * the rest of the cycle, not by the value: a zero that repeats at the same position is the
 * shape of the week, and one that does not is a day worth opening.
 */
final class AnomalousPeriod implements Detector
{
    public function __construct(
        private readonly QueryEngine $engine,
        private readonly AnomalyDetector $detector,
        private readonly Reading $reading,
    ) {}

    public function key(): string
    {
        return 'anomalous_period';
    }

    public function permission(): ?string
    {
        return Permissions::SALES_VIEW;
    }

    public function detect(MetricContext $context, User $user): array|Unavailable
    {
        $grain = $context->range->granularity();

        $result = $this->engine->run(
            AnalyticsQuery::fromArray([
                'metrics' => ['revenue'],
                'grain' => $grain,
                'limit' => AnalyticsQuery::MAX_LIMIT,
                // The buckets are the whole point here; the period's total is not read. Saying
                // so matters because the flag defaults to true, and the totals row costs a
                // second aggregation of the same period without the grain.
                'totals' => false,
            ], $user, $context->range),
            $context,
        );

        $byBucket = [];

        foreach ($result->rows as $row) {
            /** @var ResultRow $row */
            $value = $row->metrics['revenue'] ?? null;

            if ($row->bucket === null || ! $value instanceof Metric) {
                continue;
            }

            $amount = $this->reading->amount($value);

            // A bucket with no measurement is left out rather than entered as zero: a day the
            // sync never covered is not a day with no sales, and feeding it in as zero invents
            // an anomaly on the following day as well.
            if ($amount !== null) {
                $byBucket[$row->bucket] = $amount;
            }
        }

        // How much there is to go on, which is not the same as how many buckets there are.
        // Ten empty days and one with an order is eleven measurements and one piece of
        // information: the median absolute deviation of mostly-zero data is zero, and a
        // deviation of zero makes every non-zero value look like an anomaly. So the floor is
        // counted on the buckets that have sales in them.
        //
        // Counted, and not removed. This filter used to shorten the scanned series as well,
        // which fixed one failure by creating its mirror image: the scan could no longer
        // report a day the business took nothing. A zero is a measurement here — the query
        // engine fills the time axis so a chart has no holes in it — and the detector decides
        // what to make of it from the rest of the cycle rather than from the value, which is
        // the only place the difference between a closed day and an idle one is written down.
        $withSales = array_filter(
            $byBucket,
            static fn (BigDecimal $value): bool => ! $value->isZero(),
        );

        if (count($withSales) < AnomalyDetector::FLOOR) {
            return Unavailable::tooLittleHistory(
                AnomalyDetector::FLOOR,
                count($withSales),
                $grain.' buckets with sales',
                Grain::noun($grain, 'ar').' فيه مبيعات',
            );
        }

        $series = Series::of($byBucket);
        $seasonRemoved = $this->detector->removesSeason($series, $grain);

        // Enough buckets with sales, and still nothing to compare them against: where most of
        // the period records no trade the median is nothing, and a finding measured against it
        // would read "against a typical 0.000" — the absence of a baseline wearing the shape of
        // one (FOR-01). Said rather than returned empty, because a screen that renders only
        // findings reads an empty answer as "nothing unusual happened".
        if (! $this->detector->hasBaseline($series, $grain)) {
            return Unavailable::noBaseline(Grain::noun($grain), Grain::noun($grain, 'ar'));
        }

        $anomalies = $this->detector->scan($series, $grain);

        if ($anomalies === []) {
            return [];
        }

        // The most extreme one, by magnitude. A list of eleven unusual days is a chart, not an
        // insight — but "most extreme" has to mean furthest from normal in either direction.
        // Sorted by the signed score, every rise outranked every fall, so a day on which
        // revenue collapsed to a fifth was replaced on screen by a day that was merely busy,
        // and the drilldown under it pointed at the milder bucket. The fall is the one this
        // detector marks urgent, so the sort was discarding exactly the finding worth showing.
        // compareTo rather than `<=>`, which on BigDecimal compares only by luck when every
        // score happens to carry the same scale.
        usort(
            $anomalies,
            static fn (Anomaly $a, Anomaly $b): int => $b->score->abs()->compareTo($a->score->abs()),
        );
        $worst = $anomalies[0];

        $high = $worst->direction === Anomaly::HIGH;
        $currency = $context->reportingCurrency;
        $observed = Figures::money($worst->observed, $currency);
        $expected = Figures::money($worst->expected, $currency);
        $observedInline = Figures::inline($observed);
        $expectedInline = Figures::inline($expected);

        $found = count($anomalies);
        $when = $this->label($worst->bucket, $grain, false);
        $whenAr = $this->label($worst->bucket, $grain, true);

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
                    .$found.' such '.$this->noun($grain, $found).' '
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
                'score' => (string) $worst->score->toScale(2, RoundingMode::HalfUp),
                'found' => $found,
            ],
            where: [
                'route' => '/statistics',
                'query' => ['metric' => 'revenue', 'grain' => $grain, 'bucket' => $worst->bucket],
            ],
            method: [
                'en' => 'A modified Z-score on the median absolute deviation of revenue per '.$grain
                    .', flagged above '.AnomalyDetector::THRESHOLD.'. Needs at least '
                    .AnomalyDetector::FLOOR.' buckets with sales. A '.$grain.' with none is scanned '
                    .'too, and reported unless nothing is what that position in the cycle usually '
                    .'records — the median of the figures at that position, which cannot be read '
                    .'until the period holds more than one cycle. The mirror cannot tell a closed '
                    .$grain.' from one with no trade, and the rest of the cycle is the only thing '
                    .'in the series that can. No finding is reported against a typical figure of '
                    .'nothing: a period in which most '.Grain::noun($grain).'s record no trade has '
                    .'no typical one to compare an unusual one with. '
                    .$this->seasonSentence($seasonRemoved, $grain, false),
                // The Arabic takes the grain from the dictionary, not the key: the English
                // sentence reads "per day" and this one would otherwise read "per day" too,
                // in the middle of an Arabic clause, on the screen whose default is Arabic.
                'ar' => 'درجة Z معدَّلة على الانحراف المطلق الوسيط للإيراد لكل '.Grain::noun($grain, 'ar')
                    .'، تُعلَّم فوق '.AnomalyDetector::THRESHOLD.'. تحتاج '.AnomalyDetector::FLOOR
                    .' '.Grain::noun($grain, 'ar').' فيه مبيعات على الأقل. وتُفحص الفترة بلا مبيعات '
                    .'أيضاً، وتُعلَّم ما لم يكن اللاشيء هو ما يسجّله هذا الموضع من الدورة عادةً — '
                    .'أي وسيط أرقام الموضع نفسه، وهو لا يُقرأ قبل أن تضمّ المدة أكثر من دورة واحدة. '
                    .'والمرآة لا تميّز الفترة المغلقة من الفترة بلا تجارة، وبقية الدورة وحدها ما '
                    .'يميّزها في السلسلة. ولا يُعلَّم شيء مقابل معتادٍ قدرُه لا شيء: المدة التي '
                    .'لا تجارة في أغلب '.Grain::noun($grain, 'ar').'ها لا معتاد فيها يُقاس عليه. '
                    .$this->seasonSentence($seasonRemoved, $grain, true),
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

    /**
     * The bucket as a person reads it.
     *
     * The engine keys buckets by timestamp whatever the grain, which is right for arithmetic
     * and wrong on a card: a day is a date, a week is the week it starts, a month is a month.
     */
    private function label(string $bucket, string $grain, bool $arabic): string
    {
        $date = substr($bucket, 0, 10);

        return match ($grain) {
            'month' => substr($bucket, 0, 7),
            'week' => $arabic ? 'الأسبوع المبتدئ '.$date : 'the week of '.$date,
            'hour' => substr($bucket, 0, 16),
            default => $date,
        };
    }

    /** "4 such days", not "4 such day". */
    private function noun(string $grain, int $count): string
    {
        return $count === 1 ? $grain : $grain.'s';
    }

    /**
     * Which baseline this finding was measured against.
     *
     * Said on the card because the two are different claims. "Unusually low for a Saturday" and
     * "unusually low for a day this fortnight" can disagree completely about the same bucket,
     * and a reader deciding whether to act on it needs to know which one was computed. The
     * minimum comes from the detector rather than being written out here, so the sentence
     * cannot drift away from the arithmetic it describes.
     */
    private function seasonSentence(bool $removed, string $grain, bool $arabic): string
    {
        $minimum = AnomalyDetector::SEASON_OBSERVATIONS;

        if ($removed) {
            return $arabic
                ? 'وقد أُزيلت الموسمية أولاً: كل '.Grain::noun($grain, 'ar').' يُقارَن بالموضع نفسه '
                    .'من الدورة، بعد توفّر '.$minimum.' قياسات على الأقل لكل موضع.'
                : 'Seasonality was removed first: each '.$grain.' is compared with the same position '
                    .'in the cycle, which needs at least '.$minimum.' observations per position.';
        }

        return $arabic
            ? 'ولم تُزَل الموسمية: لا يتوفّر '.$minimum.' قياسات لكل موضع في الدورة، فالمقارنة هي '
                .'مع وسيط الفترة كلها لا مع الموضع نفسه من الدورة.'
            : 'Seasonality was not removed: there are fewer than '.$minimum.' observations at each '
                .'position in the cycle, so the comparison is with the median of the whole period '
                .'rather than with the same position in the cycle.';
    }
}
